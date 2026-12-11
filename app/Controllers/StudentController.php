<?php

namespace App\Controllers;

use App\Models\ClassModel;
use App\Models\Student;
use App\Services\AccountService;
use App\Services\AuditService;
use PDO;

class StudentController
{
    private Student $model;
    private PDO $db;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->model = new Student($db);
    }

    public function index(): array
    {
        return $this->model->all();
    }

    public function show(int $id): ?array
    {
        return $this->model->find($id);
    }

    public function store(array $data): int
    {
        $id = $this->model->create($data);
        AuditService::crud('create', 'student', $id, $data['full_name']);
        return $id;
    }

    public function update(int $id, array $data): bool
    {
        $ok = $this->model->update($id, $data);
        if ($ok) {
            AuditService::crud('update', 'student', $id, $data['full_name']);
        }
        return $ok;
    }

    public function destroy(int $id): bool
    {
        $student = $this->model->find($id);
        if (!$student) {
            throw new \InvalidArgumentException('Student not found.');
        }

        // Guard against deleting students with financial or academic history
        $historyChecks = [
            'fee_payments'    => 'SELECT COUNT(*) FROM fee_payments WHERE student_id = :id',
            'fee_invoices'    => 'SELECT COUNT(*) FROM fee_invoices WHERE student_id = :id',
            'school_payments' => 'SELECT COUNT(*) FROM school_payments WHERE student_id = :id',
            'book_sales'      => 'SELECT COUNT(*) FROM book_sales WHERE student_id = :id',
            'attendance'      => 'SELECT COUNT(*) FROM attendance WHERE student_id = :id',
            'grades'          => 'SELECT COUNT(*) FROM grades WHERE student_id = :id',
            'transfers'       => 'SELECT COUNT(*) FROM transfers WHERE student_id = :id',
        ];

        $hasHistory = false;
        $historyTypes = [];

        foreach ($historyChecks as $type => $sql) {
            try {
                $stmt = $this->db->prepare($sql);
                $stmt->execute(['id' => $id]);
                $count = (int) $stmt->fetchColumn();
                if ($count > 0) {
                    $hasHistory = true;
                    $historyTypes[] = $type;
                }
            } catch (\PDOException) {
                // Table not migrated yet — skip check gracefully
            }
        }

        if ($hasHistory) {
            $types = implode(', ', $historyTypes);
            throw new \RuntimeException(
                "Cannot delete student: they have existing {$types}. " .
                "To remove them from active use, set their status to 'inactive' or 'graduated' instead."
            );
        }

        $ok = $this->model->delete($id);
        if ($ok) {
            AuditService::crud('delete', 'student', $id, $student['full_name'] ?? (string) $id);
        }
        return $ok;
    }

    public function search(string $query, int $page, int $perPage = 15): array
    {
        return $this->model->search($query, $page, $perPage);
    }

    // ------------------------------------------------------------------
    // Accounts
    // ------------------------------------------------------------------

    public function generateAccount(int $studentId): array
    {
        return (new AccountService($this->db))->createForStudent($studentId);
    }

    public function generateAllAccounts(): array
    {
        return (new AccountService($this->db))->createForAllStudents();
    }

    // ------------------------------------------------------------------
    // CSV import / export / template
    // ------------------------------------------------------------------

    public const CSV_HEADERS = ['reg_number', 'full_name', 'email', 'phone', 'course', 'year_of_study', 'academic_year', 'class_code'];

    public function csvTemplate(): never
    {
        AuditService::log('export', 'student', null, 'Downloaded import template');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="students_import_template.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, self::CSV_HEADERS);
        fputcsv($out, ['STD-100', 'Example Student', 'example@school.com', '555-0102', 'Computer Science', 'Year 1', '2026/2027', 'CS-201']);
        fclose($out);
        exit;
    }

    public function exportCsv(string $query): never
    {
        AuditService::log('export', 'student', null, 'CSV export of student list');
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="students.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['reg_number', 'full_name', 'email', 'phone', 'course', 'year_of_study', 'academic_year', 'class', 'status']);
        foreach ($this->model->search($query, 1, 100000)['rows'] as $s) {
            // Apply formula injection guard to each field
            $guard = static function($v) {
                if ($v === null || $v === '') {
                    return '';
                }
                $str = (string) $v;
                if (str_starts_with($str, '=') || str_starts_with($str, '+') ||
                    str_starts_with($str, '-') || str_starts_with($str, '@')) {
                    return "'" . $str;
                }
                return $str;
            };

            fputcsv($out, [
                $guard($s['reg_number']), $guard($s['full_name']), $guard($s['email']), $guard($s['phone']),
                $guard($s['course']), $guard($s['year_of_study']), $guard($s['academic_year']),
                $guard($s['class_name'] ?? ''), $guard($s['status']),
            ]);
        }
        fclose($out);
        exit;
    }

    /**
     * Import students from an uploaded CSV. Returns
     * [imported, skipped_duplicates, failed, errors[]].
     */
    public function importCsv(string $tmpPath, string $originalName): array
    {
        $result = ['imported' => 0, 'skipped' => 0, 'failed' => 0, 'errors' => []];

        // Validate file extension
        if (!str_ends_with(strtolower($originalName), '.csv')) {
            $result['errors'][] = 'Only .csv files are accepted.';
            return $result;
        }

        // Validate file size (max 5MB)
        $fileSize = filesize($tmpPath);
        if ($fileSize === false || $fileSize > 5 * 1024 * 1024) {
            $result['errors'][] = 'File size exceeds 5MB limit.';
            return $result;
        }

        // Validate MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $tmpPath);
        finfo_close($finfo);

        $allowedMimeTypes = ['text/csv', 'text/plain', 'application/csv', 'application/vnd.ms-excel'];
        if (!in_array($mimeType, $allowedMimeTypes, true)) {
            $result['errors'][] = 'Invalid file type. Only CSV files are allowed.';
            return $result;
        }

        $handle = fopen($tmpPath, 'r');
        if (!$handle) {
            $result['errors'][] = 'Could not read the uploaded file.';
            return $result;
        }

        $classes = [];
        foreach ((new ClassModel($this->db))->all() as $class) {
            $classes[strtolower(trim((string) $class['code']))] = (int) $class['id'];
        }

        $header = fgetcsv($handle);
        if (!$header || strtolower(trim((string) $header[0])) !== 'reg_number') {
            $result['errors'][] = 'Missing header row — the first line must be: ' . implode(',', self::CSV_HEADERS);
            fclose($handle);
            return $result;
        }

        $lineNo = 1;
        while (($row = fgetcsv($handle)) !== false) {
            $lineNo++;
            $data = array_pad($row, count(self::CSV_HEADERS), '');
            $record = array_combine(self::CSV_HEADERS, array_map(
                static fn($v) => trim((string) $v), $data
            ));

            if ($record['reg_number'] === '' || $record['full_name'] === '') {
                $result['failed']++;
                $result['errors'][] = "Line {$lineNo}: reg_number and full_name are required.";
                continue;
            }
            try {
                $this->model->create([
                    'reg_number'    => $record['reg_number'],
                    'full_name'     => $record['full_name'],
                    'email'         => $record['email'] ?: null,
                    'phone'         => $record['phone'] ?: null,
                    'course'        => $record['course'] ?: null,
                    'year_of_study' => $record['year_of_study'] ?: null,
                    'academic_year' => $record['academic_year'] ?: null,
                    'class_id'      => $classes[strtolower($record['class_code'])] ?? null,
                ]);
                $result['imported']++;
            } catch (\PDOException $e) {
                if ($e->getCode() === '23000') {
                    $result['skipped']++; // duplicate reg_number / email
                } else {
                    $result['failed']++;
                    $result['errors'][] = "Line {$lineNo}: " . $e->getMessage();
                }
            }
        }
        fclose($handle);

        AuditService::log('import', 'student', null, sprintf(
            'CSV import: %d imported, %d skipped, %d failed', $result['imported'], $result['skipped'], $result['failed']));
        return $result;
    }
}

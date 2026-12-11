<?php
/**
 * report_card_print.php — standalone, print-friendly report card.
 *
 * Access: admin/registrar → any student; teacher → students enrolled in
 * their subjects; student → self; parent → linked children.
 * Editors (admin/registrar/teacher) can save a class-teacher remark per
 * term; the printout carries the school header, weighted averages, the
 * remark and signature lines. Use the browser's "Save as PDF" for PDF.
 */
require __DIR__ . '/../bootstrap.php';

(new App\Middleware\PermissionMiddleware(auth()))->handle('reports');

$role      = auth()->role();
$studentId = (int) ($_GET['student_id'] ?? 0);

// ---- access check -------------------------------------------------------
$denied = false;
$childrenIds = [];
if ($role === 'student') {
    $denied = $studentId !== (int) (auth()->studentId() ?? 0);
} elseif ($role === 'parent') {
    $parentId = auth()->parentId();
    $children = $parentId ? (new App\Models\ParentModel(db()))->childrenOf($parentId) : [];
    $childrenIds = array_map(fn($c) => (int) $c['id'], $children);
    $denied = !in_array($studentId, $childrenIds, true);
} elseif ($role === 'teacher') {
    $teacherId = auth()->teacherId();
    $subjectIds = $teacherId !== null
        ? array_map(fn($s) => (int) $s['id'], (new App\Models\Subject(db()))->allForTeacher($teacherId))
        : [];
    $denied = !(new App\Models\Enrollment(db()))->studentInAnySubject($studentId, $subjectIds);
}
if ($studentId <= 0 || $denied) {
    http_response_code(403);
    exit('Forbidden: you cannot view this report card.');
}

$canEditRemark = in_array($role, ['admin', 'registrar', 'teacher'], true);

// ---- save remark ---------------------------------------------------------
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_remark' && $canEditRemark) {
    $term = trim($_POST['term'] ?? '');
    if ($term !== '') {
        (new App\Models\ReportRemark(db()))->upsert($studentId, $term, trim($_POST['remark'] ?? ''), auth()->userId());
        App\Services\AuditService::log('update', 'report_remark', $studentId, "Remark saved for {$term}");
        flash('Remark saved.');
    }
    redirect('report_card_print.php?student_id=' . $studentId);
}

// ---- data ----------------------------------------------------------------
$card = (new App\Services\ReportService(db()))->reportCard($studentId);
if (!$card) {
    http_response_code(404);
    exit('Student not found.');
}
$student = $card['student'];
$attendance = (new App\Models\Attendance(db()))->studentRate($studentId);
$remarkModel = new App\Models\ReportRemark(db());
$terms = array_keys($card['terms']);
$remarkTerm = in_array(trim($_GET['term'] ?? ''), $terms, true) ? trim($_GET['term']) : ($terms[0] ?? '');

/** Suggested class-teacher remark from the overall average. */
function suggest_remark(?float $avg): string
{
    return match (true) {
        $avg === null  => 'No grades recorded yet.',
        $avg >= 85     => 'Excellent performance — keep up the outstanding work.',
        $avg >= 70     => 'Good performance. With steady effort the results will improve further.',
        $avg >= 50     => 'Satisfactory performance, but more consistency is needed.',
        default        => 'Needs urgent improvement. Extra support at home and school is required.',
    };
}

// Overall average across terms (weighted by credits is per-term; simple mean here).
$termAverages = array_map(
    static fn($subjects) => $subjects['_average'],
    $card['terms']
);
$overall = $termAverages ? round(array_sum($termAverages) / count($termAverages), 2) : null;
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Report card — <?= e($student['full_name']) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Battambang:wght@400;700&family=Kantumruy+Pro:wght@400;500;600;700&display=swap" rel="stylesheet">
<script src="/assets/js/i18n.js" defer></script>
<style>
    * { box-sizing: border-box; margin: 0; padding: 0; }
    body { font-family: "Kantumruy Pro", "Battambang", "Segoe UI", Georgia, serif; color: #111; background: #eef2f7; padding: 24px; font-size: 14px; }
    .sheet { max-width: 800px; margin: 0 auto; background: #fff; padding: 40px 48px; border: 1px solid #cbd5e1; border-radius: 8px; }
    .school { text-align: center; border-bottom: 3px double #111; padding-bottom: 12px; margin-bottom: 18px; }
    .school h1 { font-size: 24px; letter-spacing: 1px; }
    .school p { color: #444; margin-top: 2px; }
    h2 { font-size: 15px; margin: 16px 0 6px; text-transform: uppercase; letter-spacing: .5px; border-bottom: 1px solid #999; padding-bottom: 3px; }
    table { width: 100%; border-collapse: collapse; margin: 6px 0 4px; }
    th, td { border: 1px solid #999; padding: 6px 9px; text-align: left; }
    th { background: #f1f5f9; font-size: 12px; text-transform: uppercase; }
    .info td { border: none; padding: 2px 0; }
    .info td:first-child { font-weight: 600; width: 140px; }
    .avg { font-weight: 700; }
    .remark { border: 1px solid #999; border-radius: 6px; padding: 10px 12px; min-height: 52px; font-style: italic; }
    .signatures { display: flex; justify-content: space-between; gap: 24px; margin-top: 56px; }
    .sig { flex: 1; text-align: center; }
    .sig .line { border-top: 1px solid #111; margin-bottom: 6px; padding-top: 26px; }
    .sig small { color: #444; }
    .toolbar { max-width: 800px; margin: 0 auto 14px; display: flex; gap: 10px; justify-content: flex-end; }
    .btn { padding: 8px 16px; border-radius: 8px; border: 1px solid #2563eb; background: #2563eb; color: #fff; font: inherit; font-weight: 600; cursor: pointer; text-decoration: none; }
    .btn-outline { background: #fff; color: #111; border-color: #94a3b8; }
    .flash { max-width: 800px; margin: 0 auto 12px; background: #dcfce7; color: #166534; padding: 10px 14px; border-radius: 8px; font-weight: 600; }
    .editor { background: #f8fafc; border: 1px dashed #94a3b8; border-radius: 8px; padding: 14px; margin-top: 18px; }
    .editor textarea { width: 100%; min-height: 70px; padding: 8px; font: inherit; }
    .editor select, .editor .hint { margin: 6px 0; }
    .hint { color: #64748b; font-size: 12.5px; }
    @media print {
        body { background: #fff; padding: 0; }
        .sheet { border: none; border-radius: 0; max-width: none; padding: 0; }
        .toolbar, .editor, .no-print { display: none !important; }
        .signatures { page-break-inside: avoid; }
        h2 { page-break-after: avoid; }
    }
</style>
</head>
<body>
<?php $flash = flash(); if ($flash): ?><div class="flash"><?= e($flash['message']) ?></div><?php endif; ?>

<div class="toolbar no-print">
    <a class="btn btn-outline" href="reports.php?tab=card&student_id=<?= $studentId ?>">← Back to reports</a>
    <button class="btn btn-outline" type="button" onclick="window.close(); setTimeout(function(){ location.href='reports.php?tab=card&student_id=<?= (int) $studentId ?>'; }, 300);"><?= sms_icon('x-circle') ?> Close</button>
    <button class="btn" type="button" onclick="window.print()"><?= sms_icon('printer') ?> Print / Save as PDF</button>
</div>

<div class="sheet">
    <div class="school">
        <img src="<?= e(school('logo')) ?>" alt="<?= e(school('short')) ?> Logo" style="width:68px;height:68px;object-fit:contain;margin-bottom:6px">
        <h1><?= e(strtoupper(school())) ?></h1>
        <p>Student Term Report Card</p>
        <p>Issued: <?= e(date('F j, Y')) ?></p>
    </div>

    <table class="info">
        <tr>
            <td>Student</td><td><?= e($student['full_name']) ?></td>
            <td>Reg number</td><td><?= e($student['reg_number']) ?></td>
        </tr>
        <tr>
            <td>Class</td><td><?= e($student['class_name'] ?? $student['course'] ?? '—') ?></td>
            <td>Year of study</td><td><?= e($student['year_of_study'] ?? '—') ?></td>
        </tr>
        <tr>
            <td>Academic year</td><td><?= e($student['academic_year'] ?? '—') ?></td>
            <td>Overall average</td><td class="avg"><?= $overall !== null ? e((string) $overall) . '% (' . e(App\Services\GradeService::letter($overall)) . ')' : '—' ?></td>
        </tr>
        <tr>
            <td>Attendance</td>
            <td colspan="3"><?= $attendance['total'] > 0
                ? e((string) $attendance['rate']) . '% (' . (int) $attendance['present'] . ' present · '
                  . (int) $attendance['absent'] . ' absent · ' . (int) $attendance['late'] . ' late · '
                  . (int) $attendance['excused'] . ' excused)'
                : 'No attendance recorded' ?></td>
        </tr>
    </table>

    <?php if (!$card['terms']): ?>
        <h2>Grades</h2>
        <p>No grades recorded yet.</p>
    <?php else: foreach ($card['terms'] as $term => $subjects):
        $average = $subjects['_average'];
        unset($subjects['_average']);
        $remarkRow = $remarkModel->find($studentId, $term);
    ?>
    <h2><?= e($term) ?> — weighted average:
        <?= $average !== null ? e((string) $average) . '% (' . e(App\Services\GradeService::letter($average)) . ')' : '—' ?></h2>
    <table>
        <tr>
            <th>Code</th>
            <th>Subject</th>
            <th>Credits</th>
            <th>Quizzes</th>
            <th>Assignments</th>
            <th>Exams</th>
            <th>Percentage</th>
            <th>Grade</th>
        </tr>
        <?php foreach ($subjects as $s):
            $qCat = $s['categories']['quiz'] ?? null;
            $aCat = $s['categories']['coursework'] ?? null;
            $eCat = $s['categories']['exam'] ?? null;
            $fmtScore = static fn(float $v): string => rtrim(rtrim(number_format($v, 2, '.', ''), '0'), '.') ?: '0';
        ?>
        <tr>
            <td><?= e($s['subject_code']) ?></td>
            <td><?= e($s['subject_name']) ?></td>
            <td><?= (int) $s['credits'] ?></td>
            <td><?= ($qCat && $qCat['count'] > 0) ? e($fmtScore($qCat['score_sum']) . '/' . $fmtScore($qCat['max_sum']) . ' (' . $qCat['percentage'] . '%)') : '—' ?></td>
            <td><?= ($aCat && $aCat['count'] > 0) ? e($fmtScore($aCat['score_sum']) . '/' . $fmtScore($aCat['max_sum']) . ' (' . $aCat['percentage'] . '%)') : '—' ?></td>
            <td><?= ($eCat && $eCat['count'] > 0) ? e($fmtScore($eCat['score_sum']) . '/' . $fmtScore($eCat['max_sum']) . ' (' . $eCat['percentage'] . '%)') : '—' ?></td>
            <td><?= e((string) $s['percentage']) ?>%</td>
            <td><?= e($s['letter']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>

    <h2>Class teacher's remark — <?= e($term) ?></h2>
    <div class="remark"><?= e($remarkRow['remark'] ?? '—') ?></div>
    <?php endforeach; endif; ?>

    <div class="signatures">
        <div class="sig"><div class="line"></div>Class Teacher<small> (signature)</small></div>
        <div class="sig"><div class="line"></div>Principal<small> (signature &amp; stamp)</small></div>
        <div class="sig"><div class="line"></div>Parent / Guardian<small> (signature)</small></div>
    </div>
</div>

<?php if ($canEditRemark && !empty($terms)): ?>
<div class="editor no-print" style="max-width:800px; margin:16px auto 0;">
    <form method="post">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="save_remark">
        <input type="hidden" name="student_id" value="<?= $studentId ?>">
        <strong>Class teacher's remark editor</strong>
        <div class="field">
            <select name="term" onchange="fillSuggestion()">
                <?php foreach ($terms as $t): ?>
                    <option value="<?= e($t) ?>"<?= $t === $remarkTerm ? ' selected' : '' ?>><?= e($t) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <textarea name="remark" id="remarkBox"><?= e($remarkModel->find($studentId, $remarkTerm)['remark'] ?? '') ?></textarea>
        <p class="hint">Suggested: <em id="suggestion"><?= e(suggest_remark($card['terms'][$remarkTerm]['_average'] ?? null)) ?></em></p>
        <button class="btn" type="submit">Save remark</button>
    </form>
</div>
<script>
function fillSuggestion() { /* suggestions are server-rendered per selected term; keep the box untouched */ }
</script>
<?php endif; ?>

</body>
</html>

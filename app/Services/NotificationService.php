<?php

namespace App\Services;

use App\Models\Notification;
use PDO;

/**
 * NOTIFICATIONS layer: direct messages and role broadcasts,
 * plus helpers other modules use to push automated notices.
 */
class NotificationService
{
    private PDO $db;
    private Notification $model;

    public function __construct(PDO $db)
    {
        $this->db = $db;
        $this->model = new Notification($db);
    }

    public function sendToUser(int $recipientId, string $title, string $message, string $type = 'info', ?int $createdBy = null): int
    {
        return $this->model->create([
            'recipient_id' => $recipientId,
            'title'        => $title,
            'message'      => $message,
            'type'         => $type,
        ], $createdBy);
    }

    public function broadcastToRole(string $role, string $title, string $message, string $type = 'info', ?int $createdBy = null): int
    {
        return $this->model->create([
            'recipient_role' => $role,
            'title'          => $title,
            'message'        => $message,
            'type'           => $type,
        ], $createdBy);
    }

    /**
     * Notify every active user holding a specific role (fan-out to real
     * rows so unread counts work per user). Returns recipient count.
     */
    public function fanOutToRole(string $role, string $title, string $message, string $type = 'info', ?int $createdBy = null): int
    {
        $stmt = $this->db->prepare('SELECT id FROM users WHERE role = :r AND is_active = 1');
        $stmt->execute(['r' => $role]);
        $ids = $stmt->fetchAll(PDO::FETCH_COLUMN);
        foreach ($ids as $id) {
            $this->sendToUser((int) $id, $title, $message, $type, $createdBy);
        }
        return count($ids);
    }

    public function inbox(int $userId, string $role): array
    {
        return $this->model->inbox($userId, $role);
    }

    public function unreadCount(int $userId): int
    {
        return $this->model->unreadCount($userId);
    }

    // ------------------------------------------------------------------
    // Automatic notifications fired by other modules
    // ------------------------------------------------------------------

    /**
     * "You were marked absent" — to the student's linked account, and an
     * absence notice to every linked parent with a login.
     */
    public function notifyAbsent(int $studentId, string $subjectName, string $date, ?int $byUserId): void
    {
        $student = (new \App\Models\Student($this->db))->find($studentId);
        if (!$student) {
            return;
        }
        if (!empty($student['user_id'])) {
            $this->sendToUser(
                (int) $student['user_id'],
                "Absent: {$subjectName} on {$date}",
                "You were marked absent for {$subjectName} on {$date}. If this is wrong, contact your teacher.",
                'warning',
                $byUserId
            );
        }
        foreach ($this->parentsWithAccount($studentId) as $parent) {
            $this->sendToUser(
                (int) $parent['user_id'],
                "Absence notice: {$student['full_name']}",
                "{$student['full_name']} was marked absent for {$subjectName} on {$date}.",
                'warning',
                $byUserId
            );
        }

        // SMS SERVICE layer — also fire an SMS to the student and any linked
        // parent that has a phone number on file (Notifications/SMS module).
        if (function_exists('sms') && sms()->enabled()) {
            $body = "Absence notice: {$student['full_name']} was marked absent for {$subjectName} on {$date}.";
            if (!empty($student['phone'])) {
                sms()->send($student['phone'], $body);
            }
            foreach ((new \App\Models\ParentModel($this->db))->parentsOf($studentId) as $parent) {
                if (!empty($parent['phone'])) {
                    sms()->send($parent['phone'], $body);
                }
            }
        }
    }

    /**
     * Low-attendance warning — to all admins and the student's parents,
     * at most once per student per audience per 7 days.
     */
    public function notifyLowAttendance(int $studentId, float $rate, ?int $byUserId): void
    {
        $student = (new \App\Models\Student($this->db))->find($studentId);
        if (!$student) {
            return;
        }
        $title = 'Low attendance: ' . $student['full_name'];
        if (!$this->model->recentTitleExists($title, 7)) {
            $this->fanOutToRole(
                'admin',
                $title,
                sprintf('%s (%s) attendance is %.1f%% — below the 75%% threshold.',
                    $student['full_name'], $student['reg_number'], $rate),
                'danger',
                $byUserId
            );
        }
        $parentTitle = "Your child's attendance is low";
        if (!$this->model->recentTitleExists($parentTitle . ' — ' . $student['full_name'], 7)) {
            foreach ($this->parentsWithAccount($studentId) as $parent) {
                $this->sendToUser(
                    (int) $parent['user_id'],
                    $parentTitle . ' — ' . $student['full_name'],
                    sprintf('%s attendance is %.1f%%, below the 75%% threshold. Please contact the school.',
                        $student['full_name'], $rate),
                    'danger',
                    $byUserId
                );
            }
        }
    }

    /**
     * Linked parents of a student that actually have a login account.
     */
    private function parentsWithAccount(int $studentId): array
    {
        return array_values(array_filter(
            (new \App\Models\ParentModel($this->db))->parentsOf($studentId),
            static fn($p) => !empty($p['user_id'])
        ));
    }

    /**
     * Grade recorded/updated — sent to the student's linked account.
     */
    public function notifyGrade(int $studentId, string $subjectName, string $assessment, float $score, float $max, bool $updated, ?int $byUserId): void
    {
        $student = (new \App\Models\Student($this->db))->find($studentId);
        if (!$student || empty($student['user_id'])) {
            return;
        }
        $verb = $updated ? 'updated' : 'recorded';
        $this->sendToUser(
            (int) $student['user_id'],
            ucfirst($verb) . " grade in {$subjectName}",
            sprintf('Your %s grade in %s was %s: %.2f / %.2f (%s).',
                $assessment, $subjectName, $verb, $score, $max,
                \App\Services\GradeService::letter($max > 0 ? $score / $max * 100 : null)),
            'info',
            $byUserId
        );
    }
}

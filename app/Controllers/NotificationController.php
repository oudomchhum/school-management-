<?php

namespace App\Controllers;

use App\Models\Notification;
use App\Services\AuditService;
use App\Services\NotificationService;
use PDO;

class NotificationController
{
    private NotificationService $service;
    private Notification $model;

    public function __construct(PDO $db)
    {
        $this->service = new NotificationService($db);
        $this->model = new Notification($db);
    }

    /**
     * Send to a single user or broadcast to a role, based on the
     * 'target' field: 'user:<id>' or 'role:<role>'.
     *
     * When $sendSms is true (single-user sends only) the SMS SERVICE layer
     * is also triggered: the recipient's phone is resolved from their
     * role-linked record and handed to SmsService.
     *
     * @return array{ok: bool, sms: ?string} ok + an optional SMS outcome label
     */
    public function send(string $target, string $title, string $message, string $type, ?int $createdBy, bool $sendSms = false): array
    {
        if ($target !== '' && str_starts_with($target, 'user:')) {
            $id = (int) substr($target, 5);
            if ($id <= 0) {
                return ['ok' => false, 'sms' => null];
            }
            $this->service->sendToUser($id, $title, $message, $type, $createdBy);
            AuditService::log('notify', 'notification', $id, "Sent \"{$title}\" to user #{$id}");

            $smsNote = null;
            if ($sendSms) {
                $user  = (new \App\Models\User($this->db))->find($id);
                $phone = $user ? $this->resolvePhone($id, $user['role']) : null;
                if ($phone !== null && function_exists('sms') && sms()->enabled()) {
                    $sms = sms()->send($phone, $title . ' — ' . $message);
                    $smsNote = $sms['label'];
                    AuditService::log(
                        'notify',
                        'sms',
                        $id,
                        'SMS to ' . ($sms['to'] ?? '?') . ' via ' . $sms['driver'] . ': ' . ($sms['success'] ? 'sent' : $sms['label'])
                    );
                } else {
                    $smsNote = 'No phone number on file for that recipient — SMS skipped.';
                }
            }
            return ['ok' => true, 'sms' => $smsNote];
        }
        if (str_starts_with($target, 'role:')) {
            $role = substr($target, 5);
            $count = $this->service->fanOutToRole($role, $title, $message, $type, $createdBy);
            AuditService::log('notify', 'notification', null, "Broadcast \"{$title}\" to {$count} user(s) with role {$role}");
            return ['ok' => true, 'sms' => null];
        }
        return ['ok' => false, 'sms' => null];
    }

    /**
     * Resolve the mobile number behind a user account by role — the SMS
     * SERVICE layer needs a phone number to deliver to.
     */
    private function resolvePhone(int $userId, string $role): ?string
    {
        $row = match ($role) {
            'student' => (new \App\Models\Student($this->db))->findByUserId($userId),
            'teacher' => (new \App\Models\Teacher($this->db))->findByUserId($userId),
            'worker'  => (new \App\Models\Worker($this->db))->findByUserId($userId),
            'parent'  => (new \App\Models\ParentModel($this->db))->findByUserId($userId),
            default   => null,
        };
        return $row['phone'] ?? null;
    }

    public function inbox(int $userId, string $role): array
    {
        return $this->service->inbox($userId, $role);
    }

    public function unreadCount(int $userId): int
    {
        return $this->service->unreadCount($userId);
    }

    public function markRead(int $id, int $userId): bool
    {
        return $this->model->markRead($id, $userId);
    }

    public function markAllRead(int $userId): int
    {
        $count = $this->model->markAllRead($userId);
        if ($count > 0) {
            AuditService::log('notify_read_all', 'notification', null, "Marked {$count} notifications as read");
        }
        return $count;
    }

    public function destroy(int $id, int $userId): bool
    {
        return $this->model->delete($id, $userId);
    }
}

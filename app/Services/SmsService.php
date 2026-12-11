<?php

declare(strict_types=1);

namespace App\Services;

/**
 * SMS SERVICE layer — the "SMS Service" box at the bottom-right of the
 * architecture diagram (Notifications/SMS core module).
 *
 * Gateway-neutral: `config/sms.php` selects a driver.
 *   - 'log'            (default, zero config) — every message is written to
 *                      storage/logs/sms.log as an outbox record.
 *   - 'twilio'         — real delivery via Twilio's REST API (cURL).
 *   - 'africastalking' — real delivery via Africa's Talking API (cURL).
 *
 * Every send returns an array:
 *   ['success'=>bool, 'driver'=>string, 'to'=>?string, 'provider_id'=>?string,
 *    'label'=>string]
 * so callers can show exactly what happened and audit it.
 */
class SmsService
{
    private array $config;
    private ?\PDO $db;

    public function __construct(array $config, ?\PDO $db = null)
    {
        $this->config = $config;
        $this->db = $db;
    }

    public function enabled(): bool
    {
        return (bool) ($this->config['enabled'] ?? false);
    }

    public function driver(): string
    {
        return $this->config['driver'] ?? 'log';
    }

    public function send(string $to, string $text, ?int $sentBy = null): array
    {
        $phone  = $this->normalize($to);
        $text   = mb_substr(trim((string) $text), 0, 1600);
        $driver = $this->driver();

        if ($phone === '') {
            $result = ['success' => false, 'driver' => $driver, 'to' => null, 'provider_id' => null,
                       'label' => 'No valid phone number on file — SMS skipped.'];
            $this->log('', $text, 'SKIPPED (no valid number)', 'skipped', null, null, $sentBy, true);
            return $result;
        }
        if (!$this->enabled()) {
            $this->log($phone, $text, 'SKIPPED (SMS disabled in config)', 'skipped', null, null, $sentBy);
            return ['success' => false, 'driver' => $driver, 'to' => $phone, 'provider_id' => null,
                    'label' => 'SMS is disabled in config/sms.php — message logged only.'];
        }

        try {
            $providerId = null;
            if ($driver === 'twilio') {
                $providerId = $this->sendTwilio($phone, $text);
            } elseif ($driver === 'africastalking') {
                $providerId = $this->sendAfricasTalking($phone, $text);
            } // else 'log' driver — the outbox record is written below.

            $this->log($phone, $text, '', 'sent', $providerId, null, $sentBy);

            return ['success' => true, 'driver' => $driver, 'to' => $phone,
                    'provider_id' => $providerId,
                    'label' => 'SMS ' . ($providerId ? "(ref {$providerId}) " : '') . 'dispatched to ' . $phone . ' via ' . $driver . '.'];
        } catch (\Throwable $e) {
            $message = $e->getMessage();
            $this->log($phone, $text, 'FAILED: ' . $message, 'failed', null, $message, $sentBy);
            return ['success' => false, 'driver' => $driver, 'to' => $phone, 'provider_id' => null,
                    'label' => 'SMS failed: ' . $message];
        }
    }

    /**
     * Normalise a phone number to E.164-ish form (digits with a leading '+').
     * Local numbers (no leading '+' / '00') get the configured
     * default_country_code prepended, e.g. "0772 123 456" → "+256772123456".
     * Returns '' when the input is not a plausible number (so callers can
     * safely skip sending).
     */
    private function normalize(string $to): string
    {
        $raw = preg_replace('/[^0-9+]/', '', (string) $to) ?? '';
        $international = str_starts_with($raw, '+') || str_starts_with($raw, '00');
        $to = ltrim($raw, '+');
        if (str_starts_with($to, '00')) {
            $to = substr($to, 2);
        }

        $cc = preg_replace('/\D+/', '', (string) ($this->config['default_country_code'] ?? ''));

        // Country code already typed without the '+' (e.g. "256772123456")?
        if (!$international && $cc !== '' && str_starts_with($to, $cc)
            && strlen($to) - strlen($cc) >= 7) {
            $international = true;
        }

        $to = ltrim($to, '0'); // strip a local leading zero
        if (!ctype_digit($to) || strlen($to) < 7 || strlen($to) > 15) {
            return '';
        }
        if (!$international) {
            $to = $cc . $to;
            if (strlen($to) > 15) {
                return '';
            }
        }
        return '+' . $to;
    }

    private function sendTwilio(string $to, string $text): string
    {
        $this->requireCurl();
        $cfg   = $this->config['twilio'] ?? [];
        $sid   = (string) ($cfg['account_sid'] ?? '');
        $token = (string) ($cfg['auth_token'] ?? '');
        $from  = (string) ($cfg['from_number'] ?? '');
        if ($sid === '' || $token === '' || $from === '') {
            throw new \RuntimeException('Twilio credentials are not configured (config/sms.php).');
        }

        $ch = curl_init('https://api.twilio.com/2010-04-01/Accounts/' . rawurlencode($sid) . '/Messages.json');
        curl_setopt_array($ch, [
            CURLOPT_POST           => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_USERPWD        => $sid . ':' . $token,
            CURLOPT_POSTFIELDS     => http_build_query(['From' => $from, 'To' => $to, 'Body' => $text]),
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $data = json_decode((string) $resp, true) ?: [];
        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException('Twilio error ' . $code . ': ' . ($data['message'] ?? $resp));
        }
        return (string) ($data['sid'] ?? '');
    }

    private function sendAfricasTalking(string $to, string $text): string
    {
        $this->requireCurl();
        $cfg      = $this->config['africastalking'] ?? [];
        $username = (string) ($cfg['username'] ?? '');
        $apiKey   = (string) ($cfg['api_key'] ?? '');
        $senderId = (string) ($cfg['sender_id'] ?? '');
        if ($username === '' || $apiKey === '') {
            throw new \RuntimeException("Africa's Talking credentials are not configured (config/sms.php).");
        }

        $url = 'https://api.africastalking.com/version1/messaging?username=' . rawurlencode($username)
             . '&to=' . rawurlencode($to) . '&message=' . rawurlencode($text)
             . ($senderId !== '' ? '&from=' . rawurlencode($senderId) : '');
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_HTTPHEADER     => ['apiKey: ' . $apiKey, 'Accept: application/json'],
        ]);
        $resp = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        $data = json_decode((string) $resp, true) ?: [];
        if ($code < 200 || $code >= 300) {
            throw new \RuntimeException('Africa\'s Talking error ' . $code . ': ' . ($data['message'] ?? $resp));
        }
        return (string) ($data['SMSMessageData']['Recipients'][0]['messageId'] ?? '');
    }

    private function requireCurl(): void
    {
        if (!function_exists('curl_init')) {
            throw new \RuntimeException('cURL is required for real SMS gateways; use driver "log" for now.');
        }
    }

    /**
     * Persistent outbox record: the sms_logs table (migration 024) is the
     * queryable log; storage/logs/sms.log stays as a file mirror for
     * zero-config installs and debugging. DB failures never break sending.
     */
    private function log(string $to, string $text, string $extra = '', string $status = 'sent',
                         ?string $providerId = null, ?string $error = null, ?int $sentBy = null,
                         bool $skipFile = false): void
    {
        if ($this->db !== null) {
            try {
                $this->db->prepare(
                    'INSERT INTO sms_logs (phone_to, message, driver, status, provider_id, error, sent_by)
                     VALUES (:to, :msg, :driver, :status, :pid, :err, :by)'
                )->execute([
                    'to' => $to !== '' ? $to : 'unknown',
                    'msg' => $text,
                    'driver' => $this->driver(),
                    'status' => $status,
                    'pid' => $providerId ?: null,
                    'err' => mb_substr((string) $error, 0, 255) ?: null,
                    'by' => $sentBy,
                ]);
            } catch (\Throwable) {
                // logging must never take sending down with it
            }
        }

        if ($skipFile) {
            return;
        }
        $dir = defined('STORAGE_PATH') ? STORAGE_PATH . '/logs' : dirname(__DIR__, 2) . '/storage/logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $line = sprintf("[%s] %sTo %s: %s\n",
            date('Y-m-d H:i:s'),
            $extra !== '' ? $extra . ' ' : '',
            $to,
            str_replace("\n", ' ', $text)
        );
        @file_put_contents($dir . '/sms.log', $line, FILE_APPEND);
    }
}

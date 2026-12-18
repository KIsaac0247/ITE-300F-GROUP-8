<?php
declare(strict_types=1);

namespace App\Observers;

use App\Interfaces\BookingObserverInterface;
use PDO;

class SmsAndAuditObserver implements BookingObserverInterface
{
    private PDO $pdo;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
    }

    public function onEvent(string $eventName, array $payload): void
    {
        $referenceId = isset($payload['reference_id']) ? (int)$payload['reference_id'] : null;
        $details = (string)($payload['details'] ?? $eventName);

        if (!empty($payload['phone']) && !empty($payload['sms_message'])) {
            $dispatchNote = $this->dispatchSms((string)$payload['phone'], (string)$payload['sms_message']);
            $details .= ' | ' . $dispatchNote;
        }

        // Auto-widen audit_logs.details from VARCHAR(255) to TEXT on existing installations so full SMS logs never truncate
        try {
            $this->pdo->exec("ALTER TABLE audit_logs MODIFY details TEXT NOT NULL");
        } catch (\Throwable $ignore) {}

        $stmt = $this->pdo->prepare(
            "INSERT INTO audit_logs (event_name, reference_id, details) VALUES (?, ?, ?)"
        );
        $stmt->execute([$eventName, $referenceId, $details]);
    }

    /**
     * Normalize Ghanaian phone numbers to international 233XXXXXXXXX format
     */
    private function normalizeGhanaPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) === 10 && str_starts_with($digits, '0')) {
            return '233' . substr($digits, 1);
        }
        return $digits;
    }

    /**
     * Dispatch SMS via Arkesel v2 API when SMS_MODE === 'live', with safe offline sandbox fallback
     */
    private function dispatchSms(string $phone, string $message): string
    {
        $recipient = $this->normalizeGhanaPhone($phone);
        $mode = defined('SMS_MODE') ? SMS_MODE : 'sandbox';
        $apiKey = defined('ARKESEL_API_KEY') ? trim((string)ARKESEL_API_KEY) : '';
        $sender = defined('SMS_SENDER_ID') ? (string)SMS_SENDER_ID : 'CAMPUSHOSTL';

        if ($mode !== 'live' || $apiKey === '') {
            return "[SMS SANDBOX -> {$recipient}]: {$message}";
        }

        if (!function_exists('curl_init')) {
            return "[SMS FALLBACK (cURL disabled) -> {$recipient}]: {$message}";
        }

        $ch = curl_init('https://sms.arkesel.com/api/v2/sms/send');
        $postFields = json_encode([
            'sender'     => $sender,
            'message'    => $message,
            'recipients' => [$recipient],
        ]);

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $postFields,
            CURLOPT_TIMEOUT        => 8,
            CURLOPT_HTTPHEADER     => [
                'api-key: ' . $apiKey,
                'Content-Type: application/json',
                'Accept: application/json',
            ],
        ]);

        $response = curl_exec($ch);
        $httpCode = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlErr = curl_error($ch);
        curl_close($ch);

        if ($response !== false && $httpCode >= 200 && $httpCode < 300) {
            return "[SMS LIVE SENT via Arkesel -> {$recipient}]: {$message}";
        }

        $reason = $curlErr !== '' ? $curlErr : "HTTP {$httpCode}";
        return "[SMS OFFLINE FALLBACK ({$reason}) -> {$recipient}]: {$message}";
    }
}

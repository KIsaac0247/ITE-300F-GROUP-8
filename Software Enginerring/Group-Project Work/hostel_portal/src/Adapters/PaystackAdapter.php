<?php
declare(strict_types=1);

namespace App\Adapters;

use App\Interfaces\PaymentGatewayInterface;

class PaystackAdapter implements PaymentGatewayInterface
{
    private string $secretKey;
    private string $baseUrl = 'https://api.paystack.co';
    private bool $offlineSimulator;
    private string $defaultSubaccount;

    public function __construct(
        string $secretKey = PAYSTACK_SECRET_KEY,
        bool $offlineSimulator = PAYSTACK_OFFLINE_SIMULATOR,
        string $defaultSubaccount = ''
    ) {
        $this->secretKey = $secretKey;
        $this->offlineSimulator = $offlineSimulator;
        $this->defaultSubaccount = $defaultSubaccount;
    }

    public function initializeTransaction(float $amountGhs, string $email, string $reference, string $callbackUrl): array
    {
        // Offline / Sandbox Simulator fallback when internet or test key is unavailable
        if ($this->offlineSimulator || str_contains($this->secretKey, 'your_paystack_secret_key')) {
            $simUrl = BASE_URL . '/payment/sandbox_checkout.php?reference=' . urlencode($reference)
                    . '&amount=' . urlencode((string)$amountGhs)
                    . '&email=' . urlencode($email);
            return [
                'authorization_url' => $simUrl,
                'reference'         => $reference,
            ];
        }

        $body = [
            'email'        => $email,
            'amount'       => (int)round($amountGhs * 100), // Paystack expects pesewas
            'currency'     => 'GHS',
            'reference'    => $reference,
            'callback_url' => $callbackUrl,
        ];
        if ($this->defaultSubaccount !== '') {
            $body['subaccount'] = $this->defaultSubaccount;
        }
        $payload = json_encode($body);

        $ch = curl_init($this->baseUrl . '/transaction/initialize');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $payload,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->secretKey,
                'Content-Type: application/json',
            ],
            CURLOPT_TIMEOUT        => 15,
        ]);

        $response = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err || !$response) {
            throw new \RuntimeException('Unable to reach Paystack API: ' . $err);
        }

        $data = json_decode($response, true);
        if (empty($data['status']) || empty($data['data']['authorization_url'])) {
            throw new \RuntimeException($data['message'] ?? 'Paystack initialization failed.');
        }

        return [
            'authorization_url' => $data['data']['authorization_url'],
            'reference'         => $reference,
        ];
    }

    public function verifyTransaction(string $reference): array
    {
        if ($this->offlineSimulator || str_contains($this->secretKey, 'your_paystack_secret_key')) {
            $status = $_GET['sim_status'] ?? 'success';
            return [
                'verified' => ($status === 'success'),
                'channel'  => $_GET['sim_channel'] ?? 'mobile_money',
                'amount'   => (float)($_GET['sim_amount'] ?? 0),
                'message'  => ($status === 'success') ? 'Simulated Paystack payment verified.' : 'Simulated payment declined.',
            ];
        }

        $ch = curl_init($this->baseUrl . '/transaction/verify/' . rawurlencode($reference));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => [
                'Authorization: Bearer ' . $this->secretKey,
            ],
            CURLOPT_TIMEOUT        => 15,
        ]);

        $response = curl_exec($ch);
        $err = curl_error($ch);
        curl_close($ch);

        if ($err || !$response) {
            return ['verified' => false, 'channel' => '', 'amount' => 0.0, 'message' => 'Network error verifying payment.'];
        }

        $data = json_decode($response, true);
        $isSuccess = !empty($data['status']) && (($data['data']['status'] ?? '') === 'success');

        return [
            'verified' => $isSuccess,
            'channel'  => (string)($data['data']['channel'] ?? 'card'),
            'amount'   => isset($data['data']['amount']) ? ((float)$data['data']['amount'] / 100.0) : 0.0,
            'message'  => (string)($data['message'] ?? 'Verification completed'),
        ];
    }
}

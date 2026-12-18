<?php
declare(strict_types=1);

namespace App\Interfaces;

interface PaymentGatewayInterface
{
    /**
     * Initialize a payment session and return ['authorization_url' => string, 'reference' => string]
     */
    public function initializeTransaction(float $amountGhs, string $email, string $reference, string $callbackUrl): array;

    /**
     * Verify a transaction reference and return ['verified' => bool, 'channel' => string, 'amount' => float, 'message' => string]
     */
    public function verifyTransaction(string $reference): array;
}

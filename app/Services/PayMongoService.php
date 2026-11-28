<?php

namespace App\Services;

use Config\PayMongo;
use RuntimeException;

/**
 * PayMongo Checkout Sessions. The secret key never leaves the server.
 * Payment is confirmed only by reading the session back from PayMongo, never
 * by trusting the return URL.
 */
class PayMongoService
{
    private PayMongo $config;

    public function __construct()
    {
        $this->config = config(PayMongo::class);
    }

    public function isConfigured(): bool
    {
        return str_starts_with($this->config->secretKey, 'sk_');
    }

    public function hasWebhookSecret(): bool
    {
        return trim($this->config->webhookSecret) !== '';
    }

    /**
     * @param array<string, mixed> $appointment
     * @param array<string, mixed> $transaction
     * @param list<array<string, mixed>> $sessions
     *
     * @return array{id: string, checkout_url: string}
     */
    public function createCheckoutSession(array $appointment, array $transaction, array $sessions = []): array
    {
        $amount = (int) round((float) $transaction['deposit_amount'] * 100);

        if ($amount <= 0) {
            throw new RuntimeException('The deposit amount is invalid.');
        }

        $serviceNames = array_values(array_unique(array_map(
            static fn (array $session): string => (string) $session['service_name'],
            $sessions
        )));
        $visitReference = (string) ($appointment['visit_reference'] ?? $appointment['reference_number']);
        $description = 'Booking ' . $visitReference . ($serviceNames === [] ? '' : ': ' . implode(', ', $serviceNames));
        $payload = [
            'data' => [
                'attributes' => [
                    'line_items' => [[
                        'currency' => 'PHP',
                        'amount' => $amount,
                        'name' => count($serviceNames) > 1 ? 'Visit deposit' : ($serviceNames[0] ?? $appointment['service_name']) . ' deposit',
                        'quantity' => 1,
                        'description' => mb_substr($description, 0, 250),
                    ]],
                    'payment_method_types' => ['card', 'gcash', 'paymaya'],
                    'success_url' => site_url('payments/' . $appointment['id'] . '/return'),
                    'cancel_url' => site_url('payments/' . $appointment['id']),
                    'description' => 'LUMÉ deposit for ' . $visitReference,
                    'metadata' => [
                        'appointment_id' => (string) $appointment['id'],
                        'transaction_id' => (string) $transaction['id'],
                        'visit_id' => (string) ($appointment['visit_id'] ?? ''),
                        'reference_number' => $visitReference,
                        'session_count' => (string) max(1, count($sessions)),
                    ],
                ],
            ],
        ];

        $response = $this->request('POST', '/checkout_sessions', $payload);
        $data = $response['data'] ?? [];

        if (empty($data['id']) || empty($data['attributes']['checkout_url'])) {
            throw new RuntimeException('PayMongo did not return a checkout URL.');
        }

        return [
            'id' => (string) $data['id'],
            'checkout_url' => (string) $data['attributes']['checkout_url'],
        ];
    }

    /**
     * @return array{paid: bool, payment_id: ?string, method: ?string, amount: ?int, currency: ?string}
     */
    public function verifySession(string $sessionId): array
    {
        $response = $this->request('GET', '/checkout_sessions/' . rawurlencode($sessionId));
        $payments = $response['data']['attributes']['payments'] ?? [];

        foreach ($payments as $payment) {
            if (($payment['attributes']['status'] ?? '') === 'paid') {
                return [
                    'paid' => true,
                    'payment_id' => (string) ($payment['id'] ?? ''),
                    'method' => (string) ($payment['attributes']['source']['type'] ?? 'paymongo'),
                    'amount' => isset($payment['attributes']['amount']) ? (int) $payment['attributes']['amount'] : null,
                    'currency' => isset($payment['attributes']['currency']) ? (string) $payment['attributes']['currency'] : null,
                ];
            }
        }

        return ['paid' => false, 'payment_id' => null, 'method' => null, 'amount' => null, 'currency' => null];
    }

    /**
     * @return array{id: string, status: string}
     */
    public function refundPayment(string $paymentId, int $amount, string $notes): array
    {
        if ($paymentId === '' || $amount < 100) {
            throw new RuntimeException('The payment cannot be refunded.');
        }

        $payload = [
            'data' => [
                'attributes' => [
                    'amount' => $amount,
                    'payment_id' => $paymentId,
                    'reason' => 'requested_by_customer',
                    'notes' => mb_substr($notes, 0, 255),
                ],
            ],
        ];

        $response = $this->request('POST', '/refunds', $payload);
        $data = $response['data'] ?? [];

        if (empty($data['id'])) {
            throw new RuntimeException('PayMongo did not return a refund reference.');
        }

        return [
            'id' => (string) $data['id'],
            'status' => (string) ($data['attributes']['status'] ?? 'pending'),
        ];
    }

    /**
     * PayMongo signs `timestamp.body` with HMAC-SHA256. Header format:
     * `t=123,te=<test signature>,li=<live signature>`.
     */
    public function verifyWebhookSignature(string $rawBody, ?string $header): bool
    {
        if (! $this->hasWebhookSecret() || $header === null || $header === '') {
            return false;
        }

        $parts = [];

        foreach (explode(',', $header) as $segment) {
            $pair = explode('=', trim($segment), 2);

            if (count($pair) === 2) {
                $parts[$pair[0]] = $pair[1];
            }
        }

        $timestamp = $parts['t'] ?? null;
        $signature = $parts['te'] ?? $parts['li'] ?? null;

        if ($timestamp === null || $signature === null) {
            return false;
        }

        if (abs(time() - (int) $timestamp) > 300) {
            return false;
        }

        $expected = hash_hmac('sha256', $timestamp . '.' . $rawBody, $this->config->webhookSecret);

        return hash_equals($expected, $signature);
    }

    /**
     * @param array<string, mixed>|null $body
     *
     * @return array<string, mixed>
     */
    private function request(string $method, string $path, ?array $body = null): array
    {
        $handle = curl_init($this->config->baseUrl . $path);

        $headers = [
            'Accept: application/json',
            'Content-Type: application/json',
            'Authorization: Basic ' . base64_encode($this->config->secretKey . ':'),
        ];

        curl_setopt_array($handle, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST => $method,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 20,
        ]);

        if ($body !== null) {
            curl_setopt($handle, CURLOPT_POSTFIELDS, json_encode($body));
        }

        $raw = curl_exec($handle);
        $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        $error = curl_error($handle);
        curl_close($handle);

        if ($raw === false) {
            throw new RuntimeException('Could not reach PayMongo: ' . $error);
        }

        $decoded = json_decode((string) $raw, true);

        if ($status >= 400) {
            $detail = $decoded['errors'][0]['detail'] ?? 'request rejected';
            throw new RuntimeException('PayMongo error (' . $status . '): ' . $detail);
        }

        return is_array($decoded) ? $decoded : [];
    }
}

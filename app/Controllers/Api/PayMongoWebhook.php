<?php

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Services\AuditService;
use App\Services\PayMongoService;
use App\Services\ReservationService;
use Throwable;

/**
 * PayMongo webhook. Signature is verified, the event is deduplicated, and the
 * payment is re-read from PayMongo before any state change.
 */
class PayMongoWebhook extends BaseController
{
    public function handle()
    {
        $paymongo = new PayMongoService();

        if (! $paymongo->hasWebhookSecret()) {
            log_message('error', 'PayMongo webhook rejected: paymongo.webhookSecret is not configured.');

            return $this->response->setStatusCode(503)->setJSON(['error' => 'Webhook secret not configured.']);
        }

        $raw = $this->request->getBody();

        if (! $paymongo->verifyWebhookSignature($raw, $this->request->getHeaderLine('Paymongo-Signature'))) {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'Invalid signature.']);
        }

        $event = json_decode($raw, true);
        $eventId = (string) ($event['data']['id'] ?? '');
        $type = (string) ($event['data']['attributes']['type'] ?? '');
        $resource = $event['data']['attributes']['data'] ?? [];

        if ($eventId === '' || $resource === []) {
            return $this->response->setStatusCode(400)->setJSON(['error' => 'Malformed event.']);
        }

        $db = db_connect();

        if ($db->table('payment_events')->where('event_id', $eventId)->countAllResults() > 0) {
            return $this->response->setJSON(['received' => true, 'duplicate' => true]);
        }

        $isPaid = str_ends_with($type, '.paid');
        $isFailed = str_ends_with($type, '.failed');

        if (! $isPaid && ! $isFailed) {
            return $this->response->setJSON(['received' => true, 'ignored' => $type]);
        }

        $transaction = $this->findTransaction($resource);

        if (! $transaction) {
            log_message('warning', 'PayMongo event {event} could not be matched to a transaction.', ['event' => $eventId]);

            return $this->response->setStatusCode(503)->setJSON(['error' => 'Transaction not ready.']);
        }

        $transactionId = (int) $transaction['id'];
        $appointmentId = (int) $transaction['appointment_id'];

        try {
            if ($isFailed) {
                $this->recordFailure($transaction);

                return $this->response->setJSON(['received' => true]);
            }

            $sessionId = (string) ($transaction['paymongo_checkout_session_id'] ?? '');

            if ($sessionId === '') {
                log_message('warning', 'PayMongo paid event {event} has no checkout session.', ['event' => $eventId]);

                return $this->response->setStatusCode(503)->setJSON(['error' => 'Checkout not recorded yet.']);
            }

            // Trusted verification: never mark paid from the event payload alone.
            $result = $paymongo->verifySession($sessionId);

            if (! $result['paid']) {
                log_message('warning', 'PayMongo event {event} reported paid but session {session} is not paid.', [
                    'event' => $eventId,
                    'session' => $sessionId,
                ]);

                // No dedupe row yet: let the provider retry once the read catches up.
                return $this->response->setStatusCode(503)->setJSON(['error' => 'Payment not visible yet.']);
            }

            $db->table('payment_events')->insert([
                'event_id' => $eventId,
                'event_type' => $type,
                'appointment_id' => $appointmentId,
                'transaction_id' => $transactionId,
                'received_at' => date('Y-m-d H:i:s'),
            ]);

            $expected = (int) round((float) $transaction['deposit_amount'] * 100);

            if ($result['amount'] !== null && $result['amount'] !== $expected) {
                $this->flagForReview($transaction, $result);
                log_message('error', 'PayMongo amount mismatch on transaction {id}: expected {expected}, got {actual}.', [
                    'id' => $transactionId,
                    'expected' => $expected,
                    'actual' => $result['amount'],
                ]);

                return $this->response->setJSON(['received' => true, 'flagged' => true]);
            }

            $outcome = (new ReservationService())->markDepositPaid($transactionId, $result);

            log_message('info', 'PayMongo event {event} handled: {outcome}.', [
                'event' => $eventId,
                'outcome' => $outcome,
            ]);

            return $this->response->setJSON(['received' => true, 'outcome' => $outcome]);
        } catch (Throwable $e) {
            // Remove the dedupe marker so the provider retry can be processed.
            $db->table('payment_events')->where('event_id', $eventId)->delete();
            log_message('error', 'PayMongo event {event} failed: {msg}', [
                'event' => $eventId,
                'msg' => $e->getMessage(),
            ]);

            return $this->response->setStatusCode(500)->setJSON(['error' => 'Processing failed.']);
        }
    }

    /**
     * @param array<string, mixed> $resource
     *
     * @return array<string, mixed>|null
     */
    private function findTransaction(array $resource): ?array
    {
        $db = db_connect();
        $metadata = $resource['attributes']['metadata'] ?? [];

        if (! empty($metadata['transaction_id'])) {
            $row = $db->table('transactions')->where('id', (int) $metadata['transaction_id'])->get()->getRowArray();

            if ($row) {
                return $row;
            }
        }

        if (($resource['type'] ?? '') === 'checkout_session' && ! empty($resource['id'])) {
            $row = $db->table('transactions')
                ->where('paymongo_checkout_session_id', (string) $resource['id'])
                ->get()
                ->getRowArray();

            if ($row) {
                return $row;
            }
        }

        if (! empty($metadata['reference_number'])) {
            return $db->table('transactions t')
                ->join('appointments a', 'a.id = t.appointment_id')
                ->where('a.reference_number', (string) $metadata['reference_number'])
                ->select('t.*')
                ->get()
                ->getRowArray();
        }

        return null;
    }

    /**
     * @param array<string, mixed> $transaction
     */
    private function recordFailure(array $transaction): void
    {
        $now = date('Y-m-d H:i:s');

        db_connect()->table('transactions')
            ->where('id', (int) $transaction['id'])
            ->whereIn('payment_status', ['unpaid', 'checkout_pending'])
            ->update(['payment_status' => 'payment_failed', 'updated_at' => $now]);

        db_connect()->table('payment_attempts')
            ->where('transaction_id', (int) $transaction['id'])
            ->where('status', 'created')
            ->update(['status' => 'failed', 'updated_at' => $now]);

        (new AuditService())->record('payment.failed', null, 'transaction', (int) $transaction['id'], [
            'appointment_id' => (int) $transaction['appointment_id'],
        ]);
    }

    /**
     * @param array<string, mixed> $transaction
     * @param array{paid: bool, payment_id: ?string, method: ?string, amount: ?int, currency: ?string} $payment
     */
    private function flagForReview(array $transaction, array $payment): void
    {
        $now = date('Y-m-d H:i:s');

        db_connect()->table('transactions')
            ->where('id', (int) $transaction['id'])
            ->whereNotIn('payment_status', ReservationService::PAID_STATUSES)
            ->update([
                'payment_status' => 'refund_pending',
                'paymongo_payment_id' => $payment['payment_id'],
                'payment_method' => $payment['method'],
                'paid_at' => $now,
                'updated_at' => $now,
            ]);

        (new AuditService())->record('payment.refund_pending', null, 'transaction', (int) $transaction['id'], [
            'appointment_id' => (int) $transaction['appointment_id'],
            'reason' => 'amount_mismatch',
            'payment_id' => $payment['payment_id'],
        ]);
    }
}

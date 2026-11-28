<?php

namespace App\Controllers\Customer;

use App\Controllers\BaseController;
use App\Services\BookingService;
use App\Services\PayMongoService;
use App\Services\ReservationService;
use CodeIgniter\Exceptions\PageNotFoundException;
use RuntimeException;
use Throwable;

class PaymentController extends BaseController
{
    private BookingService $bookings;

    public function __construct()
    {
        $this->bookings = new BookingService();
    }

    public function show($appointmentId = null)
    {
        $appointment = $this->ownedAppointment((int) $appointmentId);

        return view('payment/show', [
            'title' => 'Deposit payment',
            'appointment' => $appointment,
            'paymongoReady' => (new PayMongoService())->isConfigured(),
        ]);
    }

    public function checkout($appointmentId = null)
    {
        $appointment = $this->ownedAppointment((int) $appointmentId);
        $paymentUrl = site_url('payments/' . $appointment['id']);

        if (in_array($appointment['payment_status'], ReservationService::PAID_STATUSES, true)) {
            return redirect()->to($paymentUrl)->with('success', 'Your deposit has already been received.');
        }

        if ($appointment['status'] !== 'pending_payment' || empty($appointment['transaction_id'])) {
            return redirect()->to($paymentUrl)->with('error', 'This reservation is not awaiting a deposit.');
        }

        if ($appointment['payment_expires_at'] !== null && strtotime($appointment['payment_expires_at']) < time()) {
            return redirect()->to($paymentUrl)
                ->with('error', 'The payment hold for this reservation has ended. Please book again.');
        }

        $paymongo = new PayMongoService();

        if (! $paymongo->isConfigured()) {
            return redirect()->to($paymentUrl)->with('error', 'Online payment is not available yet.');
        }

        $db = db_connect();

        // shortcut: the row lock spans the PayMongo call; queue this if volume grows.
        $db->transBegin();

        try {
            $db->query('SELECT id FROM transactions WHERE id = ? FOR UPDATE', [(int) $appointment['transaction_id']]);

            // Reuse an open checkout session instead of creating duplicates.
            $attempt = $db->table('payment_attempts')
                ->where('transaction_id', (int) $appointment['transaction_id'])
                ->where('status', 'created')
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();

            if ($attempt) {
                $result = $paymongo->verifySession($attempt['checkout_session_id']);

                if ($result['paid']) {
                    $db->transCommit();
                    $outcome = (new ReservationService())->markDepositPaid((int) $appointment['transaction_id'], $result);

                    return redirect()->to($paymentUrl)->with(
                        $outcome === 'refund_pending' ? 'error' : 'success',
                        $this->outcomeMessage($outcome)
                    );
                }

                if (! empty($attempt['checkout_url'])) {
                    $db->transCommit();

                    return redirect()->to($attempt['checkout_url']);
                }
            }

            $session = $paymongo->createCheckoutSession($appointment, [
                'id' => (int) $appointment['transaction_id'],
                'deposit_amount' => $appointment['deposit_amount'],
            ], $appointment['visit_sessions']);

            $now = date('Y-m-d H:i:s');

            $db->table('payment_attempts')->insert([
                'transaction_id' => (int) $appointment['transaction_id'],
                'checkout_session_id' => $session['id'],
                'checkout_url' => $session['checkout_url'],
                'amount' => $appointment['deposit_amount'],
                'status' => 'created',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $db->table('transactions')
                ->where('id', (int) $appointment['transaction_id'])
                ->update([
                    'paymongo_checkout_session_id' => $session['id'],
                    'payment_status' => 'checkout_pending',
                    'updated_at' => $now,
                ]);

            $db->transCommit();

            return redirect()->to($session['checkout_url']);
        } catch (RuntimeException $e) {
            $db->transRollback();

            return redirect()->to($paymentUrl)->with('error', $e->getMessage());
        } catch (Throwable $e) {
            $db->transRollback();

            throw $e;
        }
    }

    /**
     * Return URL. Never treats arrival as proof of payment: the session is
     * read back from PayMongo and reconciliation decides the outcome.
     */
    public function complete($appointmentId = null)
    {
        $appointment = $this->ownedAppointment((int) $appointmentId);
        $paymentUrl = site_url('payments/' . $appointment['id']);

        if (empty($appointment['paymongo_checkout_session_id'])) {
            return redirect()->to($paymentUrl);
        }

        try {
            $result = (new PayMongoService())->verifySession($appointment['paymongo_checkout_session_id']);
        } catch (RuntimeException $e) {
            return redirect()->to($paymentUrl)
                ->with('error', 'We could not confirm the payment yet. Refresh this page in a moment.');
        }

        if (! $result['paid']) {
            return redirect()->to($paymentUrl)
                ->with('error', 'Payment is still processing or was not completed. Your reservation stays pending until the hold ends.');
        }

        try {
            $outcome = (new ReservationService())->markDepositPaid((int) $appointment['transaction_id'], $result);
        } catch (RuntimeException $e) {
            log_message('error', 'Payment reconciliation failed for appointment {id}: {msg}', [
                'id' => $appointment['id'],
                'msg' => $e->getMessage(),
            ]);

            return redirect()->to($paymentUrl)
                ->with('error', 'We received your payment but could not confirm it automatically. The salon will review it.');
        }

        return redirect()->to($paymentUrl)->with(
            $outcome === 'refund_pending' ? 'error' : 'success',
            $this->outcomeMessage($outcome)
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function ownedAppointment(int $appointmentId): array
    {
        $reservations = new ReservationService();
        $reservations->expireDueHolds();
        $reservations->completePastAppointments();

        $appointment = $this->bookings->findOwned($appointmentId, (int) session('user_id'));

        if (! $appointment) {
            throw PageNotFoundException::forPageNotFound();
        }

        $appointment['visit_sessions'] = ! empty($appointment['visit_id'])
            ? $this->bookings->visitSessions((int) $appointment['visit_id'], (int) session('user_id'))
            : [];

        return $appointment;
    }

    private function outcomeMessage(string $outcome): string
    {
        return $outcome === 'refund_pending'
            ? 'Your payment was received after the reservation was released. The slot is not confirmed; the salon will contact you about a refund.'
            : 'Your deposit has been received. Your appointment is confirmed.';
    }
}

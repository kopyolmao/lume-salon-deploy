<?php

use App\Services\BookingService;
use App\Services\ReservationService;
use CodeIgniter\Database\Exceptions\DatabaseException;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use Config\PayMongo;

/**
 * @internal
 */
final class ReservationLifecycleTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh = true;
    protected $namespace = 'App';

    private int $serviceId;
    private int $stylistId;
    private int $customerId;
    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->date = date('Y-m-d', strtotime('+7 days'));
        $weekday = (int) date('w', strtotime($this->date));
        $now = date('Y-m-d H:i:s');

        $this->stylistId = $this->insertUser('stylist@example.test', 'stylist');
        $this->customerId = $this->insertUser('customer@example.test', 'customer');

        $this->db->table('services')->insert([
            'name' => 'Haircut',
            'slug' => 'haircut',
            'description' => 'Basic haircut',
            'duration_minutes' => 30,
            'price' => 500.00,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->serviceId = (int) $this->db->insertID();

        $this->db->table('stylist_skills')->insert([
            'stylist_id' => $this->stylistId,
            'service_id' => $this->serviceId,
        ]);

        $this->db->table('stylist_schedules')->insert([
            'stylist_id' => $this->stylistId,
            'day_of_week' => $weekday,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'is_working_day' => 1,
        ]);
    }

    public function testUnpaidHoldExpiresAfterDeadline(): void
    {
        $booking = $this->book();

        $this->db->table('appointments')->where('id', $booking['appointment']['id'])
            ->update(['payment_expires_at' => date('Y-m-d H:i:s', time() - 60)]);

        $stats = (new ReservationService())->expireDueHolds();

        $this->assertSame(1, $stats['expired']);
        $this->assertSame('expired', $this->appointmentStatus($booking['appointment']['id']));
        $this->assertSame('expired', $this->paymentStatus($booking['transaction']['id']));
    }

    public function testMultiSessionVisitExpiresAsOneHold(): void
    {
        $visit = $this->bookVisit();
        $this->db->table('appointments')->where('visit_id', $visit['visit']['id'])
            ->update(['payment_expires_at' => date('Y-m-d H:i:s', time() - 60)]);

        $stats = (new ReservationService())->expireDueHolds();

        $this->assertSame(1, $stats['expired']);
        $this->seeNumRecords(2, 'appointments', ['visit_id' => $visit['visit']['id'], 'status' => 'expired']);
        $this->assertSame('expired', $this->paymentStatus($visit['transaction']['id']));
    }

    public function testPaidVisitConfirmsEverySessionTogether(): void
    {
        $visit = $this->bookVisit();
        $paid = $this->paid();
        $paid['amount'] = 25000;

        $outcome = (new ReservationService())->markDepositPaid($visit['transaction']['id'], $paid);

        $this->assertSame('confirmed', $outcome);
        $this->seeNumRecords(2, 'appointments', ['visit_id' => $visit['visit']['id'], 'status' => 'confirmed']);
        $this->assertSame('deposit_paid', $this->paymentStatus($visit['transaction']['id']));
    }

    public function testCancellingVisitCancelsAllSessionsAndFlagsOneRefund(): void
    {
        $visit = $this->bookVisit();
        $paid = $this->paid();
        $paid['amount'] = 25000;
        (new ReservationService())->markDepositPaid($visit['transaction']['id'], $paid);

        (new ReservationService())->cancel($visit['appointments'][0]['id'], $this->customerId);

        $this->seeNumRecords(2, 'appointments', ['visit_id' => $visit['visit']['id'], 'status' => 'cancelled']);
        $this->assertSame('refund_pending', $this->paymentStatus($visit['transaction']['id']));
    }

    public function testPaidAppointmentNeverExpires(): void
    {
        $booking = $this->book();
        (new ReservationService())->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->db->table('appointments')->where('id', $booking['appointment']['id'])
            ->update(['payment_expires_at' => date('Y-m-d H:i:s', time() - 3600)]);

        $stats = (new ReservationService())->expireDueHolds();

        $this->assertSame(0, $stats['expired']);
        $this->assertSame('confirmed', $this->appointmentStatus($booking['appointment']['id']));
        $this->assertSame('deposit_paid', $this->paymentStatus($booking['transaction']['id']));
    }

    public function testDelayedPaymentNotificationConfirmsReservation(): void
    {
        $booking = $this->book();
        $this->db->table('appointments')->where('id', $booking['appointment']['id'])
            ->update(['payment_expires_at' => date('Y-m-d H:i:s', time() - 60)]);

        // The provider succeeded inside the window; the notice arrives late.
        $outcome = (new ReservationService())->markDepositPaid($booking['transaction']['id'], $this->paid());
        $stats = (new ReservationService())->expireDueHolds();

        $this->assertSame('confirmed', $outcome);
        $this->assertSame(0, $stats['expired']);
        $this->assertSame('confirmed', $this->appointmentStatus($booking['appointment']['id']));
    }

    public function testLatePaymentAfterExpiryReconfirmsFreeSlot(): void
    {
        $booking = $this->book();
        (new ReservationService())->expireDueHolds(true);

        $this->db->table('appointments')->where('id', $booking['appointment']['id'])
            ->update(['payment_expires_at' => date('Y-m-d H:i:s', time() - 60)]);
        (new ReservationService())->expireDueHolds(true);
        $this->assertSame('expired', $this->appointmentStatus($booking['appointment']['id']));

        $outcome = (new ReservationService())->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->assertSame('reconfirmed', $outcome);
        $this->assertSame('confirmed', $this->appointmentStatus($booking['appointment']['id']));
    }

    public function testLatePaymentOnReassignedSlotIsFlaggedForRefund(): void
    {
        $first = $this->book();
        $this->expireNow($first['appointment']['id']);

        // Someone else takes the released slot.
        $second = $this->book();
        (new ReservationService())->markDepositPaid($second['transaction']['id'], $this->paid());

        $outcome = (new ReservationService())->markDepositPaid($first['transaction']['id'], $this->paid());

        $this->assertSame('refund_pending', $outcome);
        $this->assertSame('expired', $this->appointmentStatus($first['appointment']['id']));
        $this->assertSame('refund_pending', $this->paymentStatus($first['transaction']['id']));
    }

    public function testCancellingPaidReservationFlagsRefund(): void
    {
        $booking = $this->book();
        (new ReservationService())->markDepositPaid($booking['transaction']['id'], $this->paid());

        (new ReservationService())->cancel($booking['appointment']['id'], $this->customerId);

        $this->assertSame('cancelled', $this->appointmentStatus($booking['appointment']['id']));
        $this->assertSame('refund_pending', $this->paymentStatus($booking['transaction']['id']));
    }

    public function testInvalidTransitionsAreRejected(): void
    {
        $booking = $this->book();

        $this->expectException(RuntimeException::class);
        (new ReservationService())->transition($booking['appointment']['id'], 'completed');
    }

    public function testCompletedCannotReturnToPendingPayment(): void
    {
        $booking = $this->book();
        (new ReservationService())->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->moveAppointmentToNow($booking['appointment']['id'], -3600, 3600);
        (new ReservationService())->transition($booking['appointment']['id'], 'in_progress');

        $this->moveAppointmentToNow($booking['appointment']['id'], -7200, -60);
        (new ReservationService())->transition($booking['appointment']['id'], 'completed');

        $this->expectException(RuntimeException::class);
        (new ReservationService())->transition($booking['appointment']['id'], 'pending_payment');
    }

    public function testPastCheckedInAppointmentCompletesAutomatically(): void
    {
        $booking = $this->book();
        $service = new ReservationService();
        $service->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->moveAppointmentToNow($booking['appointment']['id'], -3600, 3600);
        $service->transition($booking['appointment']['id'], 'in_progress');

        $this->db->table('appointments')
            ->where('id', $booking['appointment']['id'])
            ->update([
                'appointment_date' => date('Y-m-d', strtotime('-1 day')),
                'start_time' => '09:00:00',
                'end_time' => '10:00:00',
            ]);

        $this->assertSame(1, $service->completePastAppointments());
        $this->assertSame('completed', $this->appointmentStatus($booking['appointment']['id']));

        $row = $this->db->table('appointments')->where('id', $booking['appointment']['id'])->get()->getRowArray();
        $this->assertNotNull($row['completed_at']);
    }

    public function testUnattendedPastAppointmentBecomesNoShow(): void
    {
        $booking = $this->book();
        $service = new ReservationService();
        $service->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->moveAppointmentToNow($booking['appointment']['id'], -7200, -3600);

        $this->assertSame(1, $service->completePastAppointments());
        $this->assertSame('no_show', $this->appointmentStatus($booking['appointment']['id']));

        $row = $this->db->table('appointments')->where('id', $booking['appointment']['id'])->get()->getRowArray();
        $this->assertNull($row['started_at']);
        $this->assertNull($row['completed_at']);
    }

    public function testCheckInBeforeStartIsRejected(): void
    {
        $booking = $this->book();
        (new ReservationService())->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Check-in opens at');

        (new ReservationService())->transition($booking['appointment']['id'], 'in_progress');
    }

    public function testCheckInAfterEndIsRejected(): void
    {
        $booking = $this->book();
        $service = new ReservationService();
        $service->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->moveAppointmentToNow($booking['appointment']['id'], -7200, -60);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('already ended');

        $service->transition($booking['appointment']['id'], 'in_progress');
    }

    public function testCheckInRecordsActualStart(): void
    {
        $booking = $this->book();
        $service = new ReservationService();
        $service->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->moveAppointmentToNow($booking['appointment']['id'], -60, 1800);
        $service->transition($booking['appointment']['id'], 'in_progress');

        $row = $this->db->table('appointments')->where('id', $booking['appointment']['id'])->get()->getRowArray();

        $this->assertNotNull($row['started_at']);
        $this->assertLessThanOrEqual(time(), strtotime($row['started_at']));
    }

    public function testCompletionBeforeEndIsRejected(): void
    {
        $booking = $this->book();
        $service = new ReservationService();
        $service->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->moveAppointmentToNow($booking['appointment']['id'], -600, 600);
        $service->transition($booking['appointment']['id'], 'in_progress');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Completion opens at');

        $service->transition($booking['appointment']['id'], 'completed');
    }

    public function testSameSlotCannotBeBookedTwice(): void
    {
        $this->book();

        $this->expectException(RuntimeException::class);
        $this->book();
    }

    public function testInProgressAppointmentStillBlocksItsSlot(): void
    {
        $booking = $this->book();
        (new ReservationService())->markDepositPaid($booking['transaction']['id'], $this->paid());

        // Slot blocking only; timing transitions have their own tests.
        $this->db->table('appointments')
            ->where('id', $booking['appointment']['id'])
            ->update(['status' => 'in_progress']);

        $available = (new BookingService())->availableStylists($this->serviceId, $this->date, '09:00');

        $this->assertSame([], $available);
    }

    public function testExpirySkipsOpenCheckoutWithoutReconciliation(): void
    {
        $booking = $this->book();

        $this->db->table('transactions')->where('id', $booking['transaction']['id'])->update([
            'payment_status' => 'checkout_pending',
            'paymongo_checkout_session_id' => 'cs_test_open',
        ]);
        $this->db->table('appointments')->where('id', $booking['appointment']['id'])
            ->update(['payment_expires_at' => date('Y-m-d H:i:s', time() - 60)]);

        $stats = (new ReservationService())->expireDueHolds();

        $this->assertSame(0, $stats['expired']);
        $this->assertSame(1, $stats['skipped']);
        $this->assertSame('pending_payment', $this->appointmentStatus($booking['appointment']['id']));
    }

    public function testDuplicatePaymentIsIdempotent(): void
    {
        $booking = $this->book();
        $service = new ReservationService();

        $this->assertSame('confirmed', $service->markDepositPaid($booking['transaction']['id'], $this->paid()));
        $this->assertSame('already_paid', $service->markDepositPaid($booking['transaction']['id'], $this->paid()));
        $this->assertSame('deposit_paid', $this->paymentStatus($booking['transaction']['id']));
    }

    public function testDuplicateWebhookEventIsRejectedByUniqueKey(): void
    {
        $row = [
            'event_id' => 'evt_duplicate',
            'event_type' => 'checkout_session.payment.paid',
            'appointment_id' => null,
            'transaction_id' => null,
            'received_at' => date('Y-m-d H:i:s'),
        ];

        $this->db->table('payment_events')->insert($row);

        $this->expectException(DatabaseException::class);
        $this->db->table('payment_events')->insert($row);
    }

    public function testWebhookSignatureVerification(): void
    {
        $config = config(PayMongo::class);
        $config->webhookSecret = 'whsec_test_secret';

        $service = new \App\Services\PayMongoService();
        $body = '{"data":{"id":"evt_1"}}';
        $timestamp = (string) time();
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, 'whsec_test_secret');

        $this->assertTrue($service->verifyWebhookSignature($body, 't=' . $timestamp . ',te=' . $signature));
        $this->assertFalse($service->verifyWebhookSignature($body, 't=' . $timestamp . ',te=deadbeef'));
        $this->assertFalse($service->verifyWebhookSignature($body . ' ', 't=' . $timestamp . ',te=' . $signature));
    }

    public function testLatePaymentForPastStartIsFlaggedForRefund(): void
    {
        $booking = $this->book();
        $this->expireNow($booking['appointment']['id']);
        $this->moveAppointmentToNow($booking['appointment']['id'], -7200, -3600);

        $outcome = (new ReservationService())->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->assertSame('refund_pending', $outcome);
        $this->assertSame('expired', $this->appointmentStatus($booking['appointment']['id']));
    }

    public function testCancellingAfterStartIsRejected(): void
    {
        $booking = $this->book();
        $this->moveAppointmentToNow($booking['appointment']['id'], -3600, 3600);

        $this->expectException(RuntimeException::class);
        (new ReservationService())->cancel($booking['appointment']['id'], $this->customerId);
    }

    public function testAutoCloseStampsScheduledEnd(): void
    {
        $booking = $this->book();
        $service = new ReservationService();
        $service->markDepositPaid($booking['transaction']['id'], $this->paid());
        $this->moveAppointmentToNow($booking['appointment']['id'], -3600, 3600);
        $service->transition($booking['appointment']['id'], 'in_progress');

        $this->db->table('appointments')->where('id', $booking['appointment']['id'])->update([
            'appointment_date' => date('Y-m-d', strtotime('-1 day')),
            'start_time' => '09:00:00',
            'end_time' => '10:00:00',
        ]);

        $this->assertSame(1, $service->completePastAppointments());
        $row = $this->db->table('appointments')->where('id', $booking['appointment']['id'])->get()->getRowArray();
        $this->assertSame(date('Y-m-d', strtotime('-1 day')) . ' 10:00:00', $row['completed_at']);
    }

    public function testWebhookSignatureRejectsOldTimestamp(): void
    {
        $config = config(PayMongo::class);
        $config->webhookSecret = 'whsec_test_secret';

        $service = new \App\Services\PayMongoService();
        $body = '{"data":{"id":"evt_old"}}';
        $timestamp = (string) (time() - 900);
        $signature = hash_hmac('sha256', $timestamp . '.' . $body, 'whsec_test_secret');

        $this->assertFalse($service->verifyWebhookSignature($body, 't=' . $timestamp . ',te=' . $signature));
    }

    public function testOffGridTimeIsRejectedByServer(): void
    {
        $this->expectException(RuntimeException::class);

        (new BookingService())->book($this->customerId, $this->serviceId, $this->stylistId, $this->date, '09:07');
    }

    public function testDateOutsideBookingWindowIsRejected(): void
    {
        $far = date('Y-m-d', strtotime('+ ' . (BookingService::DATE_WINDOW_DAYS + 1) . ' days'));

        $this->expectException(RuntimeException::class);

        (new BookingService())->book($this->customerId, $this->serviceId, $this->stylistId, $far, '09:00');
    }

    public function testCollectBalanceMarksTransactionFullyPaid(): void
    {
        $booking = $this->book();
        (new ReservationService())->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->db->table('appointments')->where('id', $booking['appointment']['id'])
            ->update(['status' => 'in_progress']);

        (new ReservationService())->collectBalance($booking['transaction']['id'], 'cash', $this->stylistId);

        $transaction = $this->db->table('transactions')->where('id', $booking['transaction']['id'])->get()->getRowArray();

        $this->assertSame('fully_paid', $transaction['payment_status']);
        $this->assertSame(0.0, (float) $transaction['remaining_balance']);
        $this->assertSame('cash', $transaction['balance_method']);
        $this->assertNotNull($transaction['balance_paid_at']);
    }

    public function testBalanceCannotBeCollectedBeforeCheckIn(): void
    {
        $booking = $this->book();
        (new ReservationService())->markDepositPaid($booking['transaction']['id'], $this->paid());

        $this->expectException(RuntimeException::class);
        (new ReservationService())->collectBalance($booking['transaction']['id'], 'cash', $this->stylistId);
    }

    private function moveAppointmentToNow(int $appointmentId, int $startOffset, int $endOffset): void
    {
        $start = time() + $startOffset;
        $end = time() + $endOffset;
        $date = date('Y-m-d', $start);

        if (date('Y-m-d', $end) !== $date) {
            $end = strtotime($date . ' 23:59:59');
        }

        $this->db->table('appointments')->where('id', $appointmentId)->update([
            'appointment_date' => $date,
            'start_time' => date('H:i:s', $start),
            'end_time' => date('H:i:s', $end),
        ]);
    }

    private function insertUser(string $email, string $role): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('users')->insert([
            'first_name' => ucfirst($role),
            'last_name' => 'Tester',
            'email' => $email,
            'phone' => '09170000000',
            'password_hash' => password_hash('secret', PASSWORD_DEFAULT),
            'role' => $role,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    /**
     * @return array{appointment: array<string, mixed>, transaction: array<string, mixed>}
     */
    private function book(): array
    {
        return (new BookingService())->book($this->customerId, $this->serviceId, $this->stylistId, $this->date, '09:00');
    }

    /**
     * @return array{visit: array<string, mixed>, appointments: list<array<string, mixed>>, transaction: array<string, mixed>}
     */
    private function bookVisit(): array
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('services')->insert([
            'name' => 'Manicure',
            'slug' => 'manicure',
            'description' => 'Nail care',
            'duration_minutes' => 30,
            'price' => 750.00,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $secondServiceId = (int) $this->db->insertID();
        $this->db->table('stylist_skills')->insert([
            'stylist_id' => $this->stylistId,
            'service_id' => $secondServiceId,
        ]);

        return (new BookingService())->bookVisit($this->customerId, [
            ['service_id' => $this->serviceId, 'appointment_date' => $this->date, 'time' => '09:00'],
            ['service_id' => $secondServiceId, 'appointment_date' => $this->date, 'time' => '09:30'],
        ]);
    }

    /**
     * @return array{paid: bool, payment_id: ?string, method: ?string, amount: ?int, currency: ?string}
     */
    private function paid(): array
    {
        return [
            'paid' => true,
            'payment_id' => 'pay_test',
            'method' => 'card',
            'amount' => 10000,
            'currency' => 'PHP',
        ];
    }

    private function expireNow(int $appointmentId): void
    {
        $this->db->table('appointments')->where('id', $appointmentId)
            ->update(['payment_expires_at' => date('Y-m-d H:i:s', time() - 60)]);

        (new ReservationService())->expireDueHolds(true);
    }

    private function appointmentStatus(int $appointmentId): string
    {
        return (string) $this->db->table('appointments')->where('id', $appointmentId)->get()->getRowArray()['status'];
    }

    private function paymentStatus(int $transactionId): string
    {
        return (string) $this->db->table('transactions')->where('id', $transactionId)->get()->getRowArray()['payment_status'];
    }
}

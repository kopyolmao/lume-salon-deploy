<?php

use App\Services\BookingService;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * @internal
 */
final class BookingServiceTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh = true;
    protected $namespace = 'App';

    private int $serviceId;
    private int $stylistId;
    private string $date;

    protected function setUp(): void
    {
        parent::setUp();

        $this->date = date('Y-m-d', strtotime('+7 days'));
        $weekday = (int) date('w', strtotime($this->date));
        $now = date('Y-m-d H:i:s');

        $this->db->table('users')->insert([
            'first_name' => 'Jane',
            'last_name' => 'Stylist',
            'email' => 'stylist@example.test',
            'phone' => '09170000000',
            'password_hash' => password_hash('secret', PASSWORD_DEFAULT),
            'role' => 'stylist',
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->stylistId = (int) $this->db->insertID();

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

    public function testExactMinuteWithinShiftIsAvailable(): void
    {
        $stylists = (new BookingService())->availableStylists($this->serviceId, $this->date, '09:07');

        $this->assertSame($this->stylistId, $stylists[0]['stylist_id']);
        $this->assertSame('Jane Stylist', $stylists[0]['stylist_name']);
    }

    public function testServiceMustFinishInsideShift(): void
    {
        $service = new BookingService();

        $this->assertNotSame([], $service->availableStylists($this->serviceId, $this->date, '11:30'));
        $this->assertSame([], $service->availableStylists($this->serviceId, $this->date, '11:31'));
    }

    public function testOverlapBlocksExactMinuteButAdjacentTimeIsFree(): void
    {
        $this->insertAppointment('10:00:00', '11:00:00');
        $service = new BookingService();

        $this->assertSame([], $service->availableStylists($this->serviceId, $this->date, '10:30'));
        $this->assertNotSame([], $service->availableStylists($this->serviceId, $this->date, '09:30'));
        $this->assertNotSame([], $service->availableStylists($this->serviceId, $this->date, '11:00'));
    }

    public function testCancelledAppointmentDoesNotBlock(): void
    {
        $this->insertAppointment('10:00:00', '11:00:00', 'cancelled');

        $this->assertNotSame([], (new BookingService())->availableStylists($this->serviceId, $this->date, '10:30'));
    }

    public function testApprovedTimeOffRemovesStylist(): void
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('time_off_requests')->insert([
            'stylist_id' => $this->stylistId,
            'start_date' => $this->date,
            'end_date' => $this->date,
            'reason' => 'Leave',
            'status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertSame([], (new BookingService())->availableStylists($this->serviceId, $this->date, '10:00'));
    }

    public function testBlockedTimeRemovesStylistOnlyForThatWindow(): void
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('stylist_blocks')->insert([
            'stylist_id' => $this->stylistId,
            'block_date' => $this->date,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'reason' => 'Training',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $service = new BookingService();

        $this->assertSame([], $service->availableStylists($this->serviceId, $this->date, '10:30'));
        $this->assertNotSame([], $service->availableStylists($this->serviceId, $this->date, '09:30'));
        $this->assertNotSame([], $service->availableStylists($this->serviceId, $this->date, '11:00'));
    }

    public function testBookingInsideBlockedTimeIsRejected(): void
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('stylist_blocks')->insert([
            'stylist_id' => $this->stylistId,
            'block_date' => $this->date,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->expectException(RuntimeException::class);
        (new BookingService())->book($this->insertCustomer(), $this->serviceId, $this->stylistId, $this->date, '10:00');
    }

    public function testBlockOnlyAppliesToItsOwnDate(): void
    {
        $now = date('Y-m-d H:i:s');
        $tomorrow = date('Y-m-d', strtotime($this->date . ' +1 day'));
        $weekday = (int) date('w', strtotime($tomorrow));

        $this->db->table('stylist_schedules')->insert([
            'stylist_id' => $this->stylistId,
            'day_of_week' => $weekday,
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'is_working_day' => 1,
        ]);

        $this->db->table('stylist_blocks')->insert([
            'stylist_id' => $this->stylistId,
            'block_date' => $this->date,
            'start_time' => '10:00:00',
            'end_time' => '11:00:00',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertNotSame([], (new BookingService())->availableStylists($this->serviceId, $tomorrow, '10:30'));
    }

    public function testReplacementStylistsExcludeCurrentBusyStylist(): void
    {
        $appointmentId = $this->insertAppointment('10:00:00', '10:30:00');
        $other = $this->insertStylist('Zoe', 'Stylist', 'zoe@example.test');
        $this->insertAppointment('10:00:00', '10:30:00', 'confirmed', $other);

        $alternatives = (new BookingService())->replacementStylists($appointmentId);

        $this->assertSame([], $alternatives);
    }

    public function testReassignMovesAppointmentToFreeStylist(): void
    {
        $appointmentId = $this->insertAppointment('10:00:00', '10:30:00');
        $other = $this->insertStylist('Zoe', 'Stylist', 'zoe@example.test');

        (new BookingService())->reassign($appointmentId, $other);

        $stylistId = (int) $this->db->table('appointments')->where('id', $appointmentId)->get()->getRowArray()['stylist_id'];

        $this->assertSame($other, $stylistId);
    }

    public function testReassignToBusyStylistIsRejected(): void
    {
        $appointmentId = $this->insertAppointment('10:00:00', '10:30:00');
        $other = $this->insertStylist('Zoe', 'Stylist', 'zoe@example.test');
        $this->insertAppointment('10:00:00', '10:30:00', 'confirmed', $other);

        $this->expectException(RuntimeException::class);
        (new BookingService())->reassign($appointmentId, $other);
    }

    public function testReassignToUnqualifiedStylistIsRejected(): void
    {
        $appointmentId = $this->insertAppointment('10:00:00', '10:30:00');
        $other = $this->insertStylist('Zoe', 'Stylist', 'zoe@example.test');
        $this->db->table('stylist_skills')->where('stylist_id', $other)->delete();

        $this->expectException(RuntimeException::class);
        (new BookingService())->reassign($appointmentId, $other);
    }

    public function testPendingTimeOffKeepsStylist(): void
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('time_off_requests')->insert([
            'stylist_id' => $this->stylistId,
            'start_date' => $this->date,
            'end_date' => $this->date,
            'reason' => 'Leave',
            'status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $this->assertNotSame([], (new BookingService())->availableStylists($this->serviceId, $this->date, '10:00'));
    }

    public function testNonWorkingWeekdayHasNoStylists(): void
    {
        $this->db->table('stylist_schedules')
            ->where('stylist_id', $this->stylistId)
            ->update(['is_working_day' => 0]);

        $this->assertSame([], (new BookingService())->availableStylists($this->serviceId, $this->date, '10:00'));
    }

    public function testInactiveServiceHasNoStylists(): void
    {
        $this->db->table('services')->where('id', $this->serviceId)->update(['is_active' => 0]);

        $this->assertSame([], (new BookingService())->availableStylists($this->serviceId, $this->date, '10:00'));
    }

    public function testBookingAtExactMinuteAssignsStylistAndFullDuration(): void
    {
        $booking = (new BookingService())->bookAt($this->insertCustomer(), $this->serviceId, $this->date, '10:07');

        $this->assertSame($this->stylistId, $booking['appointment']['stylist_id']);
        $this->assertSame('10:07', $booking['appointment']['start_time']);
        $this->assertSame('10:37', $booking['appointment']['end_time']);
    }

    public function testVisitBooksMultipleServicesWithOneAggregateDeposit(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('services')->insert([
            'name' => 'Manicure',
            'slug' => 'manicure',
            'description' => 'Nail care',
            'duration_minutes' => 45,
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

        $visit = (new BookingService())->bookVisit($this->insertCustomer(), [
            ['service_id' => $secondServiceId, 'appointment_date' => $this->date, 'time' => '09:30'],
            ['service_id' => $this->serviceId, 'appointment_date' => $this->date, 'time' => '09:00'],
        ]);

        $this->assertCount(2, $visit['appointments']);
        $this->assertSame('09:00', $visit['appointments'][0]['start_time']);
        $this->assertSame('09:30', $visit['appointments'][1]['start_time']);
        $this->assertSame($visit['appointments'][0]['id'], $visit['transaction']['appointment_id']);
        $this->assertSame($visit['visit']['id'], $visit['transaction']['visit_id']);
        $this->assertSame(1250.0, $visit['transaction']['total_amount']);
        $this->assertSame(250.0, $visit['transaction']['deposit_amount']);
        $this->assertSame(1000.0, $visit['transaction']['remaining_balance']);
        $this->seeNumRecords(1, 'transactions', ['visit_id' => $visit['visit']['id']]);
    }

    public function testVisitAddonsExtendSessionDurationAndTotal(): void
    {
        $addonId = $this->insertAddon($this->serviceId, 60);

        $visit = (new BookingService())->bookVisit($this->insertCustomer(), [
            ['service_id' => $this->serviceId, 'appointment_date' => $this->date, 'time' => '09:00', 'addon_ids' => [$addonId]],
        ]);

        $this->assertSame('10:30', $visit['appointments'][0]['end_time']);
        $this->assertSame(800.0, $visit['transaction']['total_amount']);
        $this->assertSame(160.0, $visit['transaction']['deposit_amount']);
        $this->seeNumRecords(1, 'appointment_addons', [
            'appointment_id' => $visit['appointments'][0]['id'],
            'addon_id' => $addonId,
        ]);
    }

    public function testRescheduleKeepsAddonDuration(): void
    {
        $addonId = $this->insertAddon($this->serviceId, 60);
        $customerId = $this->insertCustomer();
        $visit = (new BookingService())->bookVisit($customerId, [
            ['service_id' => $this->serviceId, 'appointment_date' => $this->date, 'time' => '09:00', 'addon_ids' => [$addonId]],
        ]);

        $updated = (new BookingService())->reschedule($visit['appointments'][0]['id'], $customerId, $this->date, '10:00');

        $this->assertSame('10:00', $updated['start_time']);
        $this->assertSame('11:30', $updated['end_time']);
    }

    public function testReassignRejectsOverlapUsingAddonDuration(): void
    {
        $addonId = $this->insertAddon($this->serviceId, 60);
        $visit = (new BookingService())->bookVisit($this->insertCustomer(), [
            ['service_id' => $this->serviceId, 'appointment_date' => $this->date, 'time' => '09:00', 'addon_ids' => [$addonId]],
        ]);
        $other = $this->insertStylist('Zoe', 'Stylist', 'zoe@example.test');
        $this->insertAppointment('09:30:00', '10:00:00', 'confirmed', $other);

        $this->expectException(RuntimeException::class);
        (new BookingService())->reassign($visit['appointments'][0]['id'], $other);
    }

    public function testVisitRejectsAddonBelongingToAnotherService(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('services')->insert([
            'name' => 'Manicure',
            'slug' => 'manicure',
            'duration_minutes' => 45,
            'price' => 750.00,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $otherServiceId = (int) $this->db->insertID();
        $this->db->table('service_addons')->insert([
            'service_id' => $otherServiceId,
            'name' => 'Gel polish',
            'price' => 200.00,
            'duration_minutes' => 20,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $addonId = (int) $this->db->insertID();

        try {
            (new BookingService())->bookVisit($this->insertCustomer(), [
                ['service_id' => $this->serviceId, 'appointment_date' => $this->date, 'time' => '09:00', 'addon_ids' => [$addonId]],
            ]);
            $this->fail('An add-on from another service should be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('no longer available', $e->getMessage());
        }

        $this->assertSame(0, $this->db->table('visits')->countAllResults());
        $this->assertSame(0, $this->db->table('appointments')->countAllResults());
    }

    public function testVisitRejectsOverlappingSessionsAndRollsBack(): void
    {
        $now = date('Y-m-d H:i:s');
        $this->db->table('services')->insert([
            'name' => 'Manicure',
            'slug' => 'manicure',
            'duration_minutes' => 45,
            'price' => 750.00,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $secondServiceId = (int) $this->db->insertID();

        try {
            (new BookingService())->bookVisit($this->insertCustomer(), [
                ['service_id' => $this->serviceId, 'appointment_date' => $this->date, 'time' => '09:00'],
                ['service_id' => $secondServiceId, 'appointment_date' => $this->date, 'time' => '09:15'],
            ]);
            $this->fail('Overlapping service sessions should not be reserved.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sessions cannot overlap', $e->getMessage());
        }

        $this->assertSame(0, $this->db->table('visits')->countAllResults());
        $this->assertSame(0, $this->db->table('appointments')->countAllResults());
    }

    public function testBookingRejectedWhenNoStylistFree(): void
    {
        $this->insertAppointment('10:00:00', '11:00:00');

        $this->expectException(RuntimeException::class);
        (new BookingService())->bookAt($this->insertCustomer(), $this->serviceId, $this->date, '10:30');
    }

    public function testTimeOptionsUseFifteenMinuteStepsAndFlagBlockedSlots(): void
    {
        $this->insertAppointment('10:00:00', '11:00:00');

        $options = (new BookingService())->timeOptions($this->serviceId, $this->date);
        $times = array_column($options, 'time');
        $available = array_column($options, 'available', 'time');

        $this->assertSame('09:00', $times[0]);
        $this->assertSame('11:30', $times[count($times) - 1]);
        $this->assertSame(900, strtotime($times[1]) - strtotime($times[0]));
        $this->assertFalse($available['10:00']);
        $this->assertFalse($available['10:30']);
        $this->assertTrue($available['09:30']);
        $this->assertTrue($available['11:00']);
    }

    public function testTimeOptionsListFreeStylistsAndEmptyForBlockedSlots(): void
    {
        $this->insertAppointment('10:00:00', '11:00:00');

        $options = array_column((new BookingService())->timeOptions($this->serviceId, $this->date), null, 'time');

        $this->assertSame([
            ['stylist_id' => $this->stylistId, 'stylist_name' => 'Jane Stylist'],
        ], $options['09:30']['stylists']);
        $this->assertSame([], $options['10:30']['stylists']);
    }

    public function testBookingWithChosenStylistAssignsThatStylist(): void
    {
        $other = $this->insertStylist('Zoe', 'Stylist', 'zoe@example.test');

        $booking = (new BookingService())->book($this->insertCustomer(), $this->serviceId, $other, $this->date, '10:00');

        $this->assertSame($other, $booking['appointment']['stylist_id']);
    }

    public function testBookingWithBusyChosenStylistIsRejected(): void
    {
        $this->insertAppointment('10:00:00', '11:00:00');

        $this->expectException(RuntimeException::class);
        (new BookingService())->book($this->insertCustomer(), $this->serviceId, $this->stylistId, $this->date, '10:30');
    }

    public function testDateOptionsMarkFullyBlockedDateUnavailable(): void
    {
        $this->insertAppointment('09:00:00', '12:00:00');

        $dates = array_column((new BookingService())->dateOptions($this->serviceId), null, 'date');

        $this->assertArrayHasKey($this->date, $dates);
        $this->assertFalse($dates[$this->date]['available']);
        $this->assertCount(BookingService::DATE_WINDOW_DAYS, $dates);
    }

    public function testDateOptionsHonorLeaveNearWindowEnd(): void
    {
        $far = date('Y-m-d', strtotime($this->date . ' +140 days'));
        $now = date('Y-m-d H:i:s');

        $this->db->table('time_off_requests')->insert([
            'stylist_id' => $this->stylistId,
            'start_date' => $far,
            'end_date' => $far,
            'reason' => 'Leave',
            'status' => 'approved',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $dates = array_column((new BookingService())->dateOptions($this->serviceId), null, 'date');

        $this->assertArrayHasKey($far, $dates);
        $this->assertFalse($dates[$far]['available']);
    }

    public function testRescheduleCanSwitchToAnotherFreeStylist(): void
    {
        $appointmentId = $this->insertAppointment('10:00:00', '10:30:00');
        $other = $this->insertStylist('Zoe', 'Stylist', 'zoe@example.test');
        $customerId = (int) $this->db->table('appointments')->where('id', $appointmentId)->get()->getRowArray()['customer_id'];

        (new BookingService())->reschedule($appointmentId, $customerId, $this->date, '11:00', $other);

        $appointment = $this->db->table('appointments')->where('id', $appointmentId)->get()->getRowArray();

        $this->assertSame($other, (int) $appointment['stylist_id']);
        $this->assertSame('11:00:00', $appointment['start_time']);
    }

    public function testVisitAvailabilityListsStylistsAndOpenTimes(): void
    {
        $availability = (new BookingService())->visitAvailability($this->serviceId, $this->date, null, []);

        $this->assertSame([$this->stylistId], array_column($availability['stylists'], 'stylist_id'));
        $this->assertSame('Jane Stylist', $availability['stylists'][0]['stylist_name']);

        $times = array_column($availability['times'], 'time');
        $this->assertSame('09:00', $times[0]);
        $this->assertSame('11:30', end($times));
    }

    public function testVisitAvailabilityUsesAddonDuration(): void
    {
        $addonId = $this->insertAddon($this->serviceId, 60);

        $availability = (new BookingService())->visitAvailability($this->serviceId, $this->date, null, [$addonId]);
        $times = array_column($availability['times'], 'time');

        $this->assertSame('10:30', end($times));
        $this->assertNotContains('11:00', $times);
    }

    public function testVisitAvailabilityExcludesConflictingTimes(): void
    {
        $this->insertAppointment('10:00:00', '11:00:00');

        $times = array_column(
            (new BookingService())->visitAvailability($this->serviceId, $this->date, null, [])['times'],
            'time'
        );

        $this->assertContains('09:30', $times);
        $this->assertNotContains('10:00', $times);
        $this->assertNotContains('10:30', $times);
    }

    public function testVisitAvailabilityFiltersByChosenStylist(): void
    {
        $other = $this->insertStylist('Zoe', 'Stylist', 'zoe@example.test');
        $this->insertAppointment('09:00:00', '10:00:00');

        $janeTimes = array_column(
            (new BookingService())->visitAvailability($this->serviceId, $this->date, $this->stylistId, [])['times'],
            'time'
        );
        $zoeTimes = array_column(
            (new BookingService())->visitAvailability($this->serviceId, $this->date, $other, [])['times'],
            'time'
        );

        $this->assertNotContains('09:00', $janeTimes);
        $this->assertContains('09:00', $zoeTimes);
    }

    public function testVisitUsesChosenStylistForSession(): void
    {
        $other = $this->insertStylist('Zoe', 'Stylist', 'zoe@example.test');

        $visit = (new BookingService())->bookVisit($this->insertCustomer(), [
            [
                'service_id' => $this->serviceId,
                'appointment_date' => $this->date,
                'time' => '09:00',
                'stylist_id' => $other,
            ],
        ]);

        $this->assertSame($other, (int) $visit['appointments'][0]['stylist_id']);
    }

    public function testVisitRejectsUnavailableChosenStylist(): void
    {
        $customerId = $this->insertCustomer();

        try {
            (new BookingService())->bookVisit($customerId, [
                [
                    'service_id' => $this->serviceId,
                    'appointment_date' => $this->date,
                    'time' => '09:00',
                    'stylist_id' => $customerId,
                ],
            ]);
            $this->fail('A stylist who does not offer the service should be rejected.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('selected stylist', $e->getMessage());
        }

        $this->assertSame(0, $this->db->table('visits')->countAllResults());
        $this->assertSame(0, $this->db->table('appointments')->countAllResults());
    }

    private function insertAddon(int $serviceId, int $minutes, float $price = 300.00): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('service_addons')->insert([
            'service_id' => $serviceId,
            'name' => 'Hair gloss',
            'price' => $price,
            'duration_minutes' => $minutes,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    private function insertStylist(string $first, string $last, string $email): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('users')->insert([
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email,
            'phone' => '09170000002',
            'password_hash' => password_hash('secret', PASSWORD_DEFAULT),
            'role' => 'stylist',
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $id = (int) $this->db->insertID();

        $this->db->table('stylist_skills')->insert([
            'stylist_id' => $id,
            'service_id' => $this->serviceId,
        ]);

        $this->db->table('stylist_schedules')->insert([
            'stylist_id' => $id,
            'day_of_week' => (int) date('w', strtotime($this->date)),
            'start_time' => '09:00:00',
            'end_time' => '12:00:00',
            'is_working_day' => 1,
        ]);

        return $id;
    }

    private function insertCustomer(): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('users')->insert([
            'first_name' => 'Customer',
            'last_name' => 'Tester',
            'email' => 'customer' . random_int(1000, 9999) . '@example.test',
            'phone' => '09170000001',
            'password_hash' => password_hash('secret', PASSWORD_DEFAULT),
            'role' => 'customer',
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    private function insertAppointment(string $start, string $end, string $status = 'confirmed', ?int $stylistId = null): int
    {
        $now = date('Y-m-d H:i:s');
        $customerId = $this->insertCustomer();

        $this->db->table('appointments')->insert([
            'reference_number' => 'BK' . strtoupper(bin2hex(random_bytes(4))),
            'customer_id' => $customerId,
            'stylist_id' => $stylistId ?? $this->stylistId,
            'service_id' => $this->serviceId,
            'appointment_date' => $this->date,
            'start_time' => $start,
            'end_time' => $end,
            'status' => $status,
            'is_overtime' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }
}

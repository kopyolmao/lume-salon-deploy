<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * @internal
 */
final class CustomerPortalTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh = true;
    protected $namespace = 'App';

    private const CSRF = 'bbbbbbbbbbbbbbbbbbbbbbbbbbbbbbbb';

    protected function tearDown(): void
    {
        service('superglobals')->unsetCookie('csrf_cookie_name');
        Services::resetSingle('security');

        parent::tearDown();
    }

    /**
     * @param array<string, mixed> $session
     * @param array<string, mixed> $params
     */
    private function postAs(array $session, string $path, array $params = [])
    {
        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        return $this->withSession($session)->post(
            $path,
            ['csrf_test_name' => self::CSRF] + $params
        );
    }

    public function testCustomerCanOpenOwnAppointmentAndNotAnotherCustomers(): void
    {
        [$customer, $stylist, $serviceId] = $this->bookingParties();
        $appointmentId = $this->insertAppointment($customer, $stylist, $serviceId);

        $this->withSession($this->sessionFor($customer))->get('appointments/' . $appointmentId)->assertOK();
        $this->withSession($this->sessionFor($customer))->get('appointments/' . $appointmentId . '/receipt')->assertOK();

        $other = $this->insertUser('customer', 'Other Client');
        $this->expectException(\CodeIgniter\Exceptions\PageNotFoundException::class);
        $this->withSession($this->sessionFor($other))->get('appointments/' . $appointmentId);
    }

    public function testCustomerCanOpenPaginatedAppointmentsList(): void
    {
        [$customer, $stylist, $serviceId] = $this->bookingParties();
        $this->insertAppointment($customer, $stylist, $serviceId);

        $result = $this->withSession($this->sessionFor($customer))->get('appointments?page=1');

        $result->assertOK();
        $result->assertSee('My bookings');
        $result->assertSee('Portal Service');
    }

    public function testCustomerCanRescheduleToAFreeTime(): void
    {
        [$customer, $stylist, $serviceId] = $this->bookingParties();
        $appointmentId = $this->insertAppointment($customer, $stylist, $serviceId);
        $date = $this->futureDate();

        $this->withSession($this->sessionFor($customer))
            ->get('appointments/' . $appointmentId . '/reschedule')
            ->assertOK();

        $this->postAs($this->sessionFor($customer), 'appointments/' . $appointmentId . '/reschedule', [
            'appointment_date' => $date,
            'time' => '11:00',
        ])->assertRedirectTo('/appointments/' . $appointmentId);

        $this->seeInDatabase('appointments', [
            'id' => $appointmentId,
            'appointment_date' => $date,
            'start_time' => '11:00:00',
            'end_time' => '11:30:00',
            'status' => 'confirmed',
        ]);
        $this->seeInDatabase('audit_logs', [
            'action' => 'appointment.rescheduled',
            'entity_id' => $appointmentId,
        ]);
    }

    public function testRescheduleRejectsAnOverlappingTime(): void
    {
        [$customer, $stylist, $serviceId] = $this->bookingParties();
        $appointmentId = $this->insertAppointment($customer, $stylist, $serviceId, '10:00:00', '10:30:00');
        $other = $this->insertAppointment($customer, $stylist, $serviceId, '11:00:00', '11:30:00');
        $date = $this->futureDate();

        $this->postAs($this->sessionFor($customer), 'appointments/' . $appointmentId . '/reschedule', [
            'appointment_date' => $date,
            'time' => '11:00',
        ])->assertRedirect();

        $this->dontSeeInDatabase('appointments', [
            'id' => $appointmentId,
            'start_time' => '11:00:00',
        ]);
        $this->seeInDatabase('appointments', [
            'id' => $other,
            'start_time' => '11:00:00',
        ]);
    }

    public function testCalendarExportReturnsAnIcsFile(): void
    {
        [$customer, $stylist, $serviceId] = $this->bookingParties();
        $appointmentId = $this->insertAppointment($customer, $stylist, $serviceId);

        $result = $this->withSession($this->sessionFor($customer))
            ->get('appointments/' . $appointmentId . '/calendar');

        $result->assertOK();
        $result->assertHeader('Content-Type', 'text/calendar; charset=utf-8');
        $this->assertStringContainsString('BEGIN:VCALENDAR', $result->getBody());
        $this->assertStringContainsString('SUMMARY:', $result->getBody());
    }

    public function testNoShowAppointmentHasNoCalendarAction(): void
    {
        [$customer, $stylist, $serviceId] = $this->bookingParties();
        $appointmentId = $this->insertAppointment($customer, $stylist, $serviceId);

        $this->db->table('appointments')->where('id', $appointmentId)->update(['status' => 'no_show']);

        $show = $this->withSession($this->sessionFor($customer))
            ->get('appointments/' . $appointmentId);

        $show->assertOK();
        $show->assertDontSee('Add to calendar');

        $calendar = $this->withSession($this->sessionFor($customer))
            ->get('appointments/' . $appointmentId . '/calendar');

        $calendar->assertRedirectTo('/appointments/' . $appointmentId);
    }

    public function testCustomerCanUpdateContactDetails(): void
    {
        $customer = $this->insertUser('customer', 'Profile Client');

        $this->withSession($this->sessionFor($customer))->get('profile')->assertOK();

        $this->postAs($this->sessionFor($customer), 'profile', [
            'section' => 'details',
            'first_name' => 'Updated',
            'last_name' => 'Client',
            'phone' => '09171234567',
            'email' => $this->db->table('users')->where('id', $customer)->get()->getRowArray()['email'],
        ])->assertRedirectTo('/profile');

        $this->seeInDatabase('users', [
            'id' => $customer,
            'first_name' => 'Updated',
            'last_name' => 'Client',
            'phone' => '09171234567',
        ]);
    }

    public function testCustomerCanChangePasswordOnlyWithTheCurrentOne(): void
    {
        $customer = $this->insertUser('customer', 'Password Client');

        $this->postAs($this->sessionFor($customer), 'profile', [
            'section' => 'password',
            'current_password' => 'wrong-password',
            'new_password' => 'new-secret-123',
            'password_confirm' => 'new-secret-123',
        ])->assertRedirect();

        $hash = $this->db->table('users')->where('id', $customer)->get()->getRowArray()['password_hash'];
        $this->assertTrue(password_verify('secret', $hash));

        $this->postAs($this->sessionFor($customer), 'profile', [
            'section' => 'password',
            'current_password' => 'secret',
            'new_password' => 'new-secret-123',
            'password_confirm' => 'new-secret-123',
        ])->assertRedirectTo('/profile');

        $hash = $this->db->table('users')->where('id', $customer)->get()->getRowArray()['password_hash'];
        $this->assertTrue(password_verify('new-secret-123', $hash));
        $this->assertFalse(password_verify('secret', $hash));
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function bookingParties(): array
    {
        $customer = $this->insertUser('customer', 'Portal Client');
        $stylist = $this->insertUser('stylist', 'Portal Stylist');
        $serviceId = $this->insertService();

        $this->db->table('stylist_skills')->insert([
            'stylist_id' => $stylist,
            'service_id' => $serviceId,
        ]);

        $this->db->table('stylist_schedules')->insert([
            'stylist_id' => $stylist,
            'day_of_week' => (int) date('w', strtotime($this->futureDate())),
            'start_time' => '09:00:00',
            'end_time' => '19:00:00',
            'is_working_day' => 1,
        ]);

        return [$customer, $stylist, $serviceId];
    }

    private function futureDate(): string
    {
        return date('Y-m-d', strtotime('+7 days'));
    }

    private function insertAppointment(
        int $customer,
        int $stylist,
        int $serviceId,
        string $start = '10:00:00',
        string $end = '10:30:00'
    ): int {
        $date = $this->futureDate();
        $now = date('Y-m-d H:i:s');

        $this->db->table('appointments')->insert([
            'reference_number' => 'BK' . strtoupper(bin2hex(random_bytes(4))),
            'customer_id' => $customer,
            'stylist_id' => $stylist,
            'service_id' => $serviceId,
            'appointment_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'status' => 'confirmed',
            'payment_expires_at' => null,
            'confirmed_at' => $now,
            'is_overtime' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $appointmentId = (int) $this->db->insertID();

        $this->db->table('transactions')->insert([
            'appointment_id' => $appointmentId,
            'total_amount' => 500.00,
            'deposit_percentage' => 20.00,
            'deposit_amount' => 100.00,
            'remaining_balance' => 400.00,
            'payment_status' => 'deposit_paid',
            'paid_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return $appointmentId;
    }

    private function insertService(): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('services')->insert([
            'name' => 'Portal Service',
            'slug' => 'portal-service-' . uniqid(),
            'description' => 'Test service',
            'duration_minutes' => 30,
            'price' => 500.00,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    private function insertUser(string $role, string $name): int
    {
        $now = date('Y-m-d H:i:s');
        [$first, $last] = array_pad(explode(' ', $name, 2), 2, 'User');

        $this->db->table('users')->insert([
            'first_name' => $first,
            'last_name' => $last,
            'email' => $role . '-' . uniqid() . '@example.test',
            'phone' => '09170000000',
            'password_hash' => password_hash('secret', PASSWORD_DEFAULT),
            'role' => $role,
            'is_active' => 1,
            'email_verified_at' => $now,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    /**
     * @return array<string, mixed>
     */
    private function sessionFor(int $userId): array
    {
        return [
            'user_id' => $userId,
            'user_name' => 'Portal Client',
            'role' => 'customer',
            'email_verified' => true,
        ];
    }
}

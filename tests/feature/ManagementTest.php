<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Services;

/**
 * @internal
 */
final class ManagementTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh = true;
    protected $namespace = 'App';

    private const CSRF = 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa';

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

    public function testManagerCanAddEditAndDeactivateService(): void
    {
        $manager = $this->insertUser('manager');

        $this->postAs($this->sessionFor($manager, 'manager'), 'services', [
            'name' => 'Test Facial',
            'description' => 'A test treatment.',
            'duration_minutes' => '45',
            'price' => '750.00',
        ])->assertRedirectTo('/services');

        $service = $this->db->table('services')->where('name', 'Test Facial')->get()->getRowArray();

        $this->assertNotNull($service);
        $this->assertSame('45', (string) $service['duration_minutes']);
        $this->assertSame(1, (int) $service['is_active']);

        $this->postAs($this->sessionFor($manager, 'manager'), 'services/' . $service['id'], [
            'name' => 'Test Facial Deluxe',
            'description' => 'Updated.',
            'duration_minutes' => '60',
            'price' => '900.00',
        ])->assertRedirectTo('/services');

        $this->seeInDatabase('services', [
            'id' => $service['id'],
            'name' => 'Test Facial Deluxe',
            'duration_minutes' => 60,
        ]);

        $this->postAs(
            $this->sessionFor($manager, 'manager'),
            'services/' . $service['id'] . '/toggle'
        )->assertRedirectTo('/services');

        $this->seeInDatabase('services', ['id' => $service['id'], 'is_active' => 0]);
    }

    public function testReceptionistCannotManageServices(): void
    {
        $receptionist = $this->insertUser('receptionist');

        $this->withSession($this->sessionFor($receptionist, 'receptionist'))
            ->get('services/new')
            ->assertRedirectTo('/dashboard');

        $this->postAs($this->sessionFor($receptionist, 'receptionist'), 'services', [
            'name' => 'Blocked Service',
            'duration_minutes' => '30',
            'price' => '500.00',
        ])->assertRedirectTo('/dashboard');

        $this->dontSeeInDatabase('services', ['name' => 'Blocked Service']);
    }

    public function testManagerCanAddStaffWithServicesAndSchedule(): void
    {
        $manager = $this->insertUser('manager');
        $serviceId = $this->insertService();

        $this->postAs($this->sessionFor($manager, 'manager'), 'staff', [
            'first_name' => 'New',
            'last_name' => 'Stylist',
            'email' => 'new.stylist@example.test',
            'phone' => '09170000002',
            'password' => 'secret123',
            'password_confirm' => 'secret123',
            'services' => [(string) $serviceId],
            'days' => ['1', '3', '5'],
            'shift_start' => '10:00',
            'shift_end' => '18:00',
        ])->assertRedirectTo('/staff');

        $user = $this->db->table('users')->where('email', 'new.stylist@example.test')->get()->getRowArray();

        $this->assertNotNull($user);
        $this->assertSame('stylist', $user['role']);
        $this->assertNotNull($user['email_verified_at']);
        $this->seeNumRecords(1, 'stylist_skills', ['stylist_id' => $user['id'], 'service_id' => $serviceId]);
        $this->seeNumRecords(3, 'stylist_schedules', ['stylist_id' => $user['id'], 'start_time' => '10:00:00', 'end_time' => '18:00:00']);
    }

    public function testManagerCanDeactivateAndReactivateStaff(): void
    {
        $manager = $this->insertUser('manager');
        $receptionist = $this->insertUser('receptionist');
        $stylist = $this->insertUser('stylist', 'Toggle Stylist');

        $this->postAs($this->sessionFor($receptionist, 'receptionist'), 'staff/' . $stylist . '/toggle')
            ->assertRedirectTo('/dashboard');

        $this->seeInDatabase('users', ['id' => $stylist, 'is_active' => 1]);

        $this->postAs($this->sessionFor($manager, 'manager'), 'staff/' . $stylist . '/toggle')
            ->assertRedirectTo('/staff');

        $this->seeInDatabase('users', ['id' => $stylist, 'is_active' => 0]);
        $this->seeInDatabase('audit_logs', [
            'action' => 'staff.deactivated',
            'entity_type' => 'user',
            'entity_id' => $stylist,
        ]);

        $this->postAs($this->sessionFor($manager, 'manager'), 'staff/' . $stylist . '/toggle')
            ->assertRedirectTo('/staff');

        $this->seeInDatabase('users', ['id' => $stylist, 'is_active' => 1]);
        $this->seeInDatabase('audit_logs', [
            'action' => 'staff.reactivated',
            'entity_type' => 'user',
            'entity_id' => $stylist,
        ]);
    }

    public function testStaffRosterAndAvailabilityPagesRender(): void
    {
        $manager = $this->insertUser('manager');
        $stylist = $this->insertUser('stylist', 'Calendar Stylist');
        $serviceId = $this->insertService();

        $this->db->table('stylist_skills')->insert(['stylist_id' => $stylist, 'service_id' => $serviceId]);
        $this->db->table('stylist_schedules')->insert([
            'stylist_id' => $stylist,
            'day_of_week' => 4,
            'start_time' => '10:00:00',
            'end_time' => '19:00:00',
            'is_working_day' => 1,
        ]);

        $session = $this->sessionFor($manager, 'manager');

        $this->withSession($session)->get('staff')->assertOK();
        $this->withSession($session)->get('staff/availability?date=2026-11-19')->assertOK();
    }

    public function testManagerCanEditStaffAssignmentsAndSchedule(): void
    {
        $manager = $this->insertUser('manager');
        $stylist = $this->insertUser('stylist', 'Edited Stylist');
        $serviceId = $this->insertService();

        $this->db->table('stylist_skills')->insert(['stylist_id' => $stylist, 'service_id' => $serviceId]);
        $this->db->table('stylist_schedules')->insert([
            'stylist_id' => $stylist,
            'day_of_week' => 1,
            'start_time' => '09:00:00',
            'end_time' => '17:00:00',
            'is_working_day' => 1,
        ]);

        $this->withSession($this->sessionFor($manager, 'manager'))
            ->get('staff/' . $stylist . '/edit')
            ->assertOK();

        $this->postAs($this->sessionFor($manager, 'manager'), 'staff/' . $stylist, [
            'first_name' => 'Edited',
            'last_name' => 'Stylist',
            'email' => 'edited.stylist@example.test',
            'phone' => '09170000009',
            'is_active' => '1',
            'services' => [(string) $serviceId],
            'days' => ['2', '4'],
            'shift_start' => '11:00',
            'shift_end' => '20:00',
            'password' => '',
            'password_confirm' => '',
        ])->assertRedirectTo('/staff');

        $this->seeInDatabase('users', [
            'id' => $stylist,
            'email' => 'edited.stylist@example.test',
            'phone' => '09170000009',
            'is_active' => 1,
        ]);
        $this->dontSeeInDatabase('stylist_schedules', ['stylist_id' => $stylist, 'day_of_week' => 1]);
        $this->seeNumRecords(2, 'stylist_schedules', [
            'stylist_id' => $stylist,
            'start_time' => '11:00:00',
            'end_time' => '20:00:00',
        ]);
        $this->seeInDatabase('audit_logs', [
            'action' => 'staff.updated',
            'entity_type' => 'user',
            'entity_id' => $stylist,
        ]);
    }

    public function testStaffWithAppointmentHistoryCannotBeDeleted(): void
    {
        $manager = $this->insertUser('manager');
        $stylist = $this->insertUser('stylist', 'Booked Stylist');
        $customer = $this->insertUser('customer', 'History Client');
        $serviceId = $this->insertService();
        $this->insertAppointment($customer, $stylist, $serviceId);

        $this->postAs($this->sessionFor($manager, 'manager'), 'staff/' . $stylist . '/delete')
            ->assertRedirectTo('/staff');

        $this->seeInDatabase('users', ['id' => $stylist]);
        $this->dontSeeInDatabase('audit_logs', ['action' => 'staff.deleted', 'entity_id' => $stylist]);
    }

    public function testManagerCanDeleteStaffWithoutHistory(): void
    {
        $manager = $this->insertUser('manager');
        $stylist = $this->insertUser('stylist', 'Temporary Stylist');

        $this->postAs($this->sessionFor($manager, 'manager'), 'staff/' . $stylist . '/delete')
            ->assertRedirectTo('/staff');

        $this->dontSeeInDatabase('users', ['id' => $stylist]);
        $this->seeInDatabase('audit_logs', [
            'action' => 'staff.deleted',
            'entity_type' => 'user',
            'entity_id' => $stylist,
        ]);
    }

    public function testManagerCanCheckInAndCompleteForStylist(): void
    {
        $manager = $this->insertUser('manager');
        $stylist = $this->insertUser('stylist', 'Busy Stylist');
        $customer = $this->insertUser('customer', 'Booked Client');
        $serviceId = $this->insertService();
        $appointmentId = $this->insertAppointment($customer, $stylist, $serviceId);

        $this->postAs($this->sessionFor($manager, 'manager'), 'appointments/' . $appointmentId . '/status', [
            'status' => 'in_progress',
        ])->assertRedirectTo('/appointments');

        $row = $this->db->table('appointments')->where('id', $appointmentId)->get()->getRowArray();

        $this->assertSame('in_progress', $row['status']);
        $this->assertNotNull($row['started_at']);

        $this->db->table('appointments')->where('id', $appointmentId)->update([
            'end_time' => date('H:i:s', time() - 60),
        ]);

        $this->postAs($this->sessionFor($manager, 'manager'), 'appointments/' . $appointmentId . '/status', [
            'status' => 'completed',
        ])->assertRedirectTo('/appointments');

        $row = $this->db->table('appointments')->where('id', $appointmentId)->get()->getRowArray();

        $this->assertSame('completed', $row['status']);
        $this->assertNotNull($row['completed_at']);
    }

    public function testClientsPageShowsBookingHistoryInCompactRows(): void
    {
        $manager = $this->insertUser('manager');
        $stylist = $this->insertUser('stylist', 'Client Stylist');
        $customer = $this->insertUser('customer', 'History Client');
        $serviceId = $this->insertService();
        $appointmentId = $this->insertAppointment($customer, $stylist, $serviceId);

        $this->db->table('appointments')->where('id', $appointmentId)->update([
            'appointment_date' => date('Y-m-d', strtotime('-2 days')),
            'status' => 'completed',
        ]);

        $result = $this->withSession($this->sessionFor($manager, 'manager'))->get('clients');

        $result->assertOK();
        $result->assertSee('History Client');
        $result->assertSee('Recent bookings');
        $result->assertSee('Staff Test Service');
        $result->assertSee('Completed');
    }

    public function testTwoClientsMayShareNameWithDifferentEmails(): void
    {
        $this->insertUser('customer', 'Same Name', 'first@example.test');
        $this->insertUser('customer', 'Same Name', 'second@example.test');

        $this->seeNumRecords(2, 'users', ['first_name' => 'Same', 'last_name' => 'Name']);
    }

    private function insertAppointment(int $customerId, int $stylistId, int $serviceId): int
    {
        $now = date('Y-m-d H:i:s');
        $start = time();
        $end = time() + 1800;

        if (date('Y-m-d', $end) !== date('Y-m-d', $start)) {
            $end = strtotime(date('Y-m-d', $start) . ' 23:59:59');
        }

        $this->db->table('appointments')->insert([
            'reference_number' => 'BKTEST' . uniqid(),
            'customer_id' => $customerId,
            'stylist_id' => $stylistId,
            'service_id' => $serviceId,
            'appointment_date' => date('Y-m-d', $start),
            'start_time' => date('H:i:s', $start),
            'end_time' => date('H:i:s', $end),
            'status' => 'confirmed',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    public function testUnavailabilityFlagsAffectedBookingsForReassignment(): void
    {
        $manager = $this->insertUser('manager', 'Block Manager');
        $customer = $this->insertUser('customer', 'Block Client');
        $stylist = $this->insertUser('stylist', 'Block Stylist');
        $serviceId = $this->insertService();
        $date = date('Y-m-d', strtotime('+7 days'));
        $now = date('Y-m-d H:i:s');

        $this->db->table('appointments')->insert([
            'reference_number' => 'BKBLOCK' . strtoupper(bin2hex(random_bytes(3))),
            'customer_id' => $customer,
            'stylist_id' => $stylist,
            'service_id' => $serviceId,
            'appointment_date' => $date,
            'start_time' => '10:00:00',
            'end_time' => '10:30:00',
            'status' => 'confirmed',
            'is_overtime' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $appointmentId = (int) $this->db->insertID();

        $this->postAs($this->sessionFor($manager, 'manager'), 'staff/unavailability', [
            'stylist_id' => $stylist,
            'block_date' => $date,
            'start_time' => '09:30',
            'end_time' => '11:00',
            'reason' => 'Training',
        ])->assertRedirectTo('/staff/unavailability');

        $page = $this->withSession($this->sessionFor($manager, 'manager'))
            ->get('staff/unavailability');

        $page->assertStatus(200);
        $page->assertSee('Affected bookings');
        $page->assertSee('Find replacement');
        $page->assertSee('appointments/' . $appointmentId . '/reassign');
    }

    public function testManagerCanOpenReassignPage(): void
    {
        $manager = $this->insertUser('manager', 'Reassign Manager');
        $customer = $this->insertUser('customer', 'Reassign Client');
        $stylist = $this->insertUser('stylist', 'Reassign Stylist');
        $serviceId = $this->insertService();
        $now = date('Y-m-d H:i:s');

        $this->db->table('appointments')->insert([
            'reference_number' => 'BKTEST' . strtoupper(bin2hex(random_bytes(3))),
            'customer_id' => $customer,
            'stylist_id' => $stylist,
            'service_id' => $serviceId,
            'appointment_date' => date('Y-m-d', strtotime('+7 days')),
            'start_time' => '10:00:00',
            'end_time' => '10:30:00',
            'status' => 'confirmed',
            'is_overtime' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $appointmentId = (int) $this->db->insertID();

        $result = $this->withSession($this->sessionFor($manager, 'manager'))
            ->get('appointments/' . $appointmentId . '/reassign');

        $result->assertStatus(200);
        $result->assertSee('Change stylist');
    }

    private function insertService(): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('services')->insert([
            'name' => 'Staff Test Service',
            'slug' => 'staff-test-' . uniqid(),
            'description' => 'Test service',
            'duration_minutes' => 30,
            'price' => 500.00,
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    private function insertUser(string $role, string $name = 'Test Manager', string $email = ''): int
    {
        $now = date('Y-m-d H:i:s');
        [$first, $last] = array_pad(explode(' ', $name, 2), 2, 'User');

        $this->db->table('users')->insert([
            'first_name' => $first,
            'last_name' => $last,
            'email' => $email !== '' ? $email : $role . '-' . uniqid() . '@example.test',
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
    private function sessionFor(int $userId, string $role): array
    {
        return [
            'user_id' => $userId,
            'user_name' => 'Test ' . ucfirst($role),
            'role' => $role,
            'email_verified' => true,
        ];
    }
}

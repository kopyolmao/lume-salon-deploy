<?php

use CodeIgniter\Events\Events;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Services;
use Config\StaffInvite;

/**
 * @internal
 */
final class StaffJoinTest extends CIUnitTestCase
{
    use DatabaseTestTrait;
    use FeatureTestTrait;

    protected $refresh = true;
    protected $namespace = 'App';

    private const TOKEN = 'test-staff-invite-token-123456';
    private const CSRF = 'dddddddddddddddddddddddddddddddd';

    /** @var list<array<string, mixed>> */
    private array $sent = [];

    /** @var callable */
    private $emailListener;

    protected function setUp(): void
    {
        parent::setUp();

        config(StaffInvite::class)->token = self::TOKEN;
        Services::injectMock('email', new MockEmail());
        service('throttler')->remove('staff-join-' . hash('sha256', '127.0.0.1'));
        service('throttler')->remove('staff-join-' . hash('sha256', '::1'));

        $this->sent = [];
        $this->emailListener = function (array $archive): void {
            $this->sent[] = $archive;
        };
        Events::on('email', $this->emailListener);
    }

    protected function tearDown(): void
    {
        Events::removeListener('email', $this->emailListener);
        service('superglobals')->unsetCookie('csrf_cookie_name');
        Services::resetSingle('security');

        parent::tearDown();
    }

    public function testWrongInviteTokenIsNotFound(): void
    {
        $this->expectException(CodeIgniter\Exceptions\PageNotFoundException::class);

        $this->get('staff/join/wrong-token');
    }

    public function testStaffApplicationVerifiesEmailThenWaitsForOwnerApproval(): void
    {
        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $register = $this->post('staff/join/' . self::TOKEN, [
            'csrf_test_name' => self::CSRF,
            'first_name' => 'Rita',
            'last_name' => 'Reception',
            'email' => 'rita.staff@example.test',
            'phone' => '09171234567',
            'role' => 'receptionist',
            'password' => 'staff-secret',
            'password_confirm' => 'staff-secret',
        ]);

        $register->assertRedirectTo('/staff/join/' . self::TOKEN . '/verify');

        $user = $this->db->table('users')->where('email', 'rita.staff@example.test')->get()->getRowArray();
        $application = $this->db->table('staff_applications')->where('user_id', (int) $user['id'])->get()->getRowArray();

        $this->assertSame('receptionist', $user['role']);
        $this->assertSame(0, (int) $user['is_active']);
        $this->assertNull($user['email_verified_at']);
        $this->assertSame('pending_email', $application['status']);

        $code = $this->lastCode();
        $session = [
            'staff_join_user_id' => (int) $user['id'],
            'staff_join_application_id' => (int) $application['id'],
            'staff_join_email' => 'rita.staff@example.test',
        ];

        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $verify = $this->withSession($session)->post('staff/join/' . self::TOKEN . '/verify', [
            'csrf_test_name' => self::CSRF,
            'code' => $code,
        ]);

        $verify->assertRedirectTo('/staff/join/' . self::TOKEN . '/pending');
        $this->assertSame('pending_approval', $this->applicationStatus((int) $application['id']));
        $this->assertNotNull($this->db->table('users')->where('id', (int) $user['id'])->get()->getRowArray()['email_verified_at']);

        $ownerId = $this->insertUser('owner@example.test', 'superadmin');
        service('superglobals')->setCookie('csrf_cookie_name', self::CSRF);
        Services::resetSingle('security');

        $approve = $this->withSession($this->sessionFor($ownerId, 'superadmin'))
            ->post('staff/applications/' . $application['id'] . '/approve', [
                'csrf_test_name' => self::CSRF,
            ]);

        $approve->assertRedirectTo('/dashboard');
        $approvedUser = $this->db->table('users')->where('id', (int) $user['id'])->get()->getRowArray();
        $this->assertSame(1, (int) $approvedUser['is_active']);
        $this->assertSame('receptionist', $approvedUser['role']);
        $this->assertSame('approved', $this->applicationStatus((int) $application['id']));
    }

    private function applicationStatus(int $id): string
    {
        return (string) $this->db->table('staff_applications')->where('id', $id)->get()->getRowArray()['status'];
    }

    private function lastCode(): string
    {
        $body = (string) end($this->sent)['body'];

        if (preg_match('/\b(\d{6})\b/', $body, $matches) !== 1) {
            $this->fail('No verification code found in the sent email.');
        }

        return $matches[1];
    }

    private function insertUser(string $email, string $role): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('users')->insert([
            'first_name' => 'Owner',
            'last_name' => 'Test',
            'email' => $email,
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

<?php

use App\Services\PasswordResetService;
use CodeIgniter\Events\Events;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Services;

/**
 * @internal
 */
final class PasswordResetTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh = true;
    protected $namespace = 'App';

    private int $userId;

    /** @var list<array<string, mixed>> */
    private array $sent = [];

    /** @var callable */
    private $emailListener;

    protected function setUp(): void
    {
        parent::setUp();

        $now = date('Y-m-d H:i:s');

        $this->db->table('users')->insert([
            'first_name' => 'Test',
            'last_name' => 'Customer',
            'email' => 'reset@example.test',
            'phone' => '09170000000',
            'password_hash' => password_hash('old-password', PASSWORD_DEFAULT),
            'role' => 'customer',
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->userId = (int) $this->db->insertID();

        Services::injectMock('email', new MockEmail());

        $this->sent = [];
        $this->emailListener = function (array $archive): void {
            $this->sent[] = $archive;
        };
        Events::on('email', $this->emailListener);
    }

    protected function tearDown(): void
    {
        Events::removeListener('email', $this->emailListener);

        parent::tearDown();
    }

    public function testTokenIsHashedAndResetsPasswordOnce(): void
    {
        $service = new PasswordResetService();

        $this->assertTrue($service->request('reset@example.test', '127.0.0.1'));

        $token = $this->lastToken();
        $row = $this->db->table('password_resets')->where('user_id', $this->userId)->get()->getRowArray();

        $this->assertNotSame($token, $row['token_hash']);
        $this->assertSame(hash('sha256', $token), $row['token_hash']);
        $this->assertNull($row['used_at']);

        $service->reset($token, 'new-password');

        $this->assertTrue(password_verify('new-password', $this->db->table('users')->where('id', $this->userId)->get()->getRowArray()['password_hash']));
        $this->assertNotNull($this->db->table('password_resets')->where('id', $row['id'])->get()->getRowArray()['used_at']);

        $this->expectException(RuntimeException::class);
        $service->reset($token, 'another-password');
    }

    public function testExpiredTokenIsRejected(): void
    {
        $token = str_repeat('a', 64);

        $this->db->table('password_resets')->insert([
            'user_id' => $this->userId,
            'email' => 'reset@example.test',
            'token_hash' => hash('sha256', $token),
            'expires_at' => date('Y-m-d H:i:s', time() - 60),
            'ip_address' => '127.0.0.1',
            'created_at' => date('Y-m-d H:i:s', time() - 120),
            'updated_at' => date('Y-m-d H:i:s', time() - 120),
        ]);

        $this->expectException(RuntimeException::class);
        (new PasswordResetService())->reset($token, 'new-password');
    }

    public function testUnknownAddressDoesNotStoreToken(): void
    {
        $this->assertFalse((new PasswordResetService())->request('nobody@example.test', '127.0.0.1'));
        $this->assertSame(0, $this->db->table('password_resets')->countAllResults());
    }

    public function testImmediateSecondRequestIsThrottled(): void
    {
        $service = new PasswordResetService();
        $service->request('reset@example.test', '127.0.0.1');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/wait a minute/i');
        $service->request('reset@example.test', '127.0.0.1');
    }

    private function lastToken(): string
    {
        $body = (string) end($this->sent)['body'];

        if (preg_match('#reset-password/([a-f0-9]{64})#', $body, $matches) !== 1) {
            $this->fail('No reset token found in the sent email.');
        }

        return $matches[1];
    }
}

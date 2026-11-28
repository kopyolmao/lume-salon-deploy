<?php

use App\Services\AuditService;
use App\Services\VerificationService;
use CodeIgniter\Events\Events;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\Mock\MockEmail;
use Config\Services;

/**
 * @internal
 */
final class EmailVerificationTest extends CIUnitTestCase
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

        $this->userId = $this->insertUser('verify@example.test');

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

    public function testIssuedCodeIsHashedAndVerifiesAccount(): void
    {
        $service = new VerificationService();
        $service->sendCode($this->userId, 'verify@example.test', '127.0.0.1');

        $row = $this->db->table('email_verifications')->where('user_id', $this->userId)->get()->getRowArray();
        $code = $this->lastCode();

        $this->assertNotSame($code, $row['code_hash']);
        $this->assertTrue(password_verify($code, $row['code_hash']));
        $this->assertNull($row['consumed_at']);

        $service->verify($this->userId, $code);

        $this->assertNotNull($this->db->table('users')->where('id', $this->userId)->get()->getRowArray()['email_verified_at']);
        $this->assertNotNull($this->db->table('email_verifications')->where('id', $row['id'])->get()->getRowArray()['consumed_at']);
    }

    public function testExpiredCodeIsRejectedAndConsumed(): void
    {
        $rowId = $this->insertCode('123456', date('Y-m-d H:i:s', time() - 600), date('Y-m-d H:i:s', time() - 60));

        try {
            (new VerificationService())->verify($this->userId, '123456');
            $this->fail('Expired code was accepted.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('expired', strtolower($e->getMessage()));
        }

        $this->assertNotNull($this->db->table('email_verifications')->where('id', $rowId)->get()->getRowArray()['consumed_at']);
        $this->assertNull($this->db->table('users')->where('id', $this->userId)->get()->getRowArray()['email_verified_at']);
    }

    public function testFiveIncorrectAttemptsConsumeCode(): void
    {
        $rowId = $this->insertCode('123456', date('Y-m-d H:i:s'), date('Y-m-d H:i:s', time() + 300));
        $service = new VerificationService();

        for ($i = 0; $i < VerificationService::MAX_ATTEMPTS; $i++) {
            try {
                $service->verify($this->userId, '000000');
                $this->fail('Incorrect code was accepted.');
            } catch (RuntimeException) {
            }
        }

        $row = $this->db->table('email_verifications')->where('id', $rowId)->get()->getRowArray();

        $this->assertSame(VerificationService::MAX_ATTEMPTS, (int) $row['attempts']);
        $this->assertNotNull($row['consumed_at']);

        $this->expectException(RuntimeException::class);
        $service->verify($this->userId, '123456');
    }

    public function testResendCooldownBlocksImmediateRequest(): void
    {
        $service = new VerificationService();
        $service->sendCode($this->userId, 'verify@example.test', '127.0.0.1');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/wait a minute/i');
        $service->sendCode($this->userId, 'verify@example.test', '127.0.0.1');
    }

    public function testAccountRequestLimitAppliesWithinWindow(): void
    {
        for ($i = 0; $i < VerificationService::MAX_REQUESTS; $i++) {
            $this->insertCode(
                '123456',
                date('Y-m-d H:i:s', time() - 120 - $i * 10),
                date('Y-m-d H:i:s', time() + 300)
            );
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/too many codes/i');
        (new VerificationService())->sendCode($this->userId, 'verify@example.test', '127.0.0.1');
    }

    public function testIpRequestLimitAppliesWithinWindow(): void
    {
        $otherUserId = $this->insertUser('other@example.test');

        for ($i = 0; $i < VerificationService::MAX_IP_REQUESTS; $i++) {
            $this->insertCode(
                '123456',
                date('Y-m-d H:i:s', time() - 120 - $i * 10),
                date('Y-m-d H:i:s', time() + 300),
                $otherUserId,
                '127.0.0.1'
            );
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/too many requests from this network/i');
        (new VerificationService())->sendCode($this->userId, 'verify@example.test', '127.0.0.1');
    }

    public function testEmailCorrectionInvalidatesPreviousCode(): void
    {
        $service = new VerificationService();
        $service->sendCode($this->userId, 'verify@example.test', '127.0.0.1');
        $oldCode = $this->lastCode();

        $this->db->table('email_verifications')
            ->where('user_id', $this->userId)
            ->update(['created_at' => date('Y-m-d H:i:s', time() - 120)]);

        $service->changeEmail($this->userId, 'corrected@example.test', '127.0.0.1');
        $newCode = $this->lastCode();

        $user = $this->db->table('users')->where('id', $this->userId)->get()->getRowArray();
        $this->assertSame('corrected@example.test', $user['email']);
        $this->assertNull($user['email_verified_at']);
        $this->assertNotSame($oldCode, $newCode);
        $this->assertCount(2, $this->sent);

        try {
            $service->verify($this->userId, $oldCode);
            $this->fail('The previous code was still accepted.');
        } catch (RuntimeException) {
        }

        $service->verify($this->userId, $newCode);
        $this->assertNotNull($this->db->table('users')->where('id', $this->userId)->get()->getRowArray()['email_verified_at']);
    }

    public function testAuditRecordStoresActorAndMetadata(): void
    {
        (new AuditService())->record('test.action', $this->userId, 'user', $this->userId, ['key' => 'value']);

        $row = $this->db->table('audit_logs')->where('action', 'test.action')->get()->getRowArray();

        $this->assertSame($this->userId, (int) $row['actor_id']);
        $this->assertSame('user', $row['entity_type']);
        $this->assertSame($this->userId, (int) $row['entity_id']);
        $this->assertSame(['key' => 'value'], json_decode($row['meta'], true));
    }

    private function insertUser(string $email): int
    {
        $now = date('Y-m-d H:i:s');

        $this->db->table('users')->insert([
            'first_name' => 'Test',
            'last_name' => 'Customer',
            'email' => $email,
            'phone' => '09170000000',
            'password_hash' => password_hash('secret', PASSWORD_DEFAULT),
            'role' => 'customer',
            'is_active' => 1,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return (int) $this->db->insertID();
    }

    private function insertCode(
        string $code,
        string $createdAt,
        string $expiresAt,
        ?int $userId = null,
        ?string $ip = '127.0.0.1'
    ): int {
        $this->db->table('email_verifications')->insert([
            'user_id' => $userId ?? $this->userId,
            'email' => 'verify@example.test',
            'code_hash' => password_hash($code, PASSWORD_DEFAULT),
            'attempts' => 0,
            'expires_at' => $expiresAt,
            'consumed_at' => null,
            'ip_address' => $ip,
            'created_at' => $createdAt,
        ]);

        return (int) $this->db->insertID();
    }

    private function lastCode(): string
    {
        $body = (string) end($this->sent)['body'];

        if (preg_match('/\b(\d{6})\b/', $body, $matches) !== 1) {
            $this->fail('No verification code found in the sent email.');
        }

        return $matches[1];
    }
}

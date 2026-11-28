<?php

namespace App\Services;

use RuntimeException;
use Throwable;

/**
 * Email verification codes. Codes are hashed, single-use, and rate-limited
 * per account and per IP. All limits are enforced server-side.
 */
class VerificationService
{
    public const CODE_TTL_MINUTES = 5;

    public const MAX_ATTEMPTS = 5;

    public const COOLDOWN_SECONDS = 60;

    public const REQUEST_WINDOW_MINUTES = 25;

    public const MAX_REQUESTS = 5;

    public const MAX_IP_REQUESTS = 20;

    protected $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    /**
     * Issue a new code. Previous unused codes are invalidated first.
     */
    public function sendCode(int $userId, string $email, ?string $ipAddress = null): void
    {
        $email = strtolower(trim($email));

        $this->assertCanSend($userId, $ipAddress);

        $code = (string) random_int(100000, 999999);
        $now = date('Y-m-d H:i:s');
        $expires = date('Y-m-d H:i:s', strtotime($now) + self::CODE_TTL_MINUTES * 60);

        $this->db->transBegin();

        try {
            $this->db->table('email_verifications')
                ->where('user_id', $userId)
                ->where('consumed_at', null)
                ->update(['consumed_at' => $now]);

            $this->db->table('email_verifications')->insert([
                'user_id' => $userId,
                'email' => $email,
                'code_hash' => password_hash($code, PASSWORD_DEFAULT),
                'attempts' => 0,
                'expires_at' => $expires,
                'consumed_at' => null,
                'ip_address' => $ipAddress,
                'created_at' => $now,
            ]);

            $verificationId = (int) $this->db->insertID();

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        if (ENVIRONMENT === 'development') {
            // Local-only fallback when mail transport is not configured.
            log_message('info', 'Email verification code for {email}: {code}', [
                'email' => $email,
                'code' => $code,
            ]);
        }

        if (! $this->sendEmail($email, $code)) {
            // Delivery never happened, so do not count it against the limits.
            $this->db->table('email_verifications')->where('id', $verificationId)->delete();

            throw new RuntimeException('We could not send the verification email. Please try again shortly.');
        }
    }

    /**
     * Verify a code and mark the account verified. Throws on any failure.
     */
    public function verify(int $userId, string $code): void
    {
        $code = trim($code);

        if (! preg_match('/^\d{6}$/', $code)) {
            throw new RuntimeException('Enter the six-digit code from your email.');
        }

        $this->db->transBegin();

        try {
            $row = $this->db->query(
                'SELECT * FROM email_verifications WHERE user_id = ? AND consumed_at IS NULL ORDER BY id DESC LIMIT 1 FOR UPDATE',
                [$userId]
            )->getRowArray();

            if (! $row) {
                throw new RuntimeException('Request a new verification code.');
            }

            $now = date('Y-m-d H:i:s');

            if ((int) $row['attempts'] >= self::MAX_ATTEMPTS) {
                $this->db->table('email_verifications')
                    ->where('id', (int) $row['id'])
                    ->update(['consumed_at' => $now]);

                $this->db->transCommit();

                throw new RuntimeException('Too many incorrect attempts. Request a new code.');
            }

            if ($row['expires_at'] < $now) {
                $this->db->table('email_verifications')
                    ->where('id', (int) $row['id'])
                    ->update(['consumed_at' => $now]);

                $this->db->transCommit();

                throw new RuntimeException('That code has expired. Request a new one.');
            }

            if (! password_verify($code, $row['code_hash'])) {
                $attempts = (int) $row['attempts'] + 1;
                $update = ['attempts' => $attempts];

                if ($attempts >= self::MAX_ATTEMPTS) {
                    $update['consumed_at'] = $now;
                }

                $this->db->table('email_verifications')
                    ->where('id', (int) $row['id'])
                    ->update($update);

                $this->db->transCommit();

                throw new RuntimeException('That code is incorrect or has expired.');
            }

            $this->db->table('email_verifications')
                ->where('id', (int) $row['id'])
                ->update(['consumed_at' => $now]);

            $this->db->table('users')
                ->where('id', $userId)
                ->update(['email_verified_at' => $now, 'updated_at' => $now]);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }
    }

    /**
     * Correct a mistyped email. The request limit stays on the account, so
     * changing the address does not reset it.
     */
    public function changeEmail(int $userId, string $email, ?string $ipAddress = null): void
    {
        $email = strtolower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }

        $user = $this->db->table('users')->where('id', $userId)->get()->getRowArray();

        if (! $user) {
            throw new RuntimeException('Account not found.');
        }

        if (! empty($user['email_verified_at'])) {
            throw new RuntimeException('Your email is already verified.');
        }

        $taken = $this->db->table('users')
            ->where('email', $email)
            ->where('id !=', $userId)
            ->countAllResults();

        if ($taken > 0) {
            throw new RuntimeException('An account with this email already exists.');
        }

        if ($user['email'] === $email) {
            $this->sendCode($userId, $email, $ipAddress);

            return;
        }

        $oldEmail = $user['email'];
        $now = date('Y-m-d H:i:s');

        $this->db->table('users')
            ->where('id', $userId)
            ->update(['email' => $email, 'email_verified_at' => null, 'updated_at' => $now]);

        try {
            $this->sendCode($userId, $email, $ipAddress);
        } catch (Throwable $e) {
            $this->db->table('users')
                ->where('id', $userId)
                ->update(['email' => $oldEmail, 'updated_at' => date('Y-m-d H:i:s')]);

            throw $e;
        }
    }

    /**
     * Change the address on an already-verified account and require a fresh
     * verification. The old address is restored if the code cannot be sent.
     */
    public function changeEmailAddress(int $userId, string $email, ?string $ipAddress = null): void
    {
        $email = strtolower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new RuntimeException('Enter a valid email address.');
        }

        $user = $this->db->table('users')->where('id', $userId)->get()->getRowArray();

        if (! $user) {
            throw new RuntimeException('Account not found.');
        }

        if (strtolower((string) $user['email']) === $email) {
            return;
        }

        $taken = $this->db->table('users')
            ->where('email', $email)
            ->where('id !=', $userId)
            ->countAllResults();

        if ($taken > 0) {
            throw new RuntimeException('An account with this email already exists.');
        }

        $oldEmail = $user['email'];
        $oldVerifiedAt = $user['email_verified_at'];

        $this->db->table('users')
            ->where('id', $userId)
            ->update(['email' => $email, 'email_verified_at' => null, 'updated_at' => date('Y-m-d H:i:s')]);

        try {
            $this->sendCode($userId, $email, $ipAddress);
        } catch (Throwable $e) {
            $this->db->table('users')
                ->where('id', $userId)
                ->update([
                    'email' => $oldEmail,
                    'email_verified_at' => $oldVerifiedAt,
                    'updated_at' => date('Y-m-d H:i:s'),
                ]);

            throw $e;
        }
    }

    private function assertCanSend(int $userId, ?string $ipAddress): void
    {
        $now = time();
        $latest = $this->db->table('email_verifications')
            ->where('user_id', $userId)
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();

        if ($latest && strtotime($latest['created_at']) > $now - self::COOLDOWN_SECONDS) {
            throw new RuntimeException('Please wait a minute before requesting another code.');
        }

        $windowStart = date('Y-m-d H:i:s', $now - self::REQUEST_WINDOW_MINUTES * 60);

        $accountRequests = $this->db->table('email_verifications')
            ->where('user_id', $userId)
            ->where('created_at >=', $windowStart)
            ->countAllResults();

        if ($accountRequests >= self::MAX_REQUESTS) {
            throw new RuntimeException('Too many codes requested. Try again in 25 minutes.');
        }

        if ($ipAddress !== null) {
            $ipRequests = $this->db->table('email_verifications')
                ->where('ip_address', $ipAddress)
                ->where('created_at >=', $windowStart)
                ->countAllResults();

            if ($ipRequests >= self::MAX_IP_REQUESTS) {
                throw new RuntimeException('Too many requests from this network. Try again later.');
            }
        }
    }

    private function sendEmail(string $email, string $code): bool
    {
        try {
            $config = config('Email');
            $from = $config->fromEmail !== '' ? $config->fromEmail : 'no-reply@lume.test';
            $fromName = $config->fromName !== '' ? $config->fromName : 'LUMÉ Beauty Studio';

            $mailer = service('email');
            $mailer->clear();
            $mailer->setFrom($from, $fromName);
            $mailer->setTo($email);
            $mailer->setSubject('Your LUMÉ verification code');
            $mailer->setMailType('text');
            $mailer->setMessage(
                "Your LUMÉ verification code is {$code}.\n\n"
                . "It expires in 5 minutes. If you did not create an account, you can ignore this email."
            );

            return $mailer->send() === true;
        } catch (Throwable $e) {
            log_message('error', 'Verification email failed for {email}: {msg}', [
                'email' => $email,
                'msg' => $e->getMessage(),
            ]);

            return false;
        }
    }
}

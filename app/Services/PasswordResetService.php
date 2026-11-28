<?php

namespace App\Services;

use RuntimeException;
use Throwable;

/**
 * Single-use, hashed password reset tokens. The email request is rate-limited
 * per account and per IP; callers always show the same message so the form
 * cannot be used to discover which addresses have accounts.
 */
class PasswordResetService
{
    public const TOKEN_TTL_MINUTES = 60;

    public const COOLDOWN_SECONDS = 60;

    public const REQUEST_WINDOW_MINUTES = 60;

    public const MAX_REQUESTS = 3;

    public const MAX_IP_REQUESTS = 10;

    protected $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    /**
     * Issue a reset link when the address belongs to an active account.
     * Returns false for unknown addresses, invalid input, and mail failures.
     */
    public function request(string $email, ?string $ipAddress = null): bool
    {
        $email = strtolower(trim($email));

        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $this->assertCanRequest($email, $ipAddress);

        $user = $this->db->table('users')
            ->where('email', $email)
            ->where('is_active', 1)
            ->get()
            ->getRowArray();

        if (! $user) {
            return false;
        }

        $token = bin2hex(random_bytes(32));
        $now = date('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            $this->db->table('password_resets')
                ->where('user_id', (int) $user['id'])
                ->where('used_at', null)
                ->update(['used_at' => $now, 'updated_at' => $now]);

            $this->db->table('password_resets')->insert([
                'user_id' => (int) $user['id'],
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'expires_at' => date('Y-m-d H:i:s', strtotime($now) + self::TOKEN_TTL_MINUTES * 60),
                'ip_address' => $ipAddress,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $resetId = (int) $this->db->insertID();

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        if (ENVIRONMENT === 'development') {
            // Local-only fallback when mail transport is not configured.
            log_message('info', 'Password reset link for {email}: {url}', [
                'email' => $email,
                'url' => site_url('reset-password/' . $token),
            ]);
        }

        if (! $this->sendEmail($email, $token)) {
            // Delivery never happened, so do not count it against the limits.
            $this->db->table('password_resets')->where('id', $resetId)->delete();

            return false;
        }

        return true;
    }

    /**
     * Consume a token and replace the password. Throws when the link is
     * invalid, expired, or already used.
     */
    public function reset(string $token, string $password): void
    {
        if (! preg_match('/^[a-f0-9]{64}$/', $token)) {
            throw new RuntimeException('That reset link is invalid or has expired.');
        }

        if (strlen($password) < 8) {
            throw new RuntimeException('Use at least 8 characters for your password.');
        }

        $hash = hash('sha256', $token);
        $now = date('Y-m-d H:i:s');

        $this->db->transBegin();

        try {
            $row = $this->db->query(
                'SELECT * FROM password_resets WHERE token_hash = ? AND used_at IS NULL LIMIT 1 FOR UPDATE',
                [$hash]
            )->getRowArray();

            if (! $row || $row['expires_at'] < $now) {
                throw new RuntimeException('That reset link is invalid or has expired.');
            }

            $this->db->table('users')
                ->where('id', (int) $row['user_id'])
                ->update([
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                    'updated_at' => $now,
                ]);

            $this->db->table('password_resets')
                ->where('id', (int) $row['id'])
                ->update(['used_at' => $now, 'updated_at' => $now]);

            $this->db->table('password_resets')
                ->where('user_id', (int) $row['user_id'])
                ->where('used_at', null)
                ->update(['used_at' => $now, 'updated_at' => $now]);

            $this->db->transCommit();
        } catch (Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        (new AuditService())->record('account.password_reset', (int) $row['user_id'], 'user', (int) $row['user_id']);
    }

    private function assertCanRequest(string $email, ?string $ipAddress): void
    {
        $now = time();
        $latest = $this->db->table('password_resets')
            ->where('email', $email)
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();

        if ($latest && strtotime($latest['created_at']) > $now - self::COOLDOWN_SECONDS) {
            throw new RuntimeException('Please wait a minute before requesting another link.');
        }

        $windowStart = date('Y-m-d H:i:s', $now - self::REQUEST_WINDOW_MINUTES * 60);

        $accountRequests = $this->db->table('password_resets')
            ->where('email', $email)
            ->where('created_at >=', $windowStart)
            ->countAllResults();

        if ($accountRequests >= self::MAX_REQUESTS) {
            throw new RuntimeException('Too many reset requests. Try again in an hour.');
        }

        if ($ipAddress !== null) {
            $ipRequests = $this->db->table('password_resets')
                ->where('ip_address', $ipAddress)
                ->where('created_at >=', $windowStart)
                ->countAllResults();

            if ($ipRequests >= self::MAX_IP_REQUESTS) {
                throw new RuntimeException('Too many requests from this network. Try again later.');
            }
        }
    }

    private function sendEmail(string $email, string $token): bool
    {
        try {
            $config = config('Email');
            $from = $config->fromEmail !== '' ? $config->fromEmail : 'no-reply@lume.test';
            $fromName = $config->fromName !== '' ? $config->fromName : 'LUMÉ Beauty Studio';

            $mailer = service('email');
            $mailer->clear();
            $mailer->setFrom($from, $fromName);
            $mailer->setTo($email);
            $mailer->setSubject('Reset your LUMÉ password');
            $mailer->setMailType('text');
            $mailer->setMessage(
                "We received a request to reset your LUMÉ password.\n\n"
                . 'Open this link to choose a new password: ' . site_url('reset-password/' . $token) . "\n\n"
                . 'The link expires in 60 minutes and works once. '
                . 'If you did not request this, you can ignore this email.'
            );

            return $mailer->send() === true;
        } catch (Throwable $e) {
            log_message('error', 'Password reset email failed for {email}: {msg}', [
                'email' => $email,
                'msg' => $e->getMessage(),
            ]);

            return false;
        }
    }
}

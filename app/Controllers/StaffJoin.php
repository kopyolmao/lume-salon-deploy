<?php

namespace App\Controllers;

use App\Models\UserModel;
use App\Services\VerificationService;
use CodeIgniter\Exceptions\PageNotFoundException;
use Config\StaffInvite;
use RuntimeException;
use Throwable;

/**
 * Secret-link staff registration: email verification first, then owner review.
 * No session is upgraded to a staff login until the owner approves the account.
 */
class StaffJoin extends BaseController
{
    private const ROLES = ['stylist', 'receptionist', 'manager'];

    public function show(string $token)
    {
        $this->assertToken($token);

        return view('staff_join/form', [
            'title' => 'Staff registration',
            'token' => $token,
            'roles' => self::ROLES,
        ]);
    }

    public function register(string $token)
    {
        $this->assertToken($token);

        $throttleKey = 'staff-join-' . hash('sha256', (string) $this->request->getIPAddress());
        if (! service('throttler')->check($throttleKey, 5, HOUR, 0)) {
            return redirect()->back()->with('error', 'Too many staff applications from this network. Try again later.');
        }

        if (! $this->validate([
            'first_name' => 'required|max_length[100]',
            'last_name' => 'required|max_length[100]',
            'email' => 'required|valid_email|is_unique[users.email]',
            'phone' => 'required|max_length[30]',
            'role' => 'required|in_list[stylist,receptionist,manager]',
            'password' => 'required|min_length[8]',
            'password_confirm' => 'required|matches[password]',
        ])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $userId = (int) (new UserModel())->insert([
                'first_name' => trim((string) $this->request->getPost('first_name')),
                'last_name' => trim((string) $this->request->getPost('last_name')),
                'email' => strtolower(trim((string) $this->request->getPost('email'))),
                'phone' => trim((string) $this->request->getPost('phone')),
                'password_hash' => password_hash((string) $this->request->getPost('password'), PASSWORD_DEFAULT),
                'role' => (string) $this->request->getPost('role'),
                'is_active' => 0,
                'email_verified_at' => null,
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], true);

            if ($userId <= 0) {
                throw new RuntimeException('Could not create the staff account.');
            }

            $applicationId = (int) $db->table('staff_applications')->insert([
                'user_id' => $userId,
                'requested_role' => (string) $this->request->getPost('role'),
                'status' => 'pending_email',
                'created_at' => date('Y-m-d H:i:s'),
                'updated_at' => date('Y-m-d H:i:s'),
            ], true);

            if ($applicationId <= 0) {
                throw new RuntimeException('Could not create the staff application.');
            }

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();

            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        session()->set([
            'staff_join_user_id' => $userId,
            'staff_join_application_id' => $applicationId,
            'staff_join_email' => strtolower(trim((string) $this->request->getPost('email'))),
        ]);

        try {
            (new VerificationService())->sendCode($userId, (string) session('staff_join_email'), $this->request->getIPAddress());
        } catch (RuntimeException $e) {
            return redirect()->to('/staff/join/' . $token . '/verify')
                ->with('error', $e->getMessage());
        }

        return redirect()->to('/staff/join/' . $token . '/verify')
            ->with('success', 'Enter the six-digit code sent to your email.');
    }

    public function showVerify(string $token)
    {
        $this->assertToken($token);
        $this->assertSignupSession();

        return view('staff_join/verify', [
            'title' => 'Verify staff email',
            'token' => $token,
            'email' => (string) session('staff_join_email'),
        ]);
    }

    public function verify(string $token)
    {
        $this->assertToken($token);
        $userId = $this->assertSignupSession();
        $code = trim((string) $this->request->getPost('code'));

        try {
            (new VerificationService())->verify($userId, $code);
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        db_connect()->table('staff_applications')
            ->where('user_id', $userId)
            ->update(['status' => 'pending_approval', 'updated_at' => date('Y-m-d H:i:s')]);

        return redirect()->to('/staff/join/' . $token . '/pending')
            ->with('success', 'Email verified. Your application is waiting for owner approval.');
    }

    public function resend(string $token)
    {
        $this->assertToken($token);
        $userId = $this->assertSignupSession();

        try {
            (new VerificationService())->sendCode($userId, (string) session('staff_join_email'), $this->request->getIPAddress());
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->back()->with('success', 'A new code has been sent.');
    }

    public function pending(string $token)
    {
        $this->assertToken($token);
        $userId = $this->assertSignupSession();

        $application = db_connect()->table('staff_applications')
            ->where('user_id', $userId)
            ->get()
            ->getRowArray();

        return view('staff_join/pending', [
            'title' => 'Staff application',
            'token' => $token,
            'application' => $application,
        ]);
    }

    private function assertToken(string $token): void
    {
        $expected = config(StaffInvite::class)->token;

        if (strlen($expected) < 24 || ! hash_equals($expected, $token)) {
            throw PageNotFoundException::forPageNotFound();
        }
    }

    private function assertSignupSession(): int
    {
        $userId = (int) session('staff_join_user_id');

        if ($userId <= 0) {
            throw PageNotFoundException::forPageNotFound();
        }

        $application = db_connect()->table('staff_applications')
            ->where('user_id', $userId)
            ->get()
            ->getRowArray();

        if (! $application || ! in_array($application['status'], ['pending_email', 'pending_approval'], true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $userId;
    }
}

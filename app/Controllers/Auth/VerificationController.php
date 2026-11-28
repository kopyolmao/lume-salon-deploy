<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Models\ServiceModel;
use App\Models\UserModel;
use App\Services\AuditService;
use App\Services\VerificationService;
use RuntimeException;

class VerificationController extends BaseController
{
    public function show()
    {
        $user = $this->currentUser();

        if (! $user) {
            return redirect()->to('/login');
        }

        if (! empty($user['email_verified_at'])) {
            session()->set('email_verified', true);

            return $this->afterVerificationRedirect();
        }

        return view('auth/verify', ['email' => $user['email']]);
    }

    public function verify()
    {
        $user = $this->currentUser();

        if (! $user) {
            return redirect()->to('/login');
        }

        try {
            (new VerificationService())->verify((int) $user['id'], (string) $this->request->getPost('code'));
        } catch (RuntimeException $e) {
            return redirect()->to('/verify-email')->with('error', $e->getMessage());
        }

        session()->set('email_verified', true);
        (new AuditService())->record('account.email_verified', (int) $user['id'], 'user', (int) $user['id']);

        return $this->afterVerificationRedirect('Email verified. You can now book an appointment.');
    }

    public function resend()
    {
        $user = $this->currentUser();

        if (! $user) {
            return redirect()->to('/login');
        }

        if (! empty($user['email_verified_at'])) {
            return $this->afterVerificationRedirect();
        }

        try {
            (new VerificationService())->sendCode(
                (int) $user['id'],
                $user['email'],
                $this->request->getIPAddress()
            );
        } catch (RuntimeException $e) {
            return redirect()->to('/verify-email')->with('error', $e->getMessage());
        }

        return redirect()->to('/verify-email')->with('success', 'A new code is on its way.');
    }

    public function changeEmail()
    {
        $user = $this->currentUser();

        if (! $user) {
            return redirect()->to('/login');
        }

        $email = (string) $this->request->getPost('email');

        try {
            (new VerificationService())->changeEmail(
                (int) $user['id'],
                $email,
                $this->request->getIPAddress()
            );
        } catch (RuntimeException $e) {
            return redirect()->to('/verify-email')->with('error', $e->getMessage());
        }

        session()->set('email_verified', false);
        (new AuditService())->record('account.email_changed', (int) $user['id'], 'user', (int) $user['id'], [
            'old_email' => $user['email'],
            'new_email' => strtolower(trim($email)),
        ]);

        return redirect()->to('/verify-email')->with('success', 'Email updated. A new code was sent.');
    }

    /**
     * @return array<string, mixed>|null
     */
    private function currentUser(): ?array
    {
        return (new UserModel())->find((int) session('user_id'));
    }

    private function afterVerificationRedirect(?string $successMessage = null)
    {
        if ((array) session('booking_cart_service_ids') !== []) {
            session()->remove('pending_booking_service_id');
            $successMessage = $successMessage ?? 'Your selections are saved. Choose a date and time for each service to continue.';
            $redirect = redirect()->to('/book/visit');

            return $successMessage ? $redirect->with('success', $successMessage) : $redirect;
        }

        $serviceId = (int) session('pending_booking_service_id');

        if ($serviceId > 0) {
            session()->remove('pending_booking_service_id');
            $service = (new ServiceModel())
                ->where('is_active', 1)
                ->find($serviceId);

            if ($service) {
                $redirect = redirect()->to('/book/' . $serviceId);

                return $successMessage ? $redirect->with('success', $successMessage) : $redirect;
            }

            return redirect()->to('/dashboard')->with(
                'error',
                'Your selected service is no longer available. Please choose another service.'
            );
        }

        $redirect = redirect()->to('/dashboard');

        return $successMessage ? $redirect->with('success', $successMessage) : $redirect;
    }
}

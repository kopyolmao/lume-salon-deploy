<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Models\ServiceModel;
use App\Models\UserModel;
use App\Services\AuditService;

class LoginController extends BaseController
{
    public function showLogin()
    {
        if (session('user_id')) {
            return redirect()->to('/dashboard');
        }

        $services = (new ServiceModel())
            ->where('is_active', 1)
            ->orderBy('name', 'ASC')
            ->findAll();

        $requestedServiceId = old('service_id') ?? $this->request->getGet('service_id');
        $serviceId = filter_var($requestedServiceId, FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1],
        ]);
        $selectedService = $serviceId === false
            ? null
            : (new ServiceModel())->where('is_active', 1)->find((int) $serviceId);
        $cartIds = array_values(array_unique(array_filter(
            array_map('intval', (array) session('booking_cart_service_ids')),
            static fn (int $id): bool => $id > 0
        )));
        $cartServices = $cartIds === []
            ? []
            : (new ServiceModel())
                ->where('is_active', 1)
                ->whereIn('id', $cartIds)
                ->orderBy('name', 'ASC')
                ->findAll();

        return view('auth/login', [
            'services' => $services,
            'selectedService' => $selectedService,
            'cartServices' => $cartServices,
        ]);
    }

    public function login()
    {
        if (! $this->validate([
            'email' => [
                'label' => 'Email address',
                'rules' => 'required|valid_email',
                'errors' => [
                    'required' => 'Enter your email address.',
                    'valid_email' => 'Enter a valid email address.',
                ],
            ],
            'password' => [
                'label' => 'Password',
                'rules' => 'required',
                'errors' => ['required' => 'Enter your password.'],
            ],
        ])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $requestedServiceId = trim((string) $this->request->getPost('service_id'));
        $selectedServiceId = null;

        if ($requestedServiceId !== '') {
            $serviceId = filter_var($requestedServiceId, FILTER_VALIDATE_INT, [
                'options' => ['min_range' => 1],
            ]);
            $service = $serviceId === false
                ? null
                : (new ServiceModel())->where('is_active', 1)->find((int) $serviceId);

            if (! $service) {
                return redirect()->back()->withInput()->with(
                    'error',
                    'That service is no longer available. Please choose another.'
                );
            }

            $selectedServiceId = (int) $service['id'];
        }

        if ($selectedServiceId !== null) {
            $cartIds = array_map('intval', (array) session('booking_cart_service_ids'));

            if (! in_array($selectedServiceId, $cartIds, true)) {
                $cartIds[] = $selectedServiceId;
                session()->set('booking_cart_service_ids', $cartIds);
            }
        }

        $email = strtolower(trim((string) $this->request->getPost('email')));
        $throttler = service('throttler');
        $throttleKey = 'login-' . hash('sha256', $email . '|' . $this->request->getIPAddress());

        if (! $throttler->check($throttleKey, 5, 15 * MINUTE, 0)) {
            return redirect()->back()->withInput()->with(
                'error',
                'Too many failed sign-in attempts. Try again in 15 minutes.'
            );
        }

        $user = (new UserModel())->where('email', $this->request->getPost('email'))->first();

        if (! $user || ! password_verify((string) $this->request->getPost('password'), $user['password_hash'])) {
            $throttler->check($throttleKey, 5, 15 * MINUTE);

            return redirect()->back()->withInput()->with('error', 'Invalid email or password.');
        }

        if (! $user['is_active']) {
            $application = db_connect()->table('staff_applications')
                ->where('user_id', (int) $user['id'])
                ->orderBy('id', 'DESC')
                ->get()
                ->getRowArray();

            $message = match ($application['status'] ?? '') {
                'pending_email' => 'Verify your staff email before signing in.',
                'pending_approval' => 'Your staff account is waiting for owner approval.',
                'rejected' => 'Your staff application was rejected. Contact the owner if this is a mistake.',
                default => 'This account is inactive. Contact the salon owner.',
            };

            return redirect()->back()->withInput()->with('error', $message);
        }

        $throttler->remove($throttleKey);

        session()->regenerate();
        session()->set([
            'user_id' => $user['id'],
            'user_name' => $user['first_name'] . ' ' . $user['last_name'],
            'role' => $user['role'],
            'email_verified' => ! empty($user['email_verified_at']),
        ]);

        (new AuditService())->record('auth.login', (int) $user['id'], 'user', (int) $user['id'], [
            'role' => $user['role'],
        ]);

        if ($user['role'] === 'customer' && empty($user['email_verified_at'])) {
            if ($selectedServiceId !== null) {
                session()->set('pending_booking_service_id', $selectedServiceId);
            }

            return redirect()->to('/verify-email')
                ->with('success', 'Verify your email before booking an appointment.');
        }

        if ($user['role'] === 'customer' && (array) session('booking_cart_service_ids') !== []) {
            session()->remove('pending_booking_service_id');

            return redirect()->to('/book/visit')
                ->with('success', 'Your selections are saved. Choose a date and time for each service to continue.');
        }

        return redirect()->to('/dashboard');
    }

    public function logout()
    {
        $actorId = (int) session('user_id');

        if ($actorId !== 0) {
            (new AuditService())->record('auth.logout', $actorId);
        }

        session()->destroy();

        return redirect()->to('/login');
    }
}

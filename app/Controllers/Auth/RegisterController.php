<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Models\ServiceModel;
use App\Models\UserModel;
use App\Services\AuditService;
use App\Services\VerificationService;
use RuntimeException;

class RegisterController extends BaseController
{
    public function showRegister()
    {
        if (session('user_id')) {
            return redirect()->to('/dashboard');
        }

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

        return view('auth/register', [
            'selectedService' => $selectedService,
            'cartServices' => $cartServices,
        ]);
    }

    public function register()
    {
        if (! $this->validate([
            'first_name' => [
                'label' => 'First name',
                'rules' => 'required|max_length[100]',
                'errors' => [
                    'required' => 'Enter your first name.',
                    'max_length' => 'Keep your first name under 100 characters.',
                ],
            ],
            'last_name' => [
                'label' => 'Last name',
                'rules' => 'required|max_length[100]',
                'errors' => [
                    'required' => 'Enter your last name.',
                    'max_length' => 'Keep your last name under 100 characters.',
                ],
            ],
            'email' => [
                'label' => 'Email address',
                'rules' => 'required|valid_email|is_unique[users.email]',
                'errors' => [
                    'required' => 'Enter your email address.',
                    'valid_email' => 'Enter a valid email address.',
                    'is_unique' => 'An account with this email already exists.',
                ],
            ],
            'phone' => [
                'label' => 'Mobile number',
                'rules' => 'required|max_length[30]',
                'errors' => [
                    'required' => 'Enter your mobile number.',
                    'max_length' => 'Keep your mobile number under 30 characters.',
                ],
            ],
            'password' => [
                'label' => 'Password',
                'rules' => 'required|min_length[8]',
                'errors' => [
                    'required' => 'Create a password.',
                    'min_length' => 'Use at least 8 characters.',
                ],
            ],
            'password_confirm' => [
                'label' => 'Password confirmation',
                'rules' => 'required|matches[password]',
                'errors' => [
                    'required' => 'Confirm your password.',
                    'matches' => 'Your passwords do not match.',
                ],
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

        $model = new UserModel();
        $created = $model->insert([
            'first_name' => $this->request->getPost('first_name'),
            'last_name' => $this->request->getPost('last_name'),
            'email' => $this->request->getPost('email'),
            'phone' => $this->request->getPost('phone'),
            'password_hash' => password_hash($this->request->getPost('password'), PASSWORD_DEFAULT),
            'role' => 'customer',
            'is_active' => 1,
        ]);

        if (! $created) {
            return redirect()->back()->withInput()
                ->with('error', 'We could not create your account. Please try again.');
        }

        $userId = (int) $model->getInsertID();

        (new AuditService())->record('account.registered', $userId, 'user', $userId, [
            'email' => $this->request->getPost('email'),
            'role' => 'customer',
        ]);

        session()->regenerate();
        session()->set([
            'user_id' => $userId,
            'user_name' => $this->request->getPost('first_name') . ' ' . $this->request->getPost('last_name'),
            'role' => 'customer',
            'email_verified' => false,
        ]);

        if ($selectedServiceId !== null) {
            session()->set('pending_booking_service_id', $selectedServiceId);
        }

        try {
            (new VerificationService())->sendCode(
                $userId,
                (string) $this->request->getPost('email'),
                $this->request->getIPAddress()
            );
        } catch (RuntimeException $e) {
            return redirect()->to('/verify-email')->with('error', $e->getMessage());
        }

        return redirect()->to('/verify-email')
            ->with('success', 'Account created. Enter the code we sent to your email.');
    }
}

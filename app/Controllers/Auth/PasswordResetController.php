<?php

namespace App\Controllers\Auth;

use App\Controllers\BaseController;
use App\Services\PasswordResetService;
use RuntimeException;

class PasswordResetController extends BaseController
{
    public function showRequest()
    {
        if (session('user_id')) {
            return redirect()->to('/dashboard');
        }

        return view('auth/forgot');
    }

    public function send()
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
        ])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            (new PasswordResetService())->request(
                (string) $this->request->getPost('email'),
                $this->request->getIPAddress()
            );
        } catch (RuntimeException $e) {
            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }

        return redirect()->to('/forgot-password')->with(
            'success',
            'If an account matches that email, a reset link is on its way. Check your inbox.'
        );
    }

    public function showReset($token = null)
    {
        return view('auth/reset', ['token' => (string) $token]);
    }

    public function reset()
    {
        if (! $this->validate([
            'token' => [
                'label' => 'Reset link',
                'rules' => 'required|regex_match[/^[a-f0-9]{64}$/]',
                'errors' => ['regex_match' => 'That reset link is invalid or has expired.'],
            ],
            'password' => [
                'label' => 'Password',
                'rules' => 'required|min_length[8]',
                'errors' => [
                    'required' => 'Choose a new password.',
                    'min_length' => 'Use at least 8 characters.',
                ],
            ],
            'password_confirm' => [
                'label' => 'Password confirmation',
                'rules' => 'required|matches[password]',
                'errors' => [
                    'required' => 'Confirm your new password.',
                    'matches' => 'Your passwords do not match.',
                ],
            ],
        ])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        try {
            (new PasswordResetService())->reset(
                (string) $this->request->getPost('token'),
                (string) $this->request->getPost('password')
            );
        } catch (RuntimeException $e) {
            return redirect()->back()->with('error', $e->getMessage());
        }

        return redirect()->to('/login')->with('success', 'Password updated. Sign in with your new password.');
    }
}

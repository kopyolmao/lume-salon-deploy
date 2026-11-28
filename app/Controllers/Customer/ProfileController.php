<?php

namespace App\Controllers\Customer;

use App\Controllers\BaseController;
use App\Models\UserModel;
use App\Services\AuditService;
use App\Services\VerificationService;
use RuntimeException;

class ProfileController extends BaseController
{
    public function index()
    {
        $user = (new UserModel())->find((int) session('user_id'));

        if (! $user) {
            return redirect()->to('/login');
        }

        return view('customer/profile', [
            'title' => 'My details',
            'user' => $user,
        ]);
    }

    public function update()
    {
        $userId = (int) session('user_id');
        $users = new UserModel();
        $user = $users->find($userId);

        if (! $user) {
            return redirect()->to('/login');
        }

        if ((string) $this->request->getPost('section') === 'password') {
            return $this->updatePassword($user);
        }

        if (! $this->validate([
            'first_name' => 'required|max_length[100]',
            'last_name' => 'required|max_length[100]',
            'phone' => 'required|max_length[30]',
            'email' => 'required|valid_email|is_unique[users.email,id,' . $userId . ']',
        ])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $firstName = trim((string) $this->request->getPost('first_name'));
        $lastName = trim((string) $this->request->getPost('last_name'));
        $phone = trim((string) $this->request->getPost('phone'));
        $email = strtolower(trim((string) $this->request->getPost('email')));
        $emailChanged = $email !== strtolower((string) $user['email']);

        if ($emailChanged) {
            try {
                (new VerificationService())->changeEmailAddress($userId, $email, $this->request->getIPAddress());
            } catch (RuntimeException $e) {
                return redirect()->back()->withInput()->with('error', $e->getMessage());
            }
        }

        $users->update($userId, [
            'first_name' => $firstName,
            'last_name' => $lastName,
            'phone' => $phone,
            'email' => $email,
        ]);

        session()->set('user_name', $firstName . ' ' . $lastName);

        if ($emailChanged) {
            session()->set('email_verified', false);
        }

        (new AuditService())->record('account.updated', $userId, 'user', $userId, [
            'email_changed' => $emailChanged,
        ]);

        if ($emailChanged) {
            return redirect()->to('/verify-email')
                ->with('success', 'Your details were saved. Verify your new email to keep booking.');
        }

        return redirect()->to(site_url('profile'))->with('success', 'Your details have been updated.');
    }

    /**
     * @param array<string, mixed> $user
     */
    private function updatePassword(array $user)
    {
        $userId = (int) $user['id'];

        if (! $this->validate([
            'current_password' => 'required',
            'new_password' => 'required|min_length[8]',
            'password_confirm' => 'required|matches[new_password]',
        ])) {
            return redirect()->back()->with('errors', $this->validator->getErrors());
        }

        if (! password_verify((string) $this->request->getPost('current_password'), (string) $user['password_hash'])) {
            return redirect()->back()->with('error', 'Your current password is incorrect.');
        }

        (new UserModel())->update($userId, [
            'password_hash' => password_hash((string) $this->request->getPost('new_password'), PASSWORD_DEFAULT),
        ]);

        (new AuditService())->record('account.password_changed', $userId, 'user', $userId);

        return redirect()->to(site_url('profile'))->with('success', 'Your password has been changed.');
    }
}

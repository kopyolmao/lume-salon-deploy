<?php

namespace App\Filters;

use CodeIgniter\Filters\FilterInterface;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Reads verification state from the database, not the session, so a stale
 * session cannot bypass the booking lock.
 */
class VerifiedFilter implements FilterInterface
{
    public function before(RequestInterface $request, $arguments = null)
    {
        $userId = (int) session('user_id');

        if ($userId === 0) {
            return redirect()->to('/login');
        }

        $row = db_connect()->table('users')
            ->select('email_verified_at')
            ->where('id', $userId)
            ->get()
            ->getRowArray();

        if (! $row || empty($row['email_verified_at'])) {
            session()->set('email_verified', false);

            return redirect()->to('/verify-email')
                ->with('error', 'Verify your email address before booking an appointment.');
        }

        if (session('email_verified') !== true) {
            session()->set('email_verified', true);
        }
    }

    public function after(RequestInterface $request, ResponseInterface $response, $arguments = null)
    {
    }
}

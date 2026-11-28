<?php

namespace App\Controllers;

use App\Services\BookingService;
use App\Services\ReservationService;
use RuntimeException;

class Appointments extends BaseController
{
    public function index()
    {
        $reservations = new ReservationService();
        $reservations->expireDueHolds();
        $reservations->completePastAppointments();

        $q = trim((string)($this->request->getGet('q') ?? ''));
        $status = (string)($this->request->getGet('status') ?? '');

        $builder = db_connect()->table('appointments')
            ->select('appointments.*, s.name AS service_name, cu.first_name AS customer_first, cu.last_name AS customer_last, cu.email AS customer_email, st.first_name AS stylist_first, st.last_name AS stylist_last, t.payment_status, t.deposit_amount, t.remaining_balance, t.appointment_id AS transaction_appointment_id, (SELECT COUNT(*) FROM appointments visit_sessions WHERE visit_sessions.visit_id = appointments.visit_id) AS visit_session_count')
            ->join('services s', 's.id = appointments.service_id')
            ->join('users cu', 'cu.id = appointments.customer_id')
            ->join('users st', 'st.id = appointments.stylist_id')
            ->join('transactions t', '(t.visit_id = appointments.visit_id OR t.appointment_id = appointments.id)', 'left');

        $role = session('role');
        if ($role === 'customer') {
            $builder->where('appointments.customer_id', session('user_id'));
        } elseif ($role === 'stylist') {
            $builder->where('appointments.stylist_id', session('user_id'));
        }

        if ($q !== '') {
            $builder->groupStart()
                ->like('cu.first_name', $q)
                ->orLike('cu.last_name', $q)
                ->orLike('cu.email', $q)
                ->orLike('s.name', $q)
                ->groupEnd();
        }

        if (in_array($status, ReservationService::STATUSES, true)) {
            $builder->where('appointments.status', $status);
        }

        $builder
            ->orderBy('appointments.appointment_date', 'DESC')
            ->orderBy('appointments.start_time', 'ASC');

        $perPage = 25;
        $total = $builder->countAllResults(false);
        $pageCount = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($this->request->getGet('page') ?? 1)), $pageCount);
        $appointments = $builder->get($perPage, ($page - 1) * $perPage)->getResultArray();
        $pager = service('pager');
        $pager->only(['q', 'status']);
        $pager->makeLinks($page, $perPage, $total);

        return view('appointments/index', [
            'title' => 'Appointments',
            'appointments' => $appointments,
            'pager' => $pager,
            'q' => $q,
            'status' => $status,
        ]);
    }

    public function updateStatus($id = null)
    {
        $target = (string) $this->request->getPost('status');
        $appointment = db_connect()->table('appointments')->where('id', (int) $id)->get()->getRowArray();

        if (! $appointment) {
            return redirect()->to('/appointments')->with('error', 'Appointment not found.');
        }

        $role = session('role');

        if ($role === 'stylist') {
            if ((int) $appointment['stylist_id'] !== (int) session('user_id')) {
                return redirect()->to('/appointments')->with('error', 'You can only update your own appointments.');
            }

            if (! in_array($target, ['in_progress', 'completed'], true)) {
                return redirect()->to('/appointments')->with('error', 'You cannot make that change.');
            }
        }

        try {
            (new ReservationService())->transition((int) $id, $target, (int) session('user_id'));
        } catch (RuntimeException $e) {
            return redirect()->to('/appointments')->with('error', $e->getMessage());
        }

        return redirect()->to('/appointments')->with('success', 'Appointment updated.');
    }

    public function reassignForm($id = null)
    {
        $appointment = $this->staffAppointment((int) $id);

        if (! $appointment) {
            return redirect()->to('/appointments')->with('error', 'Appointment not found.');
        }

        if (! in_array($appointment['status'], ['pending_payment', 'confirmed'], true)) {
            return redirect()->to('/appointments')->with('error', 'Only an active reservation can be reassigned.');
        }

        return view('appointments/reassign', [
            'title' => 'Reassign appointment',
            'appointment' => $appointment,
            'alternatives' => (new BookingService())->replacementStylists((int) $appointment['id']),
        ]);
    }

    public function reassignSave($id = null)
    {
        $stylistId = (int) $this->request->getPost('stylist_id');

        if ($stylistId <= 0) {
            return redirect()->to('/appointments/' . (int) $id . '/reassign')->with('error', 'Choose a replacement stylist.');
        }

        try {
            (new BookingService())->reassign((int) $id, $stylistId, (int) session('user_id'));
        } catch (RuntimeException $e) {
            return redirect()->to('/appointments/' . (int) $id . '/reassign')->with('error', $e->getMessage());
        }

        return redirect()->to('/appointments')->with('success', 'Appointment reassigned.');
    }

    private function staffAppointment(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return db_connect()->table('appointments a')
            ->select('a.*, s.name AS service_name, cu.first_name AS customer_first, cu.last_name AS customer_last, st.first_name AS stylist_first, st.last_name AS stylist_last')
            ->join('services s', 's.id = a.service_id', 'left')
            ->join('users cu', 'cu.id = a.customer_id', 'left')
            ->join('users st', 'st.id = a.stylist_id', 'left')
            ->where('a.id', $id)
            ->get()
            ->getRowArray();
    }

    public function collectBalance($id = null)
    {
        $appointment = db_connect()->table('appointments')->where('id', (int) $id)->get()->getRowArray();

        if (! $appointment) {
            return redirect()->to('/appointments')->with('error', 'This appointment has no payment record.');
        }

        $transaction = db_connect()->table('transactions')
            ->groupStart()
            ->where('appointment_id', (int) $id)
            ->orWhere('visit_id', (int) ($appointment['visit_id'] ?? 0))
            ->groupEnd()
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();

        if (! $transaction) {
            return redirect()->to('/appointments')->with('error', 'This appointment has no payment record.');
        }

        try {
            (new ReservationService())->collectBalance(
                (int) $transaction['id'],
                (string) $this->request->getPost('method'),
                (int) session('user_id')
            );
        } catch (RuntimeException $e) {
            return redirect()->to('/appointments')->with('error', $e->getMessage());
        }

        return redirect()->to('/appointments')->with('success', 'Balance collected.');
    }

    public function refund($id = null)
    {
        $appointment = db_connect()->table('appointments')->where('id', (int) $id)->get()->getRowArray();

        if (! $appointment) {
            return redirect()->to('/appointments')->with('error', 'That payment is not awaiting a refund.');
        }

        $transaction = db_connect()->table('transactions')
            ->groupStart()
            ->where('appointment_id', (int) $id)
            ->orWhere('visit_id', (int) ($appointment['visit_id'] ?? 0))
            ->groupEnd()
            ->where('payment_status', 'refund_pending')
            ->orderBy('id', 'DESC')
            ->get()
            ->getRowArray();

        if (! $transaction) {
            return redirect()->to('/appointments')->with('error', 'That payment is not awaiting a refund.');
        }

        try {
            (new ReservationService())->refund((int) $transaction['id'], (int) session('user_id'));
        } catch (RuntimeException $e) {
            return redirect()->to('/appointments')->with('error', $e->getMessage());
        }

        return redirect()->to('/appointments')->with('success', 'Refund submitted to PayMongo.');
    }
}

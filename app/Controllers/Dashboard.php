<?php

namespace App\Controllers;

use App\Services\ReservationService;

class Dashboard extends BaseController
{
    public function index(): string
    {
        $reservations = new ReservationService();
        $reservations->expireDueHolds();
        $reservations->completePastAppointments();

        return session('role') === 'customer'
            ? $this->customerDashboard()
            : $this->staffDashboard();
    }

    private function customerDashboard(): string
    {
        $customerId = (int) session('user_id');

        $select = 'appointments.*, s.name AS service_name, s.duration_minutes, st.first_name AS stylist_first, st.last_name AS stylist_last, t.payment_status, t.deposit_amount, t.appointment_id AS transaction_appointment_id';

        $upcoming = $this->customerAppointments($customerId)
            ->select($select)
            ->join('services s', 's.id = appointments.service_id', 'left')
            ->join('users st', 'st.id = appointments.stylist_id', 'left')
            ->join('transactions t', '(t.visit_id = appointments.visit_id OR t.appointment_id = appointments.id)', 'left')
            ->whereIn('appointments.status', ['pending_payment', 'confirmed', 'in_progress'])
            ->where('appointments.appointment_date >=', date('Y-m-d'))
            ->orderBy('appointments.appointment_date', 'ASC')
            ->orderBy('appointments.start_time', 'ASC')
            ->limit(1)
            ->get()
            ->getRowArray();

        $due = $this->customerAppointments($customerId)
            ->select($select)
            ->join('services s', 's.id = appointments.service_id', 'left')
            ->join('users st', 'st.id = appointments.stylist_id', 'left')
            ->join('transactions t', '(t.visit_id = appointments.visit_id OR t.appointment_id = appointments.id)', 'left')
            ->where('appointments.status', 'pending_payment')
            ->where('appointments.appointment_date >=', date('Y-m-d'))
            ->orderBy('appointments.appointment_date', 'ASC')
            ->get()
            ->getResultArray();

        $recent = $this->customerAppointments($customerId)
            ->select($select)
            ->join('services s', 's.id = appointments.service_id', 'left')
            ->join('users st', 'st.id = appointments.stylist_id', 'left')
            ->join('transactions t', '(t.visit_id = appointments.visit_id OR t.appointment_id = appointments.id)', 'left')
            ->orderBy('appointments.appointment_date', 'DESC')
            ->orderBy('appointments.start_time', 'DESC')
            ->limit(6) // one extra; the upcoming appointment is removed below
            ->get()
            ->getResultArray();

        $recent = array_slice(array_filter(
            $recent,
            static fn (array $row): bool => ! $upcoming || (int) $row['id'] !== (int) $upcoming['id']
        ), 0, 5);

        $dueTotal = array_sum(array_map(
            static fn (array $row): float => (int) ($row['id'] ?? 0) === (int) ($row['transaction_appointment_id'] ?? 0)
                ? (float) ($row['deposit_amount'] ?? 0)
                : 0.0,
            $due
        ));

        [$studioDays, $studioHours] = $this->studioHours();

        return view('customer/dashboard', [
            'title' => 'Dashboard',
            'upcoming' => $upcoming,
            'due' => $due,
            'dueTotal' => $dueTotal,
            'recent' => $recent,
            'studioDays' => $studioDays,
            'studioHours' => $studioHours,
        ]);
    }

    private function staffDashboard(): string
    {
        $today = date('Y-m-d');

        $todayCount = $this->staffAppointments()
            ->where('appointment_date', $today)
            ->countAllResults();

        $confirmed = $this->staffAppointments()
            ->where('appointment_date', $today)
            ->where('status', 'confirmed')
            ->countAllResults();

        $pending = $this->staffAppointments()
            ->where('appointment_date', $today)
            ->where('status', 'pending_payment')
            ->countAllResults();

        $depositRow = $this->staffAppointments()
            ->selectSum('transactions.deposit_amount', 'total')
            ->join('transactions', 'transactions.appointment_id = appointments.id', 'left')
            ->where('appointment_date', $today)
            ->whereIn('transactions.payment_status', ['deposit_paid', 'fully_paid'])
            ->get()
            ->getRowArray();

        $schedule = $this->staffAppointments()
            ->select('appointments.*, s.name AS service_name, cu.first_name AS customer_first, cu.last_name AS customer_last, st.first_name AS stylist_first, st.last_name AS stylist_last, t.payment_status, t.deposit_amount')
            ->join('services s', 's.id = appointments.service_id', 'left')
            ->join('users cu', 'cu.id = appointments.customer_id', 'left')
            ->join('users st', 'st.id = appointments.stylist_id', 'left')
            ->join('transactions t', '(t.visit_id = appointments.visit_id OR t.appointment_id = appointments.id)', 'left')
            ->where('appointment_date', $today)
            ->orderBy('start_time', 'ASC')
            ->limit(6)
            ->get()
            ->getResultArray();

        $topServices = $this->staffAppointments()
            ->select('s.name, s.price, COUNT(appointments.id) AS bookings')
            ->join('services s', 's.id = appointments.service_id', 'left')
            ->groupBy('appointments.service_id, s.name, s.price')
            ->orderBy('bookings', 'DESC')
            ->limit(5)
            ->get()
            ->getResultArray();

        $pendingApplications = session('role') === 'superadmin'
            ? db_connect()->table('staff_applications sa')
                ->select('sa.*, u.first_name, u.last_name, u.email, u.phone')
                ->join('users u', 'u.id = sa.user_id')
                ->where('sa.status', 'pending_approval')
                ->orderBy('sa.created_at', 'ASC')
                ->get()
                ->getResultArray()
            : [];

        return view('dashboard', [
            'title' => 'Dashboard',
            'todayCount' => $todayCount,
            'confirmed' => $confirmed,
            'pending' => $pending,
            'deposits' => (float) ($depositRow['total'] ?? 0),
            'schedule' => $schedule,
            'topServices' => $topServices,
            'pendingApplications' => $pendingApplications,
        ]);
    }

    private function customerAppointments(int $customerId)
    {
        return db_connect()->table('appointments')->where('appointments.customer_id', $customerId);
    }

    /**
     * Public opening hours derived from active stylists' schedules, so the
     * dashboard note cannot drift from what the admin maintains.
     *
     * @return array{0: string, 1: string}
     */
    private function studioHours(): array
    {
        $rows = db_connect()->table('stylist_schedules sc')
            ->select('sc.day_of_week, MIN(sc.start_time) AS opens, MAX(sc.end_time) AS closes')
            ->join('users u', 'u.id = sc.stylist_id')
            ->where('u.is_active', 1)
            ->where('u.role', 'stylist')
            ->where('sc.is_working_day', 1)
            ->groupBy('sc.day_of_week')
            ->get()
            ->getResultArray();

        if ($rows === []) {
            return ['By appointment', ''];
        }

        $names = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 0 => 'Sun'];
        $working = [];
        $opens = null;
        $closes = null;

        foreach ($rows as $row) {
            $working[(int) $row['day_of_week']] = $names[(int) $row['day_of_week']];
            $opens = $opens === null ? $row['opens'] : min($opens, $row['opens']);
            $closes = $closes === null ? $row['closes'] : max($closes, $row['closes']);
        }

        $sequence = [1, 2, 3, 4, 5, 6, 0];
        $orderedIds = array_values(array_filter($sequence, static fn (int $day): bool => isset($working[$day])));
        $ordered = array_map(static fn (int $day): string => $working[$day], $orderedIds);
        $contiguous = count($orderedIds) === 7
            || ($orderedIds !== [] && array_search($orderedIds[count($orderedIds) - 1], $sequence, true) - array_search($orderedIds[0], $sequence, true) + 1 === count($orderedIds));

        if (count($orderedIds) === 7) {
            $days = 'Every day';
        } elseif ($contiguous && count($orderedIds) > 2) {
            $days = $ordered[0] . ' – ' . $ordered[count($ordered) - 1];
        } else {
            $days = implode(', ', $ordered);
        }
        $hours = substr((string) $opens, 0, 5) . ' – ' . substr((string) $closes, 0, 5);

        return [$days, $hours];
    }

    private function staffAppointments()
    {
        $builder = db_connect()->table('appointments');

        if (session('role') === 'stylist') {
            $builder->where('appointments.stylist_id', session('user_id'));
        }

        return $builder;
    }
}

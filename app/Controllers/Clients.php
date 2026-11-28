<?php

namespace App\Controllers;

class Clients extends BaseController
{
    public function index(): string
    {
        $db = db_connect();
        $builder = $db->table('users')
            ->where('role', 'customer')
            ->orderBy('first_name', 'ASC')
            ->orderBy('last_name', 'ASC');
        $perPage = 24;
        $total = $builder->countAllResults(false);
        $pageCount = max(1, (int) ceil($total / $perPage));
        $page = min(max(1, (int) ($this->request->getGet('page') ?? 1)), $pageCount);
        $customers = $builder->get($perPage, ($page - 1) * $perPage)->getResultArray();
        $pager = service('pager');
        $pager->makeLinks($page, $perPage, $total);

        $customerIds = array_map(static fn (array $customer): int => (int) $customer['id'], $customers);

        $appointments = $customerIds === [] ? [] : $db->table('appointments')
            ->select('appointments.id, appointments.customer_id, appointments.appointment_date, appointments.start_time, appointments.status, s.name AS service_name, st.first_name AS stylist_first, st.last_name AS stylist_last')
            ->join('services s', 's.id = appointments.service_id', 'left')
            ->join('users st', 'st.id = appointments.stylist_id', 'left')
            ->whereIn('appointments.customer_id', $customerIds)
            ->orderBy('appointments.appointment_date', 'ASC')
            ->orderBy('appointments.start_time', 'ASC')
            ->get()
            ->getResultArray();

        $bookings = [];
        foreach ($appointments as $appointment) {
            $bookings[(int) $appointment['customer_id']][] = $appointment;
        }

        $today = date('Y-m-d');
        $planning = ['pending_payment', 'confirmed', 'in_progress'];
        $summaries = [];

        foreach ($customers as $customer) {
            $rows = $bookings[(int) $customer['id']] ?? [];
            $next = null;
            $last = null;

            foreach ($rows as $row) {
                if ($next === null && $row['appointment_date'] >= $today && in_array($row['status'], $planning, true)) {
                    $next = $row;
                }

                if ($row['appointment_date'] <= $today && $row['status'] === 'completed') {
                    $last = $row;
                }
            }

            $summaries[(int) $customer['id']] = [
                'count' => count($rows),
                'next' => $next,
                'last' => $last,
            ];
        }

        return view('clients/index', [
            'title' => 'Clients',
            'customers' => $customers,
            'bookings' => $bookings,
            'summaries' => $summaries,
            'pager' => $pager,
        ]);
    }
}

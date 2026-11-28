<?php

namespace App\Controllers;

use App\Models\ServiceModel;
use App\Models\UserModel;
use App\Services\AuditService;
use RuntimeException;
use Throwable;

class Staff extends BaseController
{
    private const WEEKDAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 0 => 'Sun'];
    private const PLANNING_STATUSES = ['pending_payment', 'confirmed', 'in_progress', 'completed', 'no_show'];

    public function index(): string
    {
        $db = db_connect();
        $query = $db->table('users')
            ->where('role', 'stylist');

        if (! $this->canManage()) {
            $query->where('is_active', 1);
        }

        $staff = $query
            ->orderBy('is_active', 'DESC')
            ->orderBy('first_name', 'ASC')
            ->orderBy('last_name', 'ASC')
            ->get()
            ->getResultArray();

        $skills = $db->table('stylist_skills ss')
            ->select('ss.stylist_id, s.name')
            ->join('services s', 's.id = ss.service_id')
            ->orderBy('s.name', 'ASC')
            ->get()
            ->getResultArray();

        $skillMap = [];
        foreach ($skills as $skill) {
            $skillMap[(int) $skill['stylist_id']][] = $skill['name'];
        }

        $schedules = $db->table('stylist_schedules')
            ->select('stylist_id, day_of_week, start_time, end_time, is_working_day')
            ->orderBy('day_of_week', 'ASC')
            ->get()
            ->getResultArray();

        $scheduleMap = [];
        foreach ($schedules as $schedule) {
            $scheduleMap[(int) $schedule['stylist_id']][(int) $schedule['day_of_week']] = $schedule;
        }

        $todayRows = $db->table('appointments')
            ->select('stylist_id, COUNT(*) AS total')
            ->where('appointment_date', date('Y-m-d'))
            ->whereIn('status', self::PLANNING_STATUSES)
            ->groupBy('stylist_id')
            ->get()
            ->getResultArray();

        $todayMap = array_map('intval', array_column($todayRows, 'total', 'stylist_id'));

        return view('staff/index', [
            'title' => 'Staff',
            'staff' => $staff,
            'skillMap' => $skillMap,
            'scheduleMap' => $scheduleMap,
            'todayMap' => $todayMap,
            'weekdays' => self::WEEKDAYS,
            'canManage' => $this->canManage(),
        ]);
    }

    public function availability(): string
    {
        $requested = (string) ($this->request->getGet('date') ?? '');
        $date = $this->isValidDate($requested) ? $requested : date('Y-m-d');
        $monthStart = date('Y-m-01', strtotime($date));
        $weekday = (int) date('w', strtotime($date));

        $gridStart = date('Y-m-d', strtotime($monthStart . ' -' . $weekday . ' days'));
        $gridEnd = date('Y-m-d', strtotime($gridStart . ' +41 days'));

        $db = db_connect();

        $stylists = $db->table('users')
            ->select('id, first_name, last_name, is_active')
            ->where('role', 'stylist')
            ->where('is_active', 1)
            ->orderBy('first_name', 'ASC')
            ->orderBy('last_name', 'ASC')
            ->get()
            ->getResultArray();

        $schedules = $db->table('stylist_schedules')
            ->select('stylist_id, day_of_week, start_time, end_time, is_working_day')
            ->whereIn('stylist_id', array_column($stylists, 'id') ?: [0])
            ->get()
            ->getResultArray();

        $scheduleMap = [];
        foreach ($schedules as $schedule) {
            $scheduleMap[(int) $schedule['stylist_id']][(int) $schedule['day_of_week']] = $schedule;
        }

        $leaveRows = $db->table('time_off_requests')
            ->select('stylist_id, start_date, end_date')
            ->where('status', 'approved')
            ->where('start_date <=', $gridEnd)
            ->where('end_date >=', $gridStart)
            ->get()
            ->getResultArray();

        $leaveMap = [];
        foreach ($leaveRows as $leave) {
            $leaveMap[(int) $leave['stylist_id']][] = $leave;
        }

        $appointmentRows = $db->table('appointments')
            ->select('appointments.id, appointments.appointment_date, appointments.start_time, appointments.end_time, appointments.status, appointments.stylist_id, s.name AS service_name, c.first_name AS customer_first, c.last_name AS customer_last')
            ->join('services s', 's.id = appointments.service_id', 'left')
            ->join('users c', 'c.id = appointments.customer_id', 'left')
            ->where('appointments.appointment_date >=', $gridStart)
            ->where('appointments.appointment_date <=', $gridEnd)
            ->whereIn('appointments.status', self::PLANNING_STATUSES)
            ->orderBy('appointments.start_time', 'ASC')
            ->get()
            ->getResultArray();

        $appointmentsByDate = [];
        $appointmentsByStylist = [];
        foreach ($appointmentRows as $appointment) {
            $appointmentsByDate[$appointment['appointment_date']][] = $appointment;
            $appointmentsByStylist[$appointment['appointment_date']][(int) $appointment['stylist_id']][] = $appointment;
        }

        $monthDays = [];
        $selectedWorking = [];

        for ($offset = 0; $offset < 42; $offset++) {
            $day = date('Y-m-d', strtotime($gridStart . ' +' . $offset . ' days'));
            $dayWeekday = (int) date('w', strtotime($day));
            $working = 0;

            foreach ($stylists as $stylist) {
                $schedule = $scheduleMap[(int) $stylist['id']][$dayWeekday] ?? null;

                if ($schedule && (int) $schedule['is_working_day'] === 1 && ! $this->isOnLeave($day, $leaveMap[(int) $stylist['id']] ?? [])) {
                    $working++;
                }
            }

            $monthDays[] = [
                'date' => $day,
                'day' => (int) date('j', strtotime($day)),
                'in_month' => str_starts_with($day, substr($monthStart, 0, 7)),
                'is_today' => $day === date('Y-m-d'),
                'is_selected' => $day === $date,
                'appointments' => count($appointmentsByDate[$day] ?? []),
                'staff' => $working,
            ];

            if ($day === $date) {
                $selectedWorking = ['weekday' => $dayWeekday, 'working' => $working];
            }
        }

        $selectedWeekday = $selectedWorking['weekday'] ?? (int) date('w', strtotime($date));
        $dayStaff = [];
        $offStaff = [];

        foreach ($stylists as $stylist) {
            $stylistId = (int) $stylist['id'];
            $schedule = $scheduleMap[$stylistId][$selectedWeekday] ?? null;
            $onLeave = $this->isOnLeave($date, $leaveMap[$stylistId] ?? []);
            $working = $schedule && (int) $schedule['is_working_day'] === 1 && ! $onLeave;
            $bookings = $appointmentsByStylist[$date][$stylistId] ?? [];

            $entry = [
                'id' => $stylistId,
                'name' => $stylist['first_name'] . ' ' . $stylist['last_name'],
                'initials' => strtoupper(substr($stylist['first_name'], 0, 1) . substr($stylist['last_name'], 0, 1)),
                'working' => $working,
                'on_leave' => $onLeave,
                'start_time' => $schedule['start_time'] ?? null,
                'end_time' => $schedule['end_time'] ?? null,
                'appointments' => $bookings,
            ];

            if ($working || $bookings !== []) {
                $dayStaff[] = $entry;
            } else {
                $offStaff[] = $entry;
            }
        }

        usort($dayStaff, static function (array $a, array $b): int {
            if ($a['working'] !== $b['working']) {
                return $a['working'] ? -1 : 1;
            }

            return strcmp($a['name'], $b['name']);
        });

        return view('staff/availability', [
            'title' => 'Staff availability',
            'date' => $date,
            'monthLabel' => date('F Y', strtotime($monthStart)),
            'monthDays' => $monthDays,
            'prevDate' => date('Y-m-01', strtotime($monthStart . ' -1 month')),
            'nextDate' => date('Y-m-01', strtotime($monthStart . ' +1 month')),
            'dayStaff' => $dayStaff,
            'offStaff' => $offStaff,
            'weekdays' => self::WEEKDAYS,
            'dayAppointments' => count($appointmentsByDate[$date] ?? []),
            'dayWorkingCount' => $selectedWorking['working'] ?? 0,
            'dayOffCount' => count($offStaff),
            'canManage' => $this->canManage(),
        ]);
    }

    public function create()
    {
        return view('staff/form', [
            'title' => 'Add staff',
            'member' => null,
            'services' => (new ServiceModel())->where('is_active', 1)->orderBy('name', 'ASC')->findAll(),
            'selectedServices' => [],
            'selectedDays' => [1, 2, 3, 4, 5, 6],
            'shiftStart' => '10:00',
            'shiftEnd' => '19:00',
        ]);
    }

    public function edit($id = null)
    {
        $member = (new UserModel())->where('id', (int) $id)->where('role', 'stylist')->first();

        if (! $member) {
            return redirect()->to('/staff')->with('error', 'Staff member not found.');
        }

        $db = db_connect();
        $schedules = $db->table('stylist_schedules')
            ->where('stylist_id', (int) $member['id'])
            ->where('is_working_day', 1)
            ->orderBy('day_of_week', 'ASC')
            ->get()
            ->getResultArray();

        $skills = $db->table('stylist_skills')
            ->select('service_id')
            ->where('stylist_id', (int) $member['id'])
            ->get()
            ->getResultArray();

        $firstShift = $schedules[0] ?? null;

        return view('staff/form', [
            'title' => 'Edit staff',
            'member' => $member,
            'services' => (new ServiceModel())->where('is_active', 1)->orderBy('name', 'ASC')->findAll(),
            'selectedServices' => array_map('intval', array_column($skills, 'service_id')),
            'selectedDays' => array_map(static fn (array $row): int => (int) $row['day_of_week'], $schedules),
            'shiftStart' => substr($firstShift['start_time'] ?? '10:00', 0, 5),
            'shiftEnd' => substr($firstShift['end_time'] ?? '19:00', 0, 5),
        ]);
    }

    public function store()
    {
        $valid = $this->validate([
            'first_name' => [
                'label' => 'First name',
                'rules' => 'required|max_length[100]',
                'errors' => ['required' => 'Enter a first name.', 'max_length' => 'Keep the first name under 100 characters.'],
            ],
            'last_name' => [
                'label' => 'Last name',
                'rules' => 'required|max_length[100]',
                'errors' => ['required' => 'Enter a last name.', 'max_length' => 'Keep the last name under 100 characters.'],
            ],
            'email' => [
                'label' => 'Email address',
                'rules' => 'required|valid_email|is_unique[users.email]',
                'errors' => [
                    'required' => 'Enter an email address.',
                    'valid_email' => 'Enter a valid email address.',
                    'is_unique' => 'An account with this email already exists.',
                ],
            ],
            'phone' => [
                'label' => 'Mobile number',
                'rules' => 'required|max_length[30]',
                'errors' => ['required' => 'Enter a mobile number.', 'max_length' => 'Keep the mobile number under 30 characters.'],
            ],
            'password' => [
                'label' => 'Password',
                'rules' => 'required|min_length[8]',
                'errors' => ['required' => 'Set a temporary password.', 'min_length' => 'Use at least 8 characters.'],
            ],
            'password_confirm' => [
                'label' => 'Password confirmation',
                'rules' => 'required|matches[password]',
                'errors' => ['required' => 'Confirm the password.', 'matches' => 'Passwords do not match.'],
            ],
        ]);

        $errors = $valid ? [] : $this->validator->getErrors();
        [$serviceIds, $days, $shiftStart, $shiftEnd, $inputErrors] = $this->validateAssignments();
        $errors += $inputErrors;

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $userId = (int) (new UserModel())->insert([
                'first_name' => trim((string) $this->request->getPost('first_name')),
                'last_name' => trim((string) $this->request->getPost('last_name')),
                'email' => trim((string) $this->request->getPost('email')),
                'phone' => trim((string) $this->request->getPost('phone')),
                'password_hash' => password_hash((string) $this->request->getPost('password'), PASSWORD_DEFAULT),
                'role' => 'stylist',
                'is_active' => 1,
                'email_verified_at' => date('Y-m-d H:i:s'),
            ], true);

            if ($userId < 1) {
                throw new RuntimeException('Staff insert failed.');
            }

            $this->replaceAssignments($db, $userId, $serviceIds, $days, $shiftStart, $shiftEnd);

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Staff creation failed: {msg}', ['msg' => $e->getMessage()]);

            return redirect()->back()->withInput()->with('error', 'Could not add the staff member.');
        }

        (new AuditService())->record('staff.created', (int) session('user_id'), 'user', $userId, [
            'email' => trim((string) $this->request->getPost('email')),
            'services' => $serviceIds,
            'days' => $days,
        ]);

        return redirect()->to('/staff')->with('success', 'Staff member added.');
    }

    public function update($id = null)
    {
        $model = new UserModel();
        $member = $model->where('id', (int) $id)->where('role', 'stylist')->first();

        if (! $member) {
            return redirect()->to('/staff')->with('error', 'Staff member not found.');
        }

        $password = (string) $this->request->getPost('password');
        $passwordRules = $password === ''
            ? 'permit_empty|min_length[8]'
            : 'min_length[8]';

        $valid = $this->validate([
            'first_name' => [
                'label' => 'First name',
                'rules' => 'required|max_length[100]',
                'errors' => ['required' => 'Enter a first name.', 'max_length' => 'Keep the first name under 100 characters.'],
            ],
            'last_name' => [
                'label' => 'Last name',
                'rules' => 'required|max_length[100]',
                'errors' => ['required' => 'Enter a last name.', 'max_length' => 'Keep the last name under 100 characters.'],
            ],
            'email' => [
                'label' => 'Email address',
                'rules' => 'required|valid_email|is_unique[users.email,id,' . (int) $member['id'] . ']',
                'errors' => [
                    'required' => 'Enter an email address.',
                    'valid_email' => 'Enter a valid email address.',
                    'is_unique' => 'An account with this email already exists.',
                ],
            ],
            'phone' => [
                'label' => 'Mobile number',
                'rules' => 'required|max_length[30]',
                'errors' => ['required' => 'Enter a mobile number.', 'max_length' => 'Keep the mobile number under 30 characters.'],
            ],
            'password' => [
                'label' => 'Password',
                'rules' => $passwordRules,
                'errors' => ['min_length' => 'Use at least 8 characters.'],
            ],
            'password_confirm' => [
                'label' => 'Password confirmation',
                'rules' => $password === '' ? 'permit_empty' : 'required|matches[password]',
                'errors' => ['required' => 'Confirm the password.', 'matches' => 'Passwords do not match.'],
            ],
        ]);

        $errors = $valid ? [] : $this->validator->getErrors();
        [$serviceIds, $days, $shiftStart, $shiftEnd, $inputErrors] = $this->validateAssignments();
        $errors += $inputErrors;

        if ($errors !== []) {
            return redirect()->back()->withInput()->with('errors', $errors);
        }

        $update = [
            'first_name' => trim((string) $this->request->getPost('first_name')),
            'last_name' => trim((string) $this->request->getPost('last_name')),
            'email' => trim((string) $this->request->getPost('email')),
            'phone' => trim((string) $this->request->getPost('phone')),
            'is_active' => $this->request->getPost('is_active') === '1' ? 1 : 0,
        ];

        if ($password !== '') {
            $update['password_hash'] = password_hash($password, PASSWORD_DEFAULT);
        }

        $db = db_connect();
        $db->transBegin();

        try {
            $model->update((int) $member['id'], $update);
            $this->replaceAssignments($db, (int) $member['id'], $serviceIds, $days, $shiftStart, $shiftEnd);
            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Staff update failed: {msg}', ['msg' => $e->getMessage()]);

            return redirect()->back()->withInput()->with('error', 'Could not update the staff member.');
        }

        (new AuditService())->record('staff.updated', (int) session('user_id'), 'user', (int) $member['id'], [
            'email' => $update['email'],
            'services' => $serviceIds,
            'days' => $days,
            'shift_start' => $shiftStart,
            'shift_end' => $shiftEnd,
            'password_reset' => $password !== '',
        ]);

        return redirect()->to('/staff')->with('success', 'Staff member updated.');
    }

    public function delete($id = null)
    {
        $model = new UserModel();
        $member = $model->where('id', (int) $id)->where('role', 'stylist')->first();

        if (! $member) {
            return redirect()->to('/staff')->with('error', 'Staff member not found.');
        }

        $hasHistory = db_connect()->table('appointments')
            ->where('stylist_id', (int) $member['id'])
            ->countAllResults() > 0;

        if ($hasHistory) {
            return redirect()->to('/staff')->with(
                'error',
                'This stylist has appointment history and cannot be deleted. Deactivate the account instead so past records stay intact.'
            );
        }

        try {
            $model->delete((int) $member['id']);
        } catch (Throwable $e) {
            log_message('error', 'Staff deletion failed: {msg}', ['msg' => $e->getMessage()]);

            return redirect()->to('/staff')->with('error', 'Could not delete the staff member. Deactivate the account instead.');
        }

        (new AuditService())->record('staff.deleted', (int) session('user_id'), 'user', (int) $member['id'], [
            'email' => $member['email'],
        ]);

        return redirect()->to('/staff')->with('success', 'Staff member deleted.');
    }

    public function toggle($id = null)
    {
        $model = new UserModel();
        $member = $model->where('id', (int) $id)->where('role', 'stylist')->first();

        if (! $member) {
            return redirect()->to('/staff')->with('error', 'Staff member not found.');
        }

        $active = ! (int) $member['is_active'];
        $model->update((int) $member['id'], ['is_active' => $active ? 1 : 0]);

        (new AuditService())->record(
            $active ? 'staff.reactivated' : 'staff.deactivated',
            (int) session('user_id'),
            'user',
            (int) $member['id'],
            ['email' => $member['email']]
        );

        return redirect()->to('/staff')->with(
            'success',
            $active
                ? 'Staff member can take bookings again.'
                : 'Staff member removed from booking and sign-in. Existing appointments are unchanged.'
        );
    }

    public function unavailability(): string
    {
        $db = db_connect();

        $stylists = $db->table('users')
            ->select('id, first_name, last_name, is_active')
            ->where('role', 'stylist')
            ->orderBy('is_active', 'DESC')
            ->orderBy('first_name', 'ASC')
            ->get()
            ->getResultArray();

        $blocks = $db->table('stylist_blocks sb')
            ->select('sb.*, u.first_name, u.last_name')
            ->join('users u', 'u.id = sb.stylist_id')
            ->where('sb.block_date >=', date('Y-m-d'))
            ->orderBy('sb.block_date', 'ASC')
            ->orderBy('sb.start_time', 'ASC')
            ->get()
            ->getResultArray();

        $conflicts = [];

        if ($blocks !== []) {
            $rows = $db->table('appointments a')
                ->select('a.id, a.appointment_date, a.start_time, a.end_time, a.status, a.stylist_id, s.name AS service_name, c.first_name AS customer_first, c.last_name AS customer_last, sb.id AS block_id, sb.start_time AS block_start, sb.end_time AS block_end')
                ->join('stylist_blocks sb', 'sb.stylist_id = a.stylist_id AND sb.block_date = a.appointment_date')
                ->join('services s', 's.id = a.service_id', 'left')
                ->join('users c', 'c.id = a.customer_id', 'left')
                ->whereIn('sb.id', array_map('intval', array_column($blocks, 'id')))
                ->whereIn('a.status', ['pending_payment', 'confirmed'])
                ->where('a.start_time < sb.end_time')
                ->where('a.end_time > sb.start_time')
                ->orderBy('a.appointment_date', 'ASC')
                ->orderBy('a.start_time', 'ASC')
                ->get()
                ->getResultArray();

            foreach ($rows as $row) {
                $conflicts[] = $row;
            }
        }

        return view('staff/unavailability', [
            'title' => 'Stylist unavailability',
            'stylists' => $stylists,
            'blocks' => $blocks,
            'conflicts' => $conflicts,
            'canManage' => $this->canManage(),
        ]);
    }

    public function saveUnavailability()
    {
        if (! $this->canManage()) {
            return redirect()->to('/staff/unavailability')->with('error', 'You cannot change staff availability.');
        }

        $stylistId = (int) $this->request->getPost('stylist_id');
        $date = (string) $this->request->getPost('block_date');
        $start = $this->normalizeTime((string) $this->request->getPost('start_time'));
        $end = $this->normalizeTime((string) $this->request->getPost('end_time'));

        if (! $this->isValidDate($date) || $date < date('Y-m-d')) {
            return redirect()->back()->withInput()->with('error', 'Choose today or a future date.');
        }

        if ($start === null || $end === null || $start >= $end) {
            return redirect()->back()->withInput()->with('error', 'Choose a valid time range.');
        }

        $db = db_connect();
        $stylist = $db->table('users')->where('id', $stylistId)->where('role', 'stylist')->get()->getRowArray();

        if (! $stylist) {
            return redirect()->back()->withInput()->with('error', 'Choose a stylist.');
        }

        $db->table('stylist_blocks')->insert([
            'stylist_id' => $stylistId,
            'block_date' => $date,
            'start_time' => $start,
            'end_time' => $end,
            'reason' => mb_substr(trim((string) $this->request->getPost('reason')), 0, 255) ?: null,
            'created_by' => (int) session('user_id'),
            'created_at' => date('Y-m-d H:i:s'),
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        $id = (int) $db->insertID();

        (new AuditService())->record('stylist.unavailable', (int) session('user_id'), 'stylist_block', $id, [
            'stylist_id' => $stylistId,
            'date' => $date,
            'start' => $start,
            'end' => $end,
        ]);

        $affected = $db->table('appointments')
            ->where('stylist_id', $stylistId)
            ->where('appointment_date', $date)
            ->whereIn('status', ['pending_payment', 'confirmed'])
            ->where('start_time <', $end)
            ->where('end_time >', $start)
            ->countAllResults();

        return redirect()->to('/staff/unavailability')->with(
            'success',
            $affected > 0
                ? 'Unavailability saved. ' . $affected . ' upcoming booking' . ($affected === 1 ? '' : 's') . ' overlap this block — reassign them below.'
                : 'Unavailability saved.'
        );
    }

    public function deleteUnavailability($id = null)
    {
        if (! $this->canManage()) {
            return redirect()->to('/staff/unavailability')->with('error', 'You cannot change staff availability.');
        }

        $block = db_connect()->table('stylist_blocks')->where('id', (int) $id)->get()->getRowArray();

        if ($block) {
            db_connect()->table('stylist_blocks')->where('id', (int) $id)->delete();
            (new AuditService())->record('stylist.available', (int) session('user_id'), 'stylist_block', (int) $id, [
                'stylist_id' => (int) $block['stylist_id'],
                'date' => $block['block_date'],
            ]);
        }

        return redirect()->to('/staff/unavailability')->with('success', 'Unavailability removed.');
    }

    public function approveApplication($id = null)
    {
        return $this->reviewApplication((int) $id, true);
    }

    public function rejectApplication($id = null)
    {
        return $this->reviewApplication((int) $id, false);
    }

    private function reviewApplication(int $id, bool $approve)
    {
        if (session('role') !== 'superadmin') {
            return redirect()->to('/dashboard')->with('error', 'Only the owner can review staff applications.');
        }

        $db = db_connect();
        $application = $db->table('staff_applications')
            ->where('id', $id)
            ->where('status', 'pending_approval')
            ->get()
            ->getRowArray();

        if (! $application) {
            return redirect()->to('/dashboard')->with('error', 'That staff application is not waiting for review.');
        }

        $user = (new UserModel())->find((int) $application['user_id']);

        if (! $user) {
            return redirect()->to('/dashboard')->with('error', 'The applicant account no longer exists.');
        }

        $status = $approve ? 'approved' : 'rejected';
        $now = date('Y-m-d H:i:s');

        $db->transBegin();

        try {
            $db->table('staff_applications')->where('id', $id)->update([
                'status' => $status,
                'reviewed_by' => (int) session('user_id'),
                'reviewed_at' => $now,
                'updated_at' => $now,
            ]);

            $db->table('users')->where('id', (int) $user['id'])->update([
                'role' => (string) $application['requested_role'],
                'is_active' => $approve ? 1 : 0,
                'email_verified_at' => $user['email_verified_at'] ?: $now,
                'updated_at' => $now,
            ]);

            $db->transCommit();
        } catch (Throwable $e) {
            $db->transRollback();
            log_message('error', 'Staff application review failed: {msg}', ['msg' => $e->getMessage()]);

            return redirect()->to('/dashboard')->with('error', 'Could not review the staff application.');
        }

        (new AuditService())->record(
            $approve ? 'staff.application_approved' : 'staff.application_rejected',
            (int) session('user_id'),
            'user',
            (int) $user['id'],
            ['role' => $application['requested_role'], 'application_id' => $id]
        );

        return redirect()->to('/dashboard')->with(
            'success',
            $approve
                ? 'Staff account approved. The staff member can now sign in.'
                : 'Staff application rejected. The account cannot sign in.'
        );
    }

    private function canManage(): bool
    {
        return in_array(session('role'), ['superadmin', 'manager'], true);
    }

    /**
     * @return array{0: list<int>, 1: list<int>, 2: string|null, 3: string|null, 4: array<string, string>}
     */
    private function validateAssignments(): array
    {
        $errors = [];

        $serviceIds = array_values(array_filter(array_unique(array_map(
            'intval',
            (array) $this->request->getPost('services')
        ))));

        $activeServices = $serviceIds === []
            ? []
            : (new ServiceModel())->where('is_active', 1)->whereIn('id', $serviceIds)->findAll();

        if ($serviceIds === [] || count($activeServices) !== count($serviceIds)) {
            $errors['services'] = 'Choose at least one active service.';
        }

        $days = array_values(array_intersect(
            [0, 1, 2, 3, 4, 5, 6],
            array_map('intval', (array) $this->request->getPost('days'))
        ));

        if ($days === []) {
            $errors['days'] = 'Choose at least one working day.';
        }

        $shiftStart = $this->normalizeTime((string) $this->request->getPost('shift_start'));
        $shiftEnd = $this->normalizeTime((string) $this->request->getPost('shift_end'));

        if ($shiftStart === null || $shiftEnd === null || $shiftStart >= $shiftEnd) {
            $errors['shift'] = 'Choose a valid shift where the end time is after the start time.';
        }

        return [$serviceIds, $days, $shiftStart, $shiftEnd, $errors];
    }

    private function replaceAssignments($db, int $userId, array $serviceIds, array $days, ?string $shiftStart, ?string $shiftEnd): void
    {
        $db->table('stylist_skills')->where('stylist_id', $userId)->delete();
        $db->table('stylist_schedules')->where('stylist_id', $userId)->delete();

        $db->table('stylist_skills')->insertBatch(array_map(
            static fn (int $serviceId): array => ['stylist_id' => $userId, 'service_id' => $serviceId],
            $serviceIds
        ));

        $db->table('stylist_schedules')->insertBatch(array_map(
            static fn (int $day): array => [
                'stylist_id' => $userId,
                'day_of_week' => $day,
                'start_time' => $shiftStart,
                'end_time' => $shiftEnd,
                'is_working_day' => 1,
            ],
            $days
        ));
    }

    /**
     * @param list<array<string, mixed>> $leaves
     */
    private function isOnLeave(string $date, array $leaves): bool
    {
        foreach ($leaves as $leave) {
            if ($date >= $leave['start_date'] && $date <= $leave['end_date']) {
                return true;
            }
        }

        return false;
    }

    private function isValidDate(string $date): bool
    {
        $parsed = \DateTime::createFromFormat('Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function normalizeTime(string $time): ?string
    {
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/', $time)) {
            return null;
        }

        return substr($time, 0, 5) . ':00';
    }
}

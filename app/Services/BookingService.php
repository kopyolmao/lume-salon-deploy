<?php

namespace App\Services;

use App\Models\ServiceModel;
use RuntimeException;

class BookingService
{
    public const SLOT_MINUTES = 15;
    public const DATE_WINDOW_DAYS = 183; // six months of month tabs; batch if this grows to a year.

    private const ACTIVE_STATUSES = ['pending_payment', 'confirmed', 'in_progress'];
    private const DEPOSIT_PERCENTAGE = 20.00;

    protected $db;

    protected ServiceModel $services;

    public function __construct()
    {
        $this->db = db_connect();
        $this->services = new ServiceModel();
    }

    /**
     * One appointment owned by the customer, or null. Every customer-facing
     * lookup goes through here so an id in the URL cannot leak another record.
     *
     * @return array<string, mixed>|null
     */
    public function findOwned(int $appointmentId, int $customerId): ?array
    {
        $row = $this->db->table('appointments')
            ->select('appointments.*, visits.reference_number AS visit_reference, visits.id AS visit_id, s.name AS service_name, s.duration_minutes, s.price, st.first_name AS stylist_first, st.last_name AS stylist_last, t.id AS transaction_id, t.appointment_id AS transaction_appointment_id, t.total_amount, t.deposit_percentage, t.deposit_amount, t.remaining_balance, t.payment_status, t.paid_at, t.payment_method, t.paymongo_checkout_session_id')
            ->join('services s', 's.id = appointments.service_id', 'left')
            ->join('users st', 'st.id = appointments.stylist_id', 'left')
            ->join('visits', 'visits.id = appointments.visit_id', 'left')
            ->join('transactions t', '(t.visit_id = appointments.visit_id OR t.appointment_id = appointments.id)', 'left')
            ->where('appointments.id', $appointmentId)
            ->where('appointments.customer_id', $customerId)
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Stylists who can take the whole service at that exact minute,
     * in name order. First entry is the one booking will assign.
     *
     * @return list<array{stylist_id: int, stylist_name: string}>
     */
    public function availableStylists(int $serviceId, string $date, string $startTime): array
    {
        $service = $this->serviceForBooking($serviceId, $date);

        if ($service === null || ! preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $startTime)) {
            return [];
        }

        $start = $this->toMinutes($startTime);

        if ($start + (int) $service['duration_minutes'] > 24 * 60) {
            return [];
        }

        if ($date === date('Y-m-d') && $start < (int) date('G') * 60 + (int) date('i')) {
            return [];
        }

        $stylists = $this->getCandidateStylists($serviceId, $date);

        if ($stylists === []) {
            return [];
        }

        $appointments = $this->getActiveAppointments(array_column($stylists, 'stylist_id'), $date);
        $blocks = $this->getBlocksForDate(array_column($stylists, 'stylist_id'), $date);

        return $this->freeStylists($stylists, $appointments, $blocks, $start, (int) $service['duration_minutes']);
    }

    /**
     * The next six months, each flagged with whether any start time is free.
     *
     * @return list<array{date: string, weekday: string, day: string, month: string, available: bool}>
     */
    public function dateOptions(int $serviceId, ?int $stylistId = null, ?int $excludeAppointmentId = null): array
    {
        $service = $this->services->find($serviceId);

        if (! $service || ! (int) $service['is_active'] || (int) $service['duration_minutes'] <= 0) {
            return [];
        }

        $duration = (int) $service['duration_minutes'];
        $start = date('Y-m-d');
        $end = date('Y-m-d', strtotime('+' . (self::DATE_WINDOW_DAYS - 1) . ' days'));

        $rosters = $this->db->table('stylist_skills ss')
            ->select('u.id AS stylist_id, u.first_name, u.last_name, sc.day_of_week, sc.start_time, sc.end_time')
            ->join('users u', 'u.id = ss.stylist_id')
            ->join('stylist_schedules sc', 'sc.stylist_id = ss.stylist_id')
            ->where('ss.service_id', $serviceId)
            ->where('u.is_active', 1)
            ->where('sc.is_working_day', 1);

        if ($stylistId !== null) {
            $rosters->where('ss.stylist_id', $stylistId);
        }

        $rosters = $rosters
            ->orderBy('u.first_name', 'ASC')
            ->orderBy('u.last_name', 'ASC')
            ->get()
            ->getResultArray();

        $stylistIds = array_values(array_unique(array_map(static fn (array $row): int => (int) $row['stylist_id'], $rosters)));
        $leaves = [];
        $booked = [];
        $blocks = [];

        if ($stylistIds !== []) {
            $leaveRows = $this->db->table('time_off_requests')
                ->select('stylist_id, start_date, end_date')
                ->whereIn('stylist_id', $stylistIds)
                ->where('status', 'approved')
                ->where('start_date <=', $end)
                ->where('end_date >=', $start)
                ->get()
                ->getResultArray();

            foreach ($leaveRows as $row) {
                $leaves[(int) $row['stylist_id']][] = $row;
            }

            $blockRows = $this->db->table('stylist_blocks')
                ->select('stylist_id, block_date, start_time, end_time')
                ->whereIn('stylist_id', $stylistIds)
                ->where('block_date >=', $start)
                ->where('block_date <=', $end)
                ->get()
                ->getResultArray();

            foreach ($blockRows as $row) {
                $blocks[$row['block_date']][(int) $row['stylist_id']][] = $row;
            }

            $appointmentRows = $this->db->table('appointments')
                ->select('stylist_id, appointment_date, start_time, end_time')
                ->whereIn('stylist_id', $stylistIds)
                ->whereIn('status', self::ACTIVE_STATUSES)
                ->where('appointment_date >=', $start)
                ->where('appointment_date <=', $end);

            if ($excludeAppointmentId !== null) {
                $appointmentRows->where('id !=', $excludeAppointmentId);
            }

            $appointmentRows = $appointmentRows->get()->getResultArray();

            foreach ($appointmentRows as $row) {
                $booked[$row['appointment_date']][(int) $row['stylist_id']][] = $row;
            }
        }

        $options = [];

        for ($offset = 0; $offset < self::DATE_WINDOW_DAYS; $offset++) {
            $date = date('Y-m-d', strtotime($start . ' +' . $offset . ' days'));
            $weekday = (int) date('w', strtotime($date));
            $stylists = [];

            foreach ($rosters as $row) {
                $stylistId = (int) $row['stylist_id'];

                if ((int) $row['day_of_week'] === $weekday && ! $this->isOnLeave($date, $leaves[$stylistId] ?? [])) {
                    $stylists[] = $row;
                }
            }

            $options[] = [
                'date' => $date,
                'weekday' => date('D', strtotime($date)),
                'day' => date('j', strtotime($date)),
                'month' => date('M', strtotime($date)),
                'available' => $this->hasFreeStart($stylists, $booked[$date] ?? [], $blocks[$date] ?? [], $date, $duration),
            ];
        }

        return $options;
    }

    /**
     * 15-minute start times across the candidate stylists' shifts. Past starts
     * are omitted for today; slots where the whole service does not fit or
     * overlaps a booking are returned with available=false. Each option also
     * lists the stylists who are free for the whole service at that minute.
     *
     * @return list<array{time: string, label: string, available: bool, stylists: list<array{stylist_id: int, stylist_name: string}>}>
     */
    public function timeOptions(int $serviceId, string $date, ?int $stylistId = null, ?int $excludeAppointmentId = null, int $extraMinutes = 0): array
    {
        $service = $this->serviceForBooking($serviceId, $date);

        if ($service === null) {
            return [];
        }

        $stylists = $this->getCandidateStylists($serviceId, $date, $stylistId);

        if ($stylists === []) {
            return [];
        }

        $appointments = $this->getActiveAppointments(array_column($stylists, 'stylist_id'), $date, $excludeAppointmentId);
        $blocks = $this->getBlocksForDate(array_column($stylists, 'stylist_id'), $date);
        $duration = (int) $service['duration_minutes'] + max(0, $extraMinutes);
        $open = min(array_map(fn (array $stylist): int => $this->toMinutes($stylist['start_time']), $stylists));
        $close = max(array_map(fn (array $stylist): int => $this->toMinutes($stylist['end_time']), $stylists));
        $from = (int) (ceil($open / self::SLOT_MINUTES) * self::SLOT_MINUTES);

        if ($date === date('Y-m-d')) {
            $now = (int) date('G') * 60 + (int) date('i');
            $from = max($from, (int) (ceil($now / self::SLOT_MINUTES) * self::SLOT_MINUTES));
        }

        $options = [];

        for ($minute = $from; $minute + $duration <= $close; $minute += self::SLOT_MINUTES) {
            $free = $this->freeStylists($stylists, $appointments, $blocks, $minute, $duration);

            $options[] = [
                'time' => $this->formatMinutes($minute),
                'label' => date('g:i A', strtotime($this->formatMinutes($minute))),
                'available' => $free !== [],
                'stylists' => $free,
            ];
        }

        return $options;
    }

    /**
     * Stylists and open start times for one visit session, including add-on minutes.
     *
     * @param list<int|string> $addonIds
     *
     * @return array{stylists: list<array{stylist_id: int, stylist_name: string}>, times: list<array{time: string, label: string}>}
     */
    public function visitAvailability(int $serviceId, string $date, ?int $stylistId, array $addonIds): array
    {
        if ($this->serviceForBooking($serviceId, $date) === null) {
            return ['stylists' => [], 'times' => []];
        }

        $stylists = [];

        foreach ($this->getCandidateStylists($serviceId, $date) as $candidate) {
            $stylists[] = [
                'stylist_id' => (int) $candidate['stylist_id'],
                'stylist_name' => $candidate['first_name'] . ' ' . $candidate['last_name'],
            ];
        }

        $times = [];

        $options = $this->timeOptions(
            $serviceId,
            $date,
            $stylistId,
            null,
            $this->addonMinutes($serviceId, $addonIds)
        );

        foreach ($options as $option) {
            if ($option['available']) {
                $times[] = ['time' => $option['time'], 'label' => $option['label']];
            }
        }

        return ['stylists' => $stylists, 'times' => $times];
    }

    /**
     * @param list<int|string> $addonIds
     */
    private function addonMinutes(int $serviceId, array $addonIds): int
    {
        $ids = array_values(array_unique(array_filter(
            array_map('intval', $addonIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($ids === []) {
            return 0;
        }

        $rows = $this->db->table('service_addons')
            ->select('duration_minutes')
            ->where('service_id', $serviceId)
            ->where('is_active', 1)
            ->whereIn('id', $ids)
            ->get()
            ->getResultArray();

        return array_sum(array_map(static fn (array $row): int => (int) $row['duration_minutes'], $rows));
    }

    /**
     * Rules mirrored by the date picker, enforced here so a crafted post
     * cannot book outside the window or off the 15-minute grid.
     */
    private function assertSchedulableSlot(string $date, int $start, bool $requireGrid = true): void
    {
        if ($date > date('Y-m-d', strtotime('+' . self::DATE_WINDOW_DAYS . ' days'))) {
            throw new RuntimeException('That date is outside the booking window.');
        }

        if ($requireGrid && $start % self::SLOT_MINUTES !== 0) {
            throw new RuntimeException('Choose a time in 15-minute increments.');
        }
    }

    /**
     * Reserve a slot and create the deposit hold atomically.
     *
     * @return array{appointment: array<string, mixed>, transaction: array<string, mixed>}
     */
    public function book(int $customerId, int $serviceId, int $stylistId, string $date, string $startTime): array
    {
        return $this->bookWithGridRule($customerId, $serviceId, $stylistId, $date, $startTime, true);
    }

    /**
     * @return array{appointment: array<string, mixed>, transaction: array<string, mixed>}
     */
    private function bookWithGridRule(
        int $customerId,
        int $serviceId,
        int $stylistId,
        string $date,
        string $startTime,
        bool $requireGrid
    ): array
    {
        $service = $this->services->find($serviceId);

        if (! $service || ! (int) $service['is_active']) {
            throw new RuntimeException('That service is not available.');
        }

        if (! $this->isValidDate($date) || $date < date('Y-m-d')) {
            throw new RuntimeException('Please choose today or a future date.');
        }

        if (! preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $startTime)) {
            throw new RuntimeException('Please choose a valid time slot.');
        }

        $start = $this->toMinutes($startTime);
        $this->assertSchedulableSlot($date, $start, $requireGrid);
        $end = $start + (int) $service['duration_minutes'];

        if ((int) $service['duration_minutes'] <= 0 || $end > 24 * 60) {
            throw new RuntimeException('Please choose a valid time slot.');
        }

        if ($date === date('Y-m-d') && $start < (int) date('G') * 60 + (int) date('i')) {
            throw new RuntimeException('Please choose a future time slot.');
        }

        $weekday = (int) date('w', strtotime($date));

        $this->db->transBegin();

        try {
            $this->db->query(
                'SELECT id FROM stylist_schedules WHERE stylist_id = ? AND day_of_week = ? AND is_working_day = 1 FOR UPDATE',
                [$stylistId, $weekday]
            );

            $schedule = $this->db->table('stylist_schedules')
                ->where('stylist_id', $stylistId)
                ->where('day_of_week', $weekday)
                ->where('is_working_day', 1)
                ->get()
                ->getRowArray();

            if (! $schedule) {
                throw new RuntimeException('That stylist is not available on the selected date.');
            }

            $qualified = $this->db->table('stylist_skills ss')
                ->join('users u', 'u.id = ss.stylist_id')
                ->where('ss.stylist_id', $stylistId)
                ->where('ss.service_id', $serviceId)
                ->where('u.is_active', 1)
                ->countAllResults();

            if ($qualified === 0) {
                throw new RuntimeException('That stylist cannot perform the selected service.');
            }

            $timeOff = $this->db->table('time_off_requests')
                ->where('stylist_id', $stylistId)
                ->where('status', 'approved')
                ->where('start_date <=', $date)
                ->where('end_date >=', $date)
                ->countAllResults();

            if ($timeOff > 0) {
                throw new RuntimeException('That stylist is on approved leave on the selected date.');
            }

            $blocked = $this->db->table('stylist_blocks')
                ->where('stylist_id', $stylistId)
                ->where('block_date', $date)
                ->where('start_time <', $this->formatMinutes($end))
                ->where('end_time >', $this->formatMinutes($start))
                ->countAllResults();

            if ($blocked > 0) {
                throw new RuntimeException('That stylist is unavailable at the selected time.');
            }

            if ($start < $this->toMinutes($schedule['start_time']) || $end > $this->toMinutes($schedule['end_time'])) {
                throw new RuntimeException('That time slot is outside the stylist\'s working hours.');
            }

            $existing = $this->db->query(
                'SELECT start_time, end_time FROM appointments
                 WHERE appointment_date = ? AND stylist_id = ? AND status IN (?, ?, ?) FOR UPDATE',
                [$date, $stylistId, self::ACTIVE_STATUSES[0], self::ACTIVE_STATUSES[1], self::ACTIVE_STATUSES[2]]
            )->getResultArray();

            if ($this->overlaps($start, $end, $existing)) {
                throw new RuntimeException('That time slot is no longer available. Please choose another.');
            }

            $totalAmount = round((float) $service['price'], 2);
            $depositAmount = round($totalAmount * self::DEPOSIT_PERCENTAGE / 100, 2);
            $remainingBalance = round($totalAmount - $depositAmount, 2);
            $reference = $this->generateReferenceNumber();

            $now = date('Y-m-d H:i:s');

            $this->db->table('appointments')->insert([
                'reference_number' => $reference,
                'customer_id' => $customerId,
                'stylist_id' => $stylistId,
                'service_id' => $serviceId,
                'appointment_date' => $date,
                'start_time' => $this->formatMinutes($start),
                'end_time' => $this->formatMinutes($end),
                'status' => 'pending_payment',
                'payment_expires_at' => date('Y-m-d H:i:s', strtotime($now) + ReservationService::HOLD_MINUTES * 60),
                'is_overtime' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $appointmentId = (int) $this->db->insertID();

            $this->db->table('transactions')->insert([
                'appointment_id' => $appointmentId,
                'total_amount' => $totalAmount,
                'deposit_percentage' => self::DEPOSIT_PERCENTAGE,
                'deposit_amount' => $depositAmount,
                'remaining_balance' => $remainingBalance,
                'payment_status' => 'unpaid',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $transactionId = (int) $this->db->insertID();

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        (new AuditService())->record('appointment.created', $customerId, 'appointment', $appointmentId, [
            'service_id' => $serviceId,
            'stylist_id' => $stylistId,
            'appointment_date' => $date,
            'start_time' => $this->formatMinutes($start),
            'total_amount' => $totalAmount,
            'deposit_amount' => $depositAmount,
        ]);

        return [
            'appointment' => [
                'id' => $appointmentId,
                'reference_number' => $reference,
                'customer_id' => $customerId,
                'stylist_id' => $stylistId,
                'service_id' => $serviceId,
                'appointment_date' => $date,
                'start_time' => $this->formatMinutes($start),
                'end_time' => $this->formatMinutes($end),
                'status' => 'pending_payment',
            ],
            'transaction' => [
                'id' => $transactionId,
                'appointment_id' => $appointmentId,
                'total_amount' => $totalAmount,
                'deposit_percentage' => self::DEPOSIT_PERCENTAGE,
                'deposit_amount' => $depositAmount,
                'remaining_balance' => $remainingBalance,
                'payment_status' => 'unpaid',
            ],
        ];
    }

    /**
     * Book the first free stylist at the exact minute.
     *
     * @return array{appointment: array<string, mixed>, transaction: array<string, mixed>}
     */
    public function bookAt(int $customerId, int $serviceId, string $date, string $startTime): array
    {
        $stylists = $this->availableStylists($serviceId, $date, $startTime);

        if ($stylists === []) {
            throw new RuntimeException('No stylist is free at that time. Please choose another.');
        }

        $last = null;

        foreach ($stylists as $stylist) {
            try {
                return $this->bookWithGridRule($customerId, $serviceId, (int) $stylist['stylist_id'], $date, $startTime, false);
            } catch (RuntimeException $e) {
                // Slot was taken between the check and the lock; try the next stylist.
                $last = $e;
            }
        }

        throw $last;
    }

    /**
     * Reserve multiple non-overlapping service sessions as one visit and one
     * deposit transaction. Each session may use a different date and stylist.
     *
     * @param list<array{service_id: int, appointment_date: string, time: string, stylist_id?: int}> $sessions
     * @return array{visit: array<string, mixed>, appointments: list<array<string, mixed>>, transaction: array<string, mixed>}
     */
    public function bookVisit(int $customerId, array $sessions): array
    {
        if ($sessions === []) {
            throw new RuntimeException('Add at least one service to your visit.');
        }

        $now = date('Y-m-d H:i:s');
        $expiresAt = date('Y-m-d H:i:s', strtotime($now) + ReservationService::HOLD_MINUTES * 60);
        $visitReference = $this->generateVisitReferenceNumber();
        $appointments = [];
        $sessionSlots = [];
        $customerSessionSlots = [];
        $totalAmount = 0.0;
        $this->db->transBegin();

        try {
            $this->db->query('SELECT id FROM users WHERE id = ? FOR UPDATE', [$customerId]);
            $this->db->table('visits')->insert([
                'reference_number' => $visitReference,
                'customer_id' => $customerId,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $visitId = (int) $this->db->insertID();
            usort($sessions, static fn (array $a, array $b): int => strcmp(
                (string) ($a['appointment_date'] ?? '') . ' ' . (string) ($a['time'] ?? ''),
                (string) ($b['appointment_date'] ?? '') . ' ' . (string) ($b['time'] ?? '')
            ));

            foreach ($sessions as $session) {
                $serviceId = (int) ($session['service_id'] ?? 0);
                $service = $this->services->find($serviceId);

                if (! $service || ! (int) $service['is_active']) {
                    throw new RuntimeException('One of the selected services is no longer available.');
                }

                $addonIds = array_values(array_unique(array_filter(
                    array_map('intval', (array) ($session['addon_ids'] ?? [])),
                    static fn (int $id): bool => $id > 0
                )));
                $addons = [];

                if ($addonIds !== []) {
                    $addons = $this->db->table('service_addons')
                        ->whereIn('id', $addonIds)
                        ->where('service_id', $serviceId)
                        ->where('is_active', 1)
                        ->get()
                        ->getResultArray();

                    if (count($addons) !== count($addonIds)) {
                        throw new RuntimeException('One of the selected add-ons is no longer available.');
                    }
                }

                $date = (string) ($session['appointment_date'] ?? '');
                $time = (string) ($session['time'] ?? '');

                if (! $this->isValidDate($date) || $date < date('Y-m-d')) {
                    throw new RuntimeException('Choose a valid date for every service.');
                }

                if (! preg_match('/^\d{1,2}:\d{2}$/', $time)) {
                    throw new RuntimeException('Choose a valid start time for every service.');
                }

                $start = $this->toMinutes($time);
                $this->assertSchedulableSlot($date, $start);
                $duration = (int) $service['duration_minutes'];
                $sessionPrice = (float) $service['price'];

                foreach ($addons as $addon) {
                    $duration += (int) $addon['duration_minutes'];
                    $sessionPrice += (float) $addon['price'];
                }

                $sessionPrice = round($sessionPrice, 2);
                $end = $start + $duration;

                if ($duration <= 0 || $end > 24 * 60) {
                    throw new RuntimeException('Choose a valid time slot for every service.');
                }

                if ($date === date('Y-m-d') && $start < (int) date('G') * 60 + (int) date('i')) {
                    throw new RuntimeException('Choose a future time for every service.');
                }

                $customerAppointments = $this->db->query(
                    'SELECT start_time, end_time FROM appointments
                     WHERE customer_id = ? AND appointment_date = ? AND status IN (?, ?, ?) FOR UPDATE',
                    [$customerId, $date, self::ACTIVE_STATUSES[0], self::ACTIVE_STATUSES[1], self::ACTIVE_STATUSES[2]]
                )->getResultArray();

                if ($this->overlaps($start, $end, $customerAppointments)
                    || $this->overlaps($start, $end, $customerSessionSlots[$date] ?? [])) {
                    throw new RuntimeException('Your service sessions cannot overlap. Choose a different time for each service.');
                }

                $requestedStylist = (int) ($session['stylist_id'] ?? 0);
                $candidates = $this->getCandidateStylists(
                    $serviceId,
                    $date,
                    $requestedStylist > 0 ? $requestedStylist : null
                );

                if ($candidates === []) {
                    throw new RuntimeException(
                        $requestedStylist > 0
                            ? 'The selected stylist is not available for ' . $service['name'] . ' on that date.'
                            : 'No qualified stylist is available for ' . $service['name'] . ' on that date.'
                    );
                }

                $assigned = null;
                $weekday = (int) date('w', strtotime($date));

                foreach ($candidates as $candidate) {
                    $stylistId = (int) $candidate['stylist_id'];
                    $this->db->query(
                        'SELECT id FROM stylist_schedules WHERE stylist_id = ? AND day_of_week = ? AND is_working_day = 1 FOR UPDATE',
                        [$stylistId, $weekday]
                    );

                    if ($start < $this->toMinutes($candidate['start_time']) || $end > $this->toMinutes($candidate['end_time'])) {
                        continue;
                    }

                    $blocked = $this->db->table('stylist_blocks')
                        ->where('stylist_id', $stylistId)
                        ->where('block_date', $date)
                        ->where('start_time <', $this->formatMinutes($end))
                        ->where('end_time >', $this->formatMinutes($start))
                        ->countAllResults();

                    if ($blocked > 0) {
                        continue;
                    }

                    $existing = $this->db->query(
                        'SELECT start_time, end_time FROM appointments
                         WHERE appointment_date = ? AND stylist_id = ? AND status IN (?, ?, ?) FOR UPDATE',
                        [$date, $stylistId, self::ACTIVE_STATUSES[0], self::ACTIVE_STATUSES[1], self::ACTIVE_STATUSES[2]]
                    )->getResultArray();

                    if ($this->overlaps($start, $end, $existing)) {
                        continue;
                    }

                    if ($this->overlaps($start, $end, $sessionSlots[$date][$stylistId] ?? [])) {
                        continue;
                    }

                    $assigned = $stylistId;
                    break;
                }

                if ($assigned === null) {
                    throw new RuntimeException('One or more selected times are no longer available. Please adjust your visit.');
                }

                $reference = $this->generateReferenceNumber();
                $this->db->table('appointments')->insert([
                    'reference_number' => $reference,
                    'customer_id' => $customerId,
                    'visit_id' => $visitId,
                    'stylist_id' => $assigned,
                    'service_id' => $serviceId,
                    'appointment_date' => $date,
                    'start_time' => $this->formatMinutes($start),
                    'end_time' => $this->formatMinutes($end),
                    'status' => 'pending_payment',
                    'payment_expires_at' => $expiresAt,
                    'is_overtime' => 0,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);

                $appointmentId = (int) $this->db->insertID();

                foreach ($addons as $addon) {
                    $this->db->table('appointment_addons')->insert([
                        'appointment_id' => $appointmentId,
                        'addon_id' => (int) $addon['id'],
                        'name' => $addon['name'],
                        'price' => $addon['price'],
                        'duration_minutes' => (int) $addon['duration_minutes'],
                        'created_at' => $now,
                    ]);
                }

                $appointments[] = [
                    'id' => $appointmentId,
                    'reference_number' => $reference,
                    'customer_id' => $customerId,
                    'visit_id' => $visitId,
                    'stylist_id' => $assigned,
                    'service_id' => $serviceId,
                    'service_name' => $service['name'],
                    'appointment_date' => $date,
                    'start_time' => $this->formatMinutes($start),
                    'end_time' => $this->formatMinutes($end),
                    'duration_minutes' => $duration,
                    'price' => $sessionPrice,
                    'addons' => $addons,
                    'status' => 'pending_payment',
                    'payment_expires_at' => $expiresAt,
                ];
                $sessionSlots[$date][$assigned][] = [
                    'start_time' => $this->formatMinutes($start),
                    'end_time' => $this->formatMinutes($end),
                ];
                $customerSessionSlots[$date][] = [
                    'start_time' => $this->formatMinutes($start),
                    'end_time' => $this->formatMinutes($end),
                ];
                $totalAmount += $sessionPrice;
            }

            $totalAmount = round($totalAmount, 2);
            $depositAmount = round($totalAmount * self::DEPOSIT_PERCENTAGE / 100, 2);
            $remainingBalance = round($totalAmount - $depositAmount, 2);
            usort($appointments, static fn (array $a, array $b): int => strcmp(
                $a['appointment_date'] . ' ' . $a['start_time'],
                $b['appointment_date'] . ' ' . $b['start_time']
            ));
            $anchorAppointmentId = (int) $appointments[0]['id'];

            $this->db->table('transactions')->insert([
                'appointment_id' => $anchorAppointmentId,
                'visit_id' => $visitId,
                'total_amount' => $totalAmount,
                'deposit_percentage' => self::DEPOSIT_PERCENTAGE,
                'deposit_amount' => $depositAmount,
                'remaining_balance' => $remainingBalance,
                'payment_status' => 'unpaid',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $transactionId = (int) $this->db->insertID();

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        $audit = new AuditService();

        foreach ($appointments as $appointment) {
            $audit->record('appointment.created', $customerId, 'appointment', (int) $appointment['id'], [
                'visit_id' => $visitId,
                'service_id' => (int) $appointment['service_id'],
                'stylist_id' => (int) $appointment['stylist_id'],
                'appointment_date' => $appointment['appointment_date'],
                'start_time' => $appointment['start_time'],
            ]);
        }

        $audit->record('visit.created', $customerId, 'visit', $visitId, [
            'reference_number' => $visitReference,
            'session_count' => count($appointments),
            'total_amount' => $totalAmount,
            'deposit_amount' => $depositAmount,
        ]);

        return [
            'visit' => [
                'id' => $visitId,
                'reference_number' => $visitReference,
                'customer_id' => $customerId,
            ],
            'appointments' => $appointments,
            'transaction' => [
                'id' => $transactionId,
                'appointment_id' => $anchorAppointmentId,
                'visit_id' => $visitId,
                'total_amount' => $totalAmount,
                'deposit_percentage' => self::DEPOSIT_PERCENTAGE,
                'deposit_amount' => $depositAmount,
                'remaining_balance' => $remainingBalance,
                'payment_status' => 'unpaid',
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function visitSessions(int $visitId, int $customerId): array
    {
        return $this->db->table('appointments a')
            ->select('a.*, s.name AS service_name, s.duration_minutes, s.price + (SELECT COALESCE(SUM(aa.price), 0) FROM appointment_addons aa WHERE aa.appointment_id = a.id) AS price, st.first_name AS stylist_first, st.last_name AS stylist_last, (SELECT GROUP_CONCAT(aa.name ORDER BY aa.id) FROM appointment_addons aa WHERE aa.appointment_id = a.id) AS addon_names')
            ->join('services s', 's.id = a.service_id', 'left')
            ->join('users st', 'st.id = a.stylist_id', 'left')
            ->where('a.visit_id', $visitId)
            ->where('a.customer_id', $customerId)
            ->orderBy('a.appointment_date', 'ASC')
            ->orderBy('a.start_time', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Qualified, free alternatives at the appointment's exact time.
     *
     * @return list<array{stylist_id: int, stylist_name: string}>
     */
    public function replacementStylists(int $appointmentId): array
    {
        $appointment = $this->db->table('appointments')->where('id', $appointmentId)->get()->getRowArray();

        if (! $appointment) {
            return [];
        }

        $start = substr((string) $appointment['start_time'], 0, 5);

        foreach ($this->timeOptions((int) $appointment['service_id'], $appointment['appointment_date'], null, $appointmentId) as $option) {
            if ($option['time'] !== $start) {
                continue;
            }

            return array_values(array_filter(
                $option['stylists'],
                static fn (array $stylist): bool => (int) $stylist['stylist_id'] !== (int) $appointment['stylist_id']
            ));
        }

        return [];
    }

    /**
     * Move a future appointment to another qualified stylist without changing
     * its time. The new stylist is rechecked under lock.
     */
    public function reassign(int $appointmentId, int $stylistId, ?int $actorId = null): void
    {
        $this->db->transBegin();

        try {
            $appointment = $this->db->query(
                'SELECT * FROM appointments WHERE id = ? FOR UPDATE',
                [$appointmentId]
            )->getRowArray();

            if (! $appointment) {
                throw new RuntimeException('Appointment not found.');
            }

            if (! in_array($appointment['status'], ['pending_payment', 'confirmed'], true)) {
                throw new RuntimeException('Only an active reservation can be reassigned.');
            }

            if (strtotime($appointment['appointment_date'] . ' ' . $appointment['start_time']) <= time()) {
                throw new RuntimeException('This appointment has already started.');
            }

            if ((int) $appointment['stylist_id'] === $stylistId) {
                throw new RuntimeException('Choose a different stylist.');
            }

            $service = $this->services->find((int) $appointment['service_id']);

            if (! $service || ! (int) $service['is_active']) {
                throw new RuntimeException('That service is no longer offered.');
            }

            $date = $appointment['appointment_date'];
            $start = $this->toMinutes($appointment['start_time']);
            // Stored end_time already carries any add-on minutes.
            $end = $this->toMinutes($appointment['end_time']);
            $weekday = (int) date('w', strtotime($date));

            $qualified = $this->db->table('stylist_skills ss')
                ->join('users u', 'u.id = ss.stylist_id')
                ->where('ss.stylist_id', $stylistId)
                ->where('ss.service_id', (int) $appointment['service_id'])
                ->where('u.is_active', 1)
                ->countAllResults();

            if ($qualified === 0) {
                throw new RuntimeException('That stylist cannot perform this service.');
            }

            $schedule = $this->db->table('stylist_schedules')
                ->where('stylist_id', $stylistId)
                ->where('day_of_week', $weekday)
                ->where('is_working_day', 1)
                ->get()
                ->getRowArray();

            if (! $schedule) {
                throw new RuntimeException('That stylist is not working on this date.');
            }

            if ($start < $this->toMinutes($schedule['start_time']) || $end > $this->toMinutes($schedule['end_time'])) {
                throw new RuntimeException('The appointment falls outside that stylist\'s shift.');
            }

            $timeOff = $this->db->table('time_off_requests')
                ->where('stylist_id', $stylistId)
                ->where('status', 'approved')
                ->where('start_date <=', $date)
                ->where('end_date >=', $date)
                ->countAllResults();

            if ($timeOff > 0) {
                throw new RuntimeException('That stylist is on leave on this date.');
            }

            $blocked = $this->db->table('stylist_blocks')
                ->where('stylist_id', $stylistId)
                ->where('block_date', $date)
                ->where('start_time <', $appointment['end_time'])
                ->where('end_time >', $appointment['start_time'])
                ->countAllResults();

            if ($blocked > 0) {
                throw new RuntimeException('That stylist is unavailable at this time.');
            }

            $existing = $this->db->query(
                'SELECT start_time, end_time FROM appointments
                 WHERE appointment_date = ? AND stylist_id = ? AND id != ? AND status IN (?, ?, ?) FOR UPDATE',
                [$date, $stylistId, $appointmentId, self::ACTIVE_STATUSES[0], self::ACTIVE_STATUSES[1], self::ACTIVE_STATUSES[2]]
            )->getResultArray();

            if ($this->overlaps($start, $end, $existing)) {
                throw new RuntimeException('That stylist already has a booking at this time.');
            }

            $this->db->table('appointments')->where('id', $appointmentId)->update([
                'stylist_id' => $stylistId,
                'updated_at' => date('Y-m-d H:i:s'),
            ]);

            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        (new AuditService())->record('appointment.reassigned', $actorId, 'appointment', $appointmentId, [
            'from_stylist' => (int) $appointment['stylist_id'],
            'to_stylist' => $stylistId,
        ]);
    }

    /**
     * Move an existing appointment to another free time, optionally with a
     * different qualified stylist. Payment state is untouched; an unpaid hold
     * gets a fresh window.
     *
     * @return array<string, mixed>
     */
    public function reschedule(int $appointmentId, int $customerId, string $date, string $startTime, ?int $stylistId = null): array
    {
        $appointment = $this->findOwned($appointmentId, $customerId);

        if (! $appointment) {
            throw new RuntimeException('Booking not found.');
        }

        if (! in_array($appointment['status'], ['pending_payment', 'confirmed'], true)) {
            throw new RuntimeException('This appointment can no longer be rescheduled.');
        }

        $service = $this->services->find((int) $appointment['service_id']);

        if (! $service || ! (int) $service['is_active']) {
            throw new RuntimeException('That service is no longer offered. Please contact the salon.');
        }

        if (! $this->isValidDate($date) || $date < date('Y-m-d')) {
            throw new RuntimeException('Please choose today or a future date.');
        }

        if (! preg_match('/^\d{1,2}:\d{2}(:\d{2})?$/', $startTime)) {
            throw new RuntimeException('Please choose a valid time slot.');
        }

        $start = $this->toMinutes($startTime);
        $this->assertSchedulableSlot($date, $start);
        // Stored end_time already carries any add-on minutes.
        $duration = $this->toMinutes($appointment['end_time']) - $this->toMinutes($appointment['start_time']);
        $end = $start + $duration;

        if ($duration <= 0 || $end > 24 * 60) {
            throw new RuntimeException('Please choose a valid time slot.');
        }

        if ($date === date('Y-m-d') && $start < (int) date('G') * 60 + (int) date('i')) {
            throw new RuntimeException('Please choose a future time slot.');
        }

        if (strtotime($appointment['appointment_date'] . ' ' . $appointment['start_time']) <= time()) {
            throw new RuntimeException('This appointment has already started.');
        }

        $stylistId = $stylistId ?? (int) $appointment['stylist_id'];
        $weekday = (int) date('w', strtotime($date));
        $fromDate = $appointment['appointment_date'];
        $fromTime = $appointment['start_time'];

        $this->db->transBegin();

        try {
            $locked = $this->db->query(
                'SELECT id, status, appointment_date, start_time FROM appointments WHERE id = ? AND customer_id = ? FOR UPDATE',
                [$appointmentId, $customerId]
            )->getRowArray();

            if (! $locked || ! in_array($locked['status'], ['pending_payment', 'confirmed'], true)) {
                throw new RuntimeException('This appointment can no longer be rescheduled.');
            }

            $this->db->query(
                'SELECT id FROM stylist_schedules WHERE stylist_id = ? AND day_of_week = ? AND is_working_day = 1 FOR UPDATE',
                [$stylistId, $weekday]
            );

            $schedule = $this->db->table('stylist_schedules')
                ->where('stylist_id', $stylistId)
                ->where('day_of_week', $weekday)
                ->where('is_working_day', 1)
                ->get()
                ->getRowArray();

            if (! $schedule) {
                throw new RuntimeException('Your stylist is not available on that date.');
            }

            $qualified = $this->db->table('stylist_skills ss')
                ->join('users u', 'u.id = ss.stylist_id')
                ->where('ss.stylist_id', $stylistId)
                ->where('ss.service_id', (int) $appointment['service_id'])
                ->where('u.is_active', 1)
                ->countAllResults();

            if ($qualified === 0) {
                throw new RuntimeException('Your stylist can no longer perform this service.');
            }

            $timeOff = $this->db->table('time_off_requests')
                ->where('stylist_id', $stylistId)
                ->where('status', 'approved')
                ->where('start_date <=', $date)
                ->where('end_date >=', $date)
                ->countAllResults();

            if ($timeOff > 0) {
                throw new RuntimeException('Your stylist is on leave on that date. Please choose another day.');
            }

            $blocked = $this->db->table('stylist_blocks')
                ->where('stylist_id', $stylistId)
                ->where('block_date', $date)
                ->where('start_time <', $this->formatMinutes($end))
                ->where('end_time >', $this->formatMinutes($start))
                ->countAllResults();

            if ($blocked > 0) {
                throw new RuntimeException('Your stylist is unavailable at that time. Please choose another slot.');
            }

            if ($start < $this->toMinutes($schedule['start_time']) || $end > $this->toMinutes($schedule['end_time'])) {
                throw new RuntimeException('That time is outside your stylist\'s working hours.');
            }

            $existing = $this->db->query(
                'SELECT start_time, end_time FROM appointments
                 WHERE appointment_date = ? AND stylist_id = ? AND id != ? AND status IN (?, ?, ?) FOR UPDATE',
                [$date, $stylistId, $appointmentId, self::ACTIVE_STATUSES[0], self::ACTIVE_STATUSES[1], self::ACTIVE_STATUSES[2]]
            )->getResultArray();

            if ($this->overlaps($start, $end, $existing)) {
                throw new RuntimeException('That time is no longer available. Please choose another.');
            }

            $now = date('Y-m-d H:i:s');
            $update = [
                'stylist_id' => $stylistId,
                'appointment_date' => $date,
                'start_time' => $this->formatMinutes($start),
                'end_time' => $this->formatMinutes($end),
                'updated_at' => $now,
            ];

            if ($locked['status'] === 'pending_payment') {
                $update['payment_expires_at'] = date('Y-m-d H:i:s', time() + ReservationService::HOLD_MINUTES * 60);
            }

            $this->db->table('appointments')->where('id', $appointmentId)->update($update);
            $this->db->transCommit();
        } catch (\Throwable $e) {
            $this->db->transRollback();

            throw $e;
        }

        (new AuditService())->record('appointment.rescheduled', $customerId, 'appointment', $appointmentId, [
            'from_date' => $fromDate,
            'from_time' => $fromTime,
            'from_stylist' => (int) $appointment['stylist_id'],
            'to_date' => $date,
            'to_time' => $this->formatMinutes($start),
            'to_stylist' => $stylistId,
        ]);

        return array_merge($appointment, $update);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function serviceForBooking(int $serviceId, string $date): ?array
    {
        $service = $this->services->find($serviceId);

        if (! $service || ! (int) $service['is_active'] || (int) $service['duration_minutes'] <= 0) {
            return null;
        }

        return $this->isValidDate($date) && $date >= date('Y-m-d') ? $service : null;
    }

    /**
     * @param list<array<string, mixed>> $stylists
     * @param array<int, list<array<string, mixed>>> $appointments
     * @param array<int, list<array<string, mixed>>> $blocks
     *
     * @return list<array{stylist_id: int, stylist_name: string}>
     */
    private function freeStylists(array $stylists, array $appointments, array $blocks, int $start, int $duration): array
    {
        $free = [];

        foreach ($stylists as $stylist) {
            $stylistId = (int) $stylist['stylist_id'];

            if ($start < $this->toMinutes($stylist['start_time']) || $start + $duration > $this->toMinutes($stylist['end_time'])) {
                continue;
            }

            if ($this->overlaps($start, $start + $duration, $blocks[$stylistId] ?? [])) {
                continue;
            }

            if ($this->overlaps($start, $start + $duration, $appointments[$stylistId] ?? [])) {
                continue;
            }

            $free[] = [
                'stylist_id' => $stylistId,
                'stylist_name' => $stylist['first_name'] . ' ' . $stylist['last_name'],
            ];
        }

        return $free;
    }

    /**
     * Stylists qualified for the service, rostered on that weekday,
     * and without approved leave covering the date.
     *
     * @return list<array<string, mixed>>
     */
    private function getCandidateStylists(int $serviceId, string $date, ?int $stylistId = null): array
    {
        $weekday = (int) date('w', strtotime($date));
        $builder = $this->db->table('stylist_skills ss')
            ->select('u.id AS stylist_id, u.first_name, u.last_name, sc.start_time, sc.end_time')
            ->join('users u', 'u.id = ss.stylist_id')
            ->join('stylist_schedules sc', 'sc.stylist_id = ss.stylist_id AND sc.day_of_week = ' . $weekday)
            ->join(
                'time_off_requests tor',
                'tor.stylist_id = ss.stylist_id AND tor.status = \'approved\' AND '
                    . $this->db->escape($date) . ' BETWEEN tor.start_date AND tor.end_date',
                'left'
            )
            ->where('ss.service_id', $serviceId)
            ->where('u.is_active', 1)
            ->where('sc.is_working_day', 1)
            ->where('tor.id', null);

        if ($stylistId !== null) {
            $builder->where('ss.stylist_id', $stylistId);
        }

        return $builder
            ->orderBy('u.first_name', 'ASC')
            ->orderBy('u.last_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    /**
     * Active appointments for the given stylists on the date, grouped by stylist.
     *
     * @param list<int|string> $stylistIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function getActiveAppointments(array $stylistIds, string $date, ?int $excludeAppointmentId = null): array
    {
        if ($stylistIds === []) {
            return [];
        }

        $builder = $this->db->table('appointments')
            ->select('stylist_id, start_time, end_time')
            ->where('appointment_date', $date)
            ->whereIn('stylist_id', $stylistIds)
            ->whereIn('status', self::ACTIVE_STATUSES);

        if ($excludeAppointmentId !== null) {
            $builder->where('id !=', $excludeAppointmentId);
        }

        $rows = $builder->get()->getResultArray();

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(int) $row['stylist_id']][] = $row;
        }

        return $grouped;
    }

    /**
     * @param list<int|string> $stylistIds
     *
     * @return array<int, list<array<string, mixed>>>
     */
    private function getBlocksForDate(array $stylistIds, string $date): array
    {
        $rows = $this->db->table('stylist_blocks')
            ->select('stylist_id, start_time, end_time')
            ->where('block_date', $date)
            ->whereIn('stylist_id', $stylistIds)
            ->get()
            ->getResultArray();

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(int) $row['stylist_id']][] = $row;
        }

        return $grouped;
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

    /**
     * @param list<array<string, mixed>> $stylists
     * @param array<int, list<array<string, mixed>>> $appointments
     * @param array<int, list<array<string, mixed>>> $blocks
     */
    private function hasFreeStart(array $stylists, array $appointments, array $blocks, string $date, int $duration): bool
    {
        if ($stylists === []) {
            return false;
        }

        $open = min(array_map(fn (array $stylist): int => $this->toMinutes($stylist['start_time']), $stylists));
        $close = max(array_map(fn (array $stylist): int => $this->toMinutes($stylist['end_time']), $stylists));
        $from = (int) (ceil($open / self::SLOT_MINUTES) * self::SLOT_MINUTES);

        if ($date === date('Y-m-d')) {
            $now = (int) date('G') * 60 + (int) date('i');
            $from = max($from, (int) (ceil($now / self::SLOT_MINUTES) * self::SLOT_MINUTES));
        }

        for ($minute = $from; $minute + $duration <= $close; $minute += self::SLOT_MINUTES) {
            if ($this->freeStylists($stylists, $appointments, $blocks, $minute, $duration) !== []) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array<string, mixed>> $appointments
     */
    private function overlaps(int $start, int $end, array $appointments): bool
    {
        foreach ($appointments as $appointment) {
            $existingStart = $this->toMinutes($appointment['start_time']);
            $existingEnd = $this->toMinutes($appointment['end_time']);

            if ($start < $existingEnd && $end > $existingStart) {
                return true;
            }
        }

        return false;
    }

    private function toMinutes(string $time): int
    {
        $parts = explode(':', $time);

        return ((int) $parts[0]) * 60 + ((int) ($parts[1] ?? 0));
    }

    private function formatMinutes(int $minutes): string
    {
        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    private function isValidDate(string $date): bool
    {
        $parsed = \DateTime::createFromFormat('Y-m-d', $date);

        return $parsed !== false && $parsed->format('Y-m-d') === $date;
    }

    private function generateReferenceNumber(): string
    {
        do {
            $reference = 'BK' . date('Ymd') . strtoupper(bin2hex(random_bytes(4)));
            $exists = $this->db->table('appointments')
                ->where('reference_number', $reference)
                ->countAllResults() > 0;
        } while ($exists);

        return $reference;
    }

    private function generateVisitReferenceNumber(): string
    {
        do {
            $reference = 'VS' . date('Ymd') . strtoupper(bin2hex(random_bytes(4)));
            $exists = $this->db->table('visits')
                ->where('reference_number', $reference)
                ->countAllResults() > 0;
        } while ($exists);

        return $reference;
    }
}

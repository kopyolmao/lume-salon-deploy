<?php

namespace App\Controllers\Customer;

use App\Controllers\BaseController;
use App\Models\ServiceModel;
use App\Services\BookingService;
use App\Services\ReservationService;
use CodeIgniter\Exceptions\PageNotFoundException;
use RuntimeException;

/**
 * A customer's own appointment: details, timeline, receipt, reschedule and
 * calendar export. Ownership is enforced by BookingService::findOwned().
 */
class AppointmentController extends BaseController
{
    private BookingService $bookings;

    public function __construct()
    {
        $this->bookings = new BookingService();
    }

    public function show($appointmentId = null)
    {
        $appointment = $this->owned((int) $appointmentId);
        $start = strtotime($appointment['appointment_date'] . ' ' . $appointment['start_time']);

        return view('appointments/show', [
            'title' => 'Booking ' . $appointment['reference_number'],
            'appointment' => $appointment,
            'attempts' => $this->paymentAttempts($appointment),
            'canReschedule' => $this->canChange($appointment),
            'canCancel' => $this->canChange($appointment),
            'canPay' => $appointment['status'] === 'pending_payment'
                && ! in_array($appointment['payment_status'], ReservationService::PAID_STATUSES, true),
            'isPast' => $start <= time(),
        ]);
    }

    public function receipt($appointmentId = null)
    {
        $appointment = $this->owned((int) $appointmentId);

        return view('appointments/receipt', [
            'title' => 'Receipt ' . $appointment['reference_number'],
            'appointment' => $appointment,
        ]);
    }

    public function reschedule($appointmentId = null)
    {
        $appointment = $this->owned((int) $appointmentId);

        if (! $this->canChange($appointment)) {
            return redirect()->to(site_url('appointments/' . $appointment['id']))
                ->with('error', 'This appointment can no longer be rescheduled.');
        }

        $service = (new ServiceModel())->find($appointment['service_id']);

        if (! $service) {
            return redirect()->to(site_url('appointments'))
                ->with('error', 'That service is no longer available.');
        }

        $dates = $this->bookings->dateOptions(
            (int) $appointment['service_id'],
            null,
            (int) $appointment['id']
        );

        $openDates = array_values(array_filter($dates, static fn (array $day): bool => $day['available']));

        if ($openDates === []) {
            return redirect()->to(site_url('appointments/' . $appointment['id']))
                ->with('error', 'No openings are available to reschedule right now. Please contact the salon.');
        }

        $date = (string) ($this->request->getGet('date') ?? '');
        $validDates = array_column($dates, 'date');

        if (! in_array($date, $validDates, true)) {
            $date = $appointment['appointment_date'] >= date('Y-m-d')
                ? $appointment['appointment_date']
                : $openDates[0]['date'];
        }

        $times = $this->bookings->timeOptions(
            (int) $appointment['service_id'],
            $date,
            null,
            (int) $appointment['id']
        );

        $time = (string) ($this->request->getGet('time') ?? '');
        $openTimes = array_column(array_filter($times, static fn (array $option): bool => $option['available']), 'time');

        if ($time !== '' && ! in_array($time, $openTimes, true)) {
            $time = '';
        }

        return view('appointments/reschedule', [
            'title' => 'Reschedule ' . $appointment['reference_number'],
            'appointment' => $appointment,
            'service' => $service,
            'dates' => $dates,
            'openDates' => array_slice($openDates, 0, 8),
            'date' => $date,
            'times' => $times,
            'time' => $time,
            'hasOpenTimes' => $openTimes !== [],
        ]);
    }

    public function rescheduleSave($appointmentId = null)
    {
        $appointment = $this->owned((int) $appointmentId);

        if (! $this->validate([
            'appointment_date' => 'required|valid_date[Y-m-d]',
            'time' => 'required|regex_match[/^\d{1,2}:\d{2}$/]',
        ])) {
            return redirect()->back()->withInput()->with('errors', $this->validator->getErrors());
        }

        $date = (string) $this->request->getPost('appointment_date');
        $time = (string) $this->request->getPost('time');
        $stylistId = (int) ($this->request->getPost('stylist_id') ?? 0);

        try {
            $this->bookings->reschedule(
                (int) $appointment['id'],
                (int) session('user_id'),
                $date,
                $time,
                $stylistId > 0 ? $stylistId : null
            );
        } catch (RuntimeException $e) {
            return redirect()
                ->to(site_url('appointments/' . $appointment['id'] . '/reschedule?date=' . urlencode($date)))
                ->with('error', $e->getMessage());
        }

        return redirect()->to(site_url('appointments/' . $appointment['id']))
            ->with('success', 'Your appointment has been moved to ' . date('M j, g:i A', strtotime($date . ' ' . $time)) . '.');
    }

    public function calendar($appointmentId = null)
    {
        $appointment = $this->owned((int) $appointmentId);

        if ($appointment['status'] !== 'confirmed') {
            return redirect()
                ->to('/appointments/' . $appointment['id'])
                ->with('error', 'A calendar file is only available for confirmed appointments.');
        }

        $timezone = new \DateTimeZone(config('App')->appTimezone);
        $start = new \DateTimeImmutable($appointment['appointment_date'] . ' ' . $appointment['start_time'], $timezone);
        $end = new \DateTimeImmutable($appointment['appointment_date'] . ' ' . $appointment['end_time'], $timezone);
        $stamp = new \DateTimeImmutable('now', $timezone);
        $host = parse_url(base_url(), PHP_URL_HOST) ?: 'lume.test';

        $escape = static fn (string $value): string => str_replace(
            ["\\", ';', ',', "\r\n", "\n"],
            ['\\\\', '\\;', '\\,', '\\n', '\\n'],
            $value
        );

        $description = 'Booking ' . $appointment['reference_number']
            . '. Deposit: ' . ($appointment['payment_status'] === 'fully_paid' ? 'paid in full' : '20% policy');

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//LUME Beauty Studio//Appointments//EN',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:appointment-' . $appointment['id'] . '@' . $host,
            'DTSTAMP:' . $stamp->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'),
            'DTSTART:' . $start->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'),
            'DTEND:' . $end->setTimezone(new \DateTimeZone('UTC'))->format('Ymd\THis\Z'),
            'SUMMARY:' . $escape($appointment['service_name'] . ' at LUMÉ'),
            'DESCRIPTION:' . $escape($description),
            'LOCATION:' . $escape('LUMÉ Beauty Studio, Cebu'),
            'STATUS:' . ($appointment['status'] === 'cancelled' ? 'CANCELLED' : 'CONFIRMED'),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return $this->response
            ->setHeader('Content-Type', 'text/calendar; charset=utf-8')
            ->setHeader('Content-Disposition', 'attachment; filename="lume-' . $appointment['reference_number'] . '.ics"')
            ->setBody(implode("\r\n", $lines) . "\r\n");
    }

    /**
     * @return array<string, mixed>
     */
    private function owned(int $appointmentId): array
    {
        $reservations = new ReservationService();
        $reservations->expireDueHolds();
        $reservations->completePastAppointments();

        $appointment = $this->bookings->findOwned($appointmentId, (int) session('user_id'));

        if (! $appointment) {
            throw PageNotFoundException::forPageNotFound();
        }

        $appointment['visit_sessions'] = ! empty($appointment['visit_id'])
            ? $this->bookings->visitSessions((int) $appointment['visit_id'], (int) session('user_id'))
            : [];

        return $appointment;
    }

    /**
     * @param array<string, mixed> $appointment
     */
    private function canChange(array $appointment): bool
    {
        return in_array($appointment['status'], ['pending_payment', 'confirmed'], true)
            && strtotime($appointment['appointment_date'] . ' ' . $appointment['start_time']) > time();
    }

    /**
     * @param array<string, mixed> $appointment
     *
     * @return list<array<string, mixed>>
     */
    private function paymentAttempts(array $appointment): array
    {
        if (empty($appointment['transaction_id'])) {
            return [];
        }

        return db_connect()->table('payment_attempts')
            ->where('transaction_id', (int) $appointment['transaction_id'])
            ->orderBy('id', 'DESC')
            ->get()
            ->getResultArray();
    }
}

<?php

namespace App\Services;

use Throwable;

/**
 * Sends the three appointment reminders exactly once. A unique key claims each
 * (appointment, kind) pair, so page-triggered and cron runs cannot double-send.
 */
class ReminderService
{
    public const WINDOWS = [
        '24h' => 24 * 60,
        '1h' => 60,
        'start' => 0,
    ];

    protected $db;

    public function __construct()
    {
        $this->db = db_connect();
    }

    /**
     * @return array{claimed: int, sent: int, failed: int}
     */
    public function sendDue(int $limit = 100): array
    {
        $now = time();
        $stats = ['claimed' => 0, 'sent' => 0, 'failed' => 0];

        $appointments = $this->db->table('appointments a')
            ->select('a.id, a.appointment_date, a.start_time, a.reference_number, s.name AS service_name, st.first_name AS stylist_first, st.last_name AS stylist_last, cu.email AS customer_email, cu.first_name AS customer_first')
            ->join('services s', 's.id = a.service_id')
            ->join('users st', 'st.id = a.stylist_id')
            ->join('users cu', 'cu.id = a.customer_id')
            ->where('a.status', 'confirmed')
            ->where('a.appointment_date >=', date('Y-m-d', $now - 86400))
            ->where('a.appointment_date <=', date('Y-m-d', $now + 86400))
            ->orderBy('a.appointment_date', 'ASC')
            ->orderBy('a.start_time', 'ASC')
            ->limit($limit)
            ->get()
            ->getResultArray();

        foreach ($appointments as $appointment) {
            $start = strtotime($appointment['appointment_date'] . ' ' . $appointment['start_time']);

            foreach (self::WINDOWS as $kind => $minutesBefore) {
                if (! self::isDue($kind, $start, $now)) {
                    continue;
                }

                if (! $this->claim((int) $appointment['id'], $kind)) {
                    continue;
                }

                $stats['claimed']++;

                if ($this->send($appointment, $kind)) {
                    $this->db->table('reminders')
                        ->where('appointment_id', (int) $appointment['id'])
                        ->where('kind', $kind)
                        ->update(['sent_at' => date('Y-m-d H:i:s', $now), 'updated_at' => date('Y-m-d H:i:s', $now)]);
                    $stats['sent']++;
                } else {
                    // Release the claim so the next run retries.
                    $this->db->table('reminders')
                        ->where('appointment_id', (int) $appointment['id'])
                        ->where('kind', $kind)
                        ->delete();
                    $stats['failed']++;
                }
            }
        }

        return $stats;
    }

    public static function isDue(string $kind, int $start, int $now): bool
    {
        if ($kind === 'start') {
            return $now >= $start && $now <= $start + 600;
        }

        return $now >= $start - self::WINDOWS[$kind] * 60 && $now < $start;
    }

    private function claim(int $appointmentId, string $kind): bool
    {
        $now = date('Y-m-d H:i:s');

        try {
            $this->db->table('reminders')->insert([
                'appointment_id' => $appointmentId,
                'kind' => $kind,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        } catch (Throwable) {
            return false;
        }

        return true;
    }

    /**
     * @param array<string, mixed> $appointment
     */
    private function send(array $appointment, string $kind): bool
    {
        $labels = [
            '24h' => 'tomorrow',
            '1h' => 'in one hour',
            'start' => 'starting now',
        ];
        $when = date('l, M j \a\t g:i A', strtotime($appointment['appointment_date'] . ' ' . $appointment['start_time']));

        try {
            $config = config('Email');
            $from = $config->fromEmail !== '' ? $config->fromEmail : 'no-reply@lume.test';
            $fromName = $config->fromName !== '' ? $config->fromName : 'LUMÉ Beauty Studio';

            $mailer = service('email');
            $mailer->clear();
            $mailer->setFrom($from, $fromName);
            $mailer->setTo((string) $appointment['customer_email']);
            $mailer->setSubject('Reminder: your LUMÉ appointment is ' . $labels[$kind]);
            $mailer->setMailType('text');
            $mailer->setMessage(
                'Hi ' . $appointment['customer_first'] . ",\n\n"
                . 'Your ' . $appointment['service_name'] . ' appointment with '
                . $appointment['stylist_first'] . ' ' . $appointment['stylist_last']
                . ' is ' . $labels[$kind] . ".\n\n"
                . $when . "\n"
                . 'Reference: ' . $appointment['reference_number'] . "\n\n"
                . 'Manage this booking: ' . site_url('appointments/' . $appointment['id']) . "\n"
            );

            return $mailer->send() === true;
        } catch (Throwable $e) {
            log_message('error', 'Reminder {kind} failed for appointment {id}: {msg}', [
                'kind' => $kind,
                'id' => $appointment['id'],
                'msg' => $e->getMessage(),
            ]);

            return false;
        }
    }
}

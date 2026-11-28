<?php

namespace App\Commands;

use App\Services\ReminderService;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

class SendReminders extends BaseCommand
{
    protected $group = 'bookings';
    protected $name = 'bookings:send-reminders';
    protected $description = 'Send 24-hour, 1-hour, and start-time email reminders for confirmed appointments.';

    public function run(array $params)
    {
        $stats = (new ReminderService())->sendDue();

        CLI::write(sprintf(
            'Claimed: %d  Sent: %d  Failed: %d',
            $stats['claimed'],
            $stats['sent'],
            $stats['failed']
        ));
    }
}

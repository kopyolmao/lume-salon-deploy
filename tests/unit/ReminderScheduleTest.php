<?php

use App\Services\ReminderService;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class ReminderScheduleTest extends CIUnitTestCase
{
    public function testTwentyFourHourWindow(): void
    {
        $start = time() + 24 * 3600;

        $this->assertTrue(ReminderService::isDue('24h', $start, $start - 24 * 3600));
        $this->assertFalse(ReminderService::isDue('24h', $start, $start - 24 * 3600 - 1));
        $this->assertFalse(ReminderService::isDue('24h', $start, $start));
    }

    public function testOneHourWindow(): void
    {
        $start = time() + 3600;

        $this->assertTrue(ReminderService::isDue('1h', $start, $start - 3600));
        $this->assertFalse(ReminderService::isDue('1h', $start, $start - 3601));
        $this->assertFalse(ReminderService::isDue('1h', $start, $start));
    }

    public function testStartReminderWindow(): void
    {
        $start = time();

        $this->assertTrue(ReminderService::isDue('start', $start, $start));
        $this->assertTrue(ReminderService::isDue('start', $start, $start + 600));
        $this->assertFalse(ReminderService::isDue('start', $start, $start + 601));
        $this->assertFalse(ReminderService::isDue('start', $start, $start - 1));
    }
}

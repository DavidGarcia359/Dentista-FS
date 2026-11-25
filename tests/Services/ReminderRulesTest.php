<?php

declare(strict_types=1);

namespace Tests\Services;

use DateTimeImmutable;
use Dental\Services\ReminderRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ReminderRulesTest extends TestCase
{
    public function testDueAtBeforeCutoffUsesPreviousDayBeforeTime(): void
    {
        $due = ReminderRules::dueAt('2026-11-25 10:30:00');

        $this->assertSame('2026-11-24 17:00:00', $due->format('Y-m-d H:i:s'));
    }

    public function testDueAtAtOrAfterCutoffUsesSameDayAfterTime(): void
    {
        $atCutoff = ReminderRules::dueAt('2026-11-25 12:00:00');
        $afterCutoff = ReminderRules::dueAt('2026-11-25 15:45:00');

        $this->assertSame('2026-11-25 08:00:00', $atCutoff->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-25 08:00:00', $afterCutoff->format('Y-m-d H:i:s'));
    }

    public function testDueAtRespectsCustomScheduleParameters(): void
    {
        $before = ReminderRules::dueAt('2026-11-25 11:00:00', '11:30', '18:15', '09:00');
        $after = ReminderRules::dueAt('2026-11-25 11:30:00', '11:30', '18:15', '09:00');

        $this->assertSame('2026-11-24 18:15:00', $before->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-25 09:00:00', $after->format('Y-m-d H:i:s'));
    }

    public function testIsDueReturnsTrueOnlyWithinSendWindowBeforeAppointment(): void
    {
        $appointment = '2026-11-25 10:00:00'; // dueAt: 2026-11-24 17:00:00

        $beforeDue = new DateTimeImmutable('2026-11-24 16:59:59');
        $exactDue = new DateTimeImmutable('2026-11-24 17:00:00');
        $duringWindow = new DateTimeImmutable('2026-11-25 09:00:00');
        $atStart = new DateTimeImmutable('2026-11-25 10:00:00');
        $afterStart = new DateTimeImmutable('2026-11-25 10:05:00');

        $this->assertFalse(ReminderRules::isDue($appointment, $beforeDue));
        $this->assertTrue(ReminderRules::isDue($appointment, $exactDue));
        $this->assertTrue(ReminderRules::isDue($appointment, $duringWindow));
        $this->assertFalse(ReminderRules::isDue($appointment, $atStart));
        $this->assertFalse(ReminderRules::isDue($appointment, $afterStart));
    }

    #[DataProvider('invalidOrDefaultSettingProvider')]
    public function testFromSettingFallsBackToDefaultsWhenNullOrInvalid(?string $json): void
    {
        $rule = ReminderRules::fromSetting($json);

        $this->assertSame([
            'cutoff' => ReminderRules::DEFAULT_CUTOFF,
            'before' => ReminderRules::DEFAULT_BEFORE,
            'after' => ReminderRules::DEFAULT_AFTER,
            'confirm' => ReminderRules::DEFAULT_CONFIRM_HOURS,
        ], $rule);
    }

    /**
     * @return array<string, array{0: ?string}>
     */
    public static function invalidOrDefaultSettingProvider(): array
    {
        return [
            'null' => [null],
            'empty' => [''],
            'malformed_json' => ['{bad-json'],
            'confirm_too_low' => ['{"confirm_hours": 0}'],
            'confirm_too_high' => ['{"confirm_hours": 49}'],
            'confirm_non_numeric' => ['{"confirm_hours": "abc"}'],
        ];
    }

    public function testFromSettingParsesValidCustomValues(): void
    {
        $json = json_encode([
            'cutoff_time' => '13:00',
            'previous_day_send_at' => '16:30',
            'same_day_send_at' => '07:45',
            'confirm_hours' => 12,
        ], JSON_THROW_ON_ERROR);

        $rule = ReminderRules::fromSetting($json);

        $this->assertSame([
            'cutoff' => '13:00',
            'before' => '16:30',
            'after' => '07:45',
            'confirm' => 12,
        ], $rule);
    }

    public function testConfirmBySubtractsHoursAndClampsMinimumToOneHour(): void
    {
        $normal = ReminderRules::confirmBy('2026-11-25 15:00:00', 6);
        $clampedZero = ReminderRules::confirmBy('2026-11-25 15:00:00', 0);
        $clampedNegative = ReminderRules::confirmBy('2026-11-25 15:00:00', -4);

        $this->assertSame('2026-11-25 09:00:00', $normal->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-25 14:00:00', $clampedZero->format('Y-m-d H:i:s'));
        $this->assertSame('2026-11-25 14:00:00', $clampedNegative->format('Y-m-d H:i:s'));
    }
}
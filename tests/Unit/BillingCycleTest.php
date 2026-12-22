<?php

namespace Tests\Unit;

use App\Support\BillingCycle;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BillingCycleTest extends TestCase
{
    /** @return array<string, array{int, string, string, string, string}> */
    public static function cycles(): array
    {
        return [
            'calendar month' => [1, '2026-11-15', '2026-11-01', '2026-11-30', '1 – 30 Nov 2026'],
            'leap February' => [1, '2028-02-10', '2028-02-01', '2028-02-29', '1 – 29 Feb 2028'],
            'before the start day' => [24, '2026-12-10', '2026-11-24', '2026-12-23', '24 Nov – 23 Dec 2026'],
            'on the start day' => [24, '2026-12-24', '2026-12-24', '2027-01-23', '24 Dec 2026 – 23 Jan 2027'],
            'tenth to ninth' => [10, '2026-12-09', '2026-11-10', '2026-12-09', '10 Nov – 9 Dec 2026'],
        ];
    }

    #[DataProvider('cycles')]
    public function test_returns_the_cycle_that_contains_a_date(int $day, string $date, string $start, string $end, string $label): void
    {
        $cycle = BillingCycle::containing($day, $date);

        $this->assertSame($start, $cycle->start->toDateString());
        $this->assertSame($end, $cycle->end->toDateString());
        $this->assertSame($label, $cycle->label());
    }

    public function test_next_and_previous_cycles_follow_on_without_gaps_or_overlap(): void
    {
        $cycle = BillingCycle::containing(24, '2026-12-10');

        $this->assertSame('2026-12-24', $cycle->next()->start->toDateString());
        $this->assertSame('2027-01-23', $cycle->next()->end->toDateString());
        $this->assertSame('2026-10-24', $cycle->previous()->start->toDateString());
        $this->assertSame('2026-11-23', $cycle->previous()->end->toDateString());
    }

    public function test_start_days_outside_1_to_28_fall_back_to_the_nearest_valid_day(): void
    {
        $this->assertSame(28, BillingCycle::containing(31, '2026-12-10')->day);
        $this->assertSame(1, BillingCycle::containing(0, '2026-12-10')->day);
    }
}

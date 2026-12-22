<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The Time page CSV export prices time at the same rate as the Time page summary. */
class TimeEntryExportTest extends TestCase
{
    use RefreshDatabase;

    private const RATE = 10;

    private const AMOUNT = 11;

    /** @return list<list<string>> the rows of a CSV download */
    private function csvRows(string $content): array
    {
        $stream = fopen('php://memory', 'r+');
        fwrite($stream, preg_replace('/^\xEF\xBB\xBF/', '', $content));
        rewind($stream);
        $rows = [];
        while (($row = fgetcsv($stream, escape: '\\')) !== false) {
            $rows[] = $row;
        }
        fclose($stream);

        return $rows;
    }

    /** @return array<string, array{array<string, mixed>, string, float}> project attributes, CSV rate, amount for 1.5 hours */
    public static function billingTypes(): array
    {
        return [
            'hourly' => [['billing_type' => 'hourly', 'hourly_rate' => 1000], '1000', 1500.0],
            'monthly hours, fee spread over the hours' => [
                ['billing_type' => 'monthly_hours', 'hourly_rate' => 0, 'monthly_fee' => 50000, 'monthly_hours' => 40], '1250', 1875.0,
            ],
            'monthly hours with its own hourly rate' => [
                ['billing_type' => 'monthly_hours', 'hourly_rate' => 1200, 'monthly_fee' => 50000, 'monthly_hours' => 40], '1200', 1800.0,
            ],
            'fixed cost, cost spread over the budget hours' => [
                ['billing_type' => 'fixed_cost', 'hourly_rate' => 0, 'fixed_cost' => 100000, 'budget_hours' => 30], '3333.33', 5000.0,
            ],
            'fixed cost without budget hours counts 50 hours' => [
                ['billing_type' => 'fixed_cost', 'hourly_rate' => 0, 'fixed_cost' => 100000, 'budget_hours' => null], '2000', 3000.0,
            ],
        ];
    }

    /** @param array<string, mixed> $project */
    #[DataProvider('billingTypes')]
    public function test_csv_rate_and_amount_match_the_time_page_summary(array $project, string $rate, float $amount): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = Project::factory()->create($project);
        TimeEntry::factory()->for($project)->lasting(90, '2026-12-10 09:00')->create();
        $query = ['period' => 'month', 'date' => '2026-12-10', 'project_id' => $project->id];
        $user = User::factory()->create();

        $page = $this->actingAs($user)->get(route('time.index', $query));
        $export = $this->actingAs($user)->get(route('time.export', $query));

        $page->assertOk();
        $this->assertSame($amount, $page->viewData('summary')['amount']);

        $export->assertOk();
        $row = $this->csvRows($export->streamedContent())[1];
        $this->assertSame($rate, $row[self::RATE]);
        $this->assertSame($amount, (float) $row[self::AMOUNT]);
    }

    public function test_csv_prices_non_billable_time_at_zero(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = Project::factory()->create(['billing_type' => 'monthly_hours', 'hourly_rate' => 0, 'monthly_fee' => 50000, 'monthly_hours' => 40]);
        TimeEntry::factory()->for($project)->nonBillable()->lasting(90, '2026-12-10 09:00')->create();

        $response = $this->actingAs(User::factory()->create())
            ->get(route('time.export', ['period' => 'month', 'date' => '2026-12-10']));

        $response->assertOk();
        $row = $this->csvRows($response->streamedContent())[1];
        $this->assertSame(['No', '0', '0'], [$row[9], $row[self::RATE], $row[self::AMOUNT]]);
    }
}

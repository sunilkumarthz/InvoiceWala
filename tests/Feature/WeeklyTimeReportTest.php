<?php

namespace Tests\Feature;

use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The weekly report on the Time page: weeks counted from the start date, hours and tasks per week, CSV. */
class WeeklyTimeReportTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<list<string>> the rows of a CSV download, cells with line breaks kept whole */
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

    public function test_weeks_start_on_the_from_date_and_sum_each_tasks_hours(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = Project::factory()->create();
        $otherProject = Project::factory()->create();
        // 2 Dec 2026 is a Wednesday, so the weeks are 2–8, 9–15 and 16–20 Dec.
        TimeEntry::factory()->for($project)->lasting(60, '2026-12-02 09:00')->create(['task' => 'Header fix']);
        TimeEntry::factory()->for($project)->lasting(30, '2026-12-08 23:00')->create(['task' => ' header  FIX ']);
        TimeEntry::factory()->for($project)->lasting(90, '2026-12-09 10:00')->create(['task' => 'Checkout']);
        TimeEntry::factory()->for($project)->lasting(45, '2026-12-20 10:00')->create(['task' => 'Deploy']);
        TimeEntry::factory()->for($project)->lasting(60, '2026-12-01 10:00')->create(['task' => 'Before the range']);
        TimeEntry::factory()->for($project)->lasting(60, '2026-12-21 10:00')->create(['task' => 'After the range']);
        TimeEntry::factory()->for($project)->lasting(60, '2026-12-10 10:00')->create(['task' => 'Deleted'])->delete();
        TimeEntry::factory()->for($otherProject)->lasting(60, '2026-12-10 10:00')->create(['task' => 'Other project']);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('time.weekly', ['from' => '2026-12-02', 'to' => '2026-12-20', 'project_id' => $project->id]));

        $response->assertOk()->assertSeeInOrder(['Week 1', '2 – 8 Dec 2026', 'Week 3', '16 – 20 Dec 2026', '5 days']);
        $weeks = $response->viewData('weeks');
        $this->assertSame(['2026-12-02', '2026-12-09', '2026-12-16'], array_map(fn (array $week) => $week['start']->toDateString(), $weeks));
        $this->assertSame(['2026-12-08', '2026-12-15', '2026-12-20'], array_map(fn (array $week) => $week['last']->toDateString(), $weeks));
        $this->assertSame([7, 7, 5], array_column($weeks, 'days'));
        $this->assertSame([5400, 5400, 2700], array_column($weeks, 'seconds'));
        $this->assertSame(
            [[['Header fix', 5400]], [['Checkout', 5400]], [['Deploy', 2700]]],
            array_map(fn (array $week) => array_map(fn (array $task) => [$task['task'], $task['seconds']], $week['tasks']), $weeks),
        );
    }

    public function test_csv_has_one_row_per_week_with_hours_and_tasks_then_a_total(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $site = Project::factory()->create(['name' => 'Site']);
        $app = Project::factory()->create(['name' => 'App']);
        TimeEntry::factory()->for($site)->lasting(90, '2026-12-02 09:00')->create(['task' => 'Header fix']);
        TimeEntry::factory()->for($app)->nonBillable()->lasting(30, '2026-12-03 09:00')->create(['task' => 'API docs']);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('time.weekly.export', ['from' => '2026-12-02', 'to' => '2026-12-15']));

        $response->assertOk()
            ->assertDownload('time-weekly-2026-12-02-to-2026-12-15.csv')
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertSame([
            ['Week', 'From', 'To', 'Days', 'Hours', 'Duration', 'Billable hours', 'Entries', 'Tasks'],
            ['1', '02/12/2026', '08/12/2026', '7', '2', '2:00', '1.5', '2', "Site: Header fix (1:30 h)\nApp: API docs (0:30 h)"],
            ['2', '09/12/2026', '15/12/2026', '7', '0', '0:00', '0', '0', ''],
            ['Total', '02/12/2026', '15/12/2026', '14', '2', '2:00', '1.5', '2', ''],
        ], $this->csvRows($response->streamedContent()));
    }

    public function test_csv_neutralises_a_task_that_starts_like_a_formula(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        TimeEntry::factory()->lasting(60, '2026-12-02 09:00')->create(['task' => '=HYPERLINK("http://x")']);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('time.weekly.export', ['from' => '2026-12-02', 'to' => '2026-12-08']));

        $this->assertSame('\'=HYPERLINK("http://x") (1:00 h)', $this->csvRows($response->streamedContent())[1][8]);
    }

    public function test_end_date_before_the_start_falls_back_to_a_one_day_report(): void
    {
        $this->travelTo('2026-12-18 12:00:00');

        $response = $this->actingAs(User::factory()->create())
            ->get(route('time.weekly', ['from' => '2026-12-10', 'to' => '2026-12-01']));

        $response->assertOk();
        $this->assertSame('2026-12-10', $response->viewData('report')->to->toDateString());
        $this->assertSame([1], array_column($response->viewData('weeks'), 'days'));
    }

    public function test_range_over_53_weeks_ends_after_53_weeks_with_a_notice(): void
    {
        $this->travelTo('2026-12-18 12:00:00');

        $response = $this->actingAs(User::factory()->create())
            ->get(route('time.weekly', ['from' => '2026-01-01', 'to' => '2030-12-31']));

        $response->assertOk()->assertSee('A report covers at most 53 weeks, so it ends on 6 Jan 2027.');
        $this->assertCount(53, $response->viewData('weeks'));
        $this->assertSame('2027-01-06', $response->viewData('report')->to->toDateString());
    }

    public function test_malformed_dates_and_array_values_fall_back_to_the_current_month(): void
    {
        $this->travelTo('2026-12-18 12:00:00');

        $response = $this->actingAs(User::factory()->create())->get('/time/weekly?from=nope&to[]=2026-12-05&project_id[]=1');

        $response->assertOk();
        $this->assertSame('2026-12-01', $response->viewData('report')->from->toDateString());
        $this->assertSame('2026-12-31', $response->viewData('report')->to->toDateString());
        $this->assertSame([7, 7, 7, 7, 3], array_column($response->viewData('weeks'), 'days'));
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('time.weekly'))->assertRedirect(route('login'));
        $this->get(route('time.weekly.export'))->assertRedirect(route('login'));
    }

    public function test_monday_week_csv_export_still_lists_the_weeks_entries(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        TimeEntry::factory()->lasting(60, '2026-12-14 09:00')->create(['task' => 'Monday work']);
        TimeEntry::factory()->lasting(60, '2026-12-13 09:00')->create(['task' => 'Sunday before']);

        $response = $this->actingAs(User::factory()->create())
            ->get(route('time.export', ['period' => 'week', 'date' => '2026-12-16']));

        $response->assertOk()->assertDownload('time-week-2026-12-14.csv');
        $rows = $this->csvRows($response->streamedContent());
        $this->assertCount(2, $rows);
        $this->assertSame('Monday work', $rows[1][7]);
    }
}

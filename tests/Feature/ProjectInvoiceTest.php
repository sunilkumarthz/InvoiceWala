<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Fixtures\InvoiceFixtureSeeder;
use Tests\TestCase;

/** The Bill time page: billing cycles, typed hours, and time that is already billed. */
class ProjectInvoiceTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private function project(array $attributes = []): Project
    {
        $this->seed(InvoiceFixtureSeeder::class);
        $this->user = User::first();

        return Project::factory()->create(array_merge(['client_id' => Client::first()->id, 'hourly_rate' => 1000], $attributes));
    }

    private function openPage(Project $project, array $query = []): TestResponse
    {
        return $this->actingAs($this->user)->get(route('projects.invoice', array_merge(['project' => $project], $query)))->assertOk();
    }

    /** Submits the page as it was shown, with hours typed for the lines. */
    private function createInvoice(Project $project, TestResponse $page, array $hours = []): TestResponse
    {
        return $this->actingAs($this->user)->post(route('projects.invoice.store', $project), array_merge($page->viewData('options'), [
            'is_gst' => 0,
            'fingerprint' => $page->viewData('fingerprint'),
            'hours' => $hours,
        ]));
    }

    /** @param  list<string>  $hidden */
    private function assertClockPreview(Invoice $invoice, string $clock, array $hidden): void
    {
        foreach (['classic', 'modern'] as $template) {
            $invoice->update(['template' => $template]);
            $this->actingAs($this->user)->get(route('invoices.preview', $invoice))
                ->assertOk()->assertSeeText($clock)->assertDontSeeText($hidden);
        }
    }

    public function test_page_opens_on_the_calendar_month_with_the_oldest_unbilled_time(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        TimeEntry::factory()->for($project)->lasting(60, '2026-11-05 10:00')->create();
        TimeEntry::factory()->for($project)->lasting(60, '2026-12-03 10:00')->create();

        $page = $this->openPage($project);

        $this->assertSame('2026-11-01', $page->viewData('options')['from']);
        $this->assertSame('2026-11-30', $page->viewData('options')['to']);
        $this->assertCount(1, $page->viewData('entries'));
        $this->assertSame(1, $page->viewData('outsideRange'));
    }

    public function test_page_opens_on_the_projects_own_billing_cycle(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project(['billing_cycle_day' => 24]);
        TimeEntry::factory()->for($project)->lasting(60, '2026-11-25 10:00')->create();
        TimeEntry::factory()->for($project)->lasting(60, '2026-12-23 10:00')->create();
        TimeEntry::factory()->for($project)->lasting(60, '2026-12-24 10:00')->create();

        $page = $this->openPage($project);

        $this->assertSame('2026-11-24', $page->viewData('options')['from']);
        $this->assertSame('2026-12-23', $page->viewData('options')['to']);
        $this->assertCount(2, $page->viewData('entries'));
        $page->assertSee('24 Nov – 23 Dec 2026');
    }

    public function test_custom_dates_override_the_billing_cycle(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        TimeEntry::factory()->for($project)->lasting(60, '2026-11-05 10:00')->create();
        TimeEntry::factory()->for($project)->lasting(60, '2026-11-20 10:00')->create();

        $page = $this->openPage($project, ['from' => '2026-11-10', 'to' => '2026-11-25']);

        $this->assertCount(1, $page->viewData('entries'));
        $page->assertSee('Custom dates');
    }

    public function test_the_draft_bills_actual_weekly_time_even_if_the_project_used_hourly_rounding(): void
    {
        $this->travelTo('2026-12-31 18:00:00');
        $project = $this->project(['name' => 'Acme Portal', 'rounding_minutes' => 60]);
        $dates = ['from' => '2026-11-25', 'to' => '2026-12-31'];
        for ($day = 0; $day < 20; $day++) {
            TimeEntry::factory()->for($project)->lasting(90, Carbon::parse('2026-11-25 09:00')->addDays($day))
                ->create(['task' => 'Design']);
        }
        TimeEntry::factory()->for($project)->create([
            'task' => 'Review', 'started_at' => '2026-12-31 09:00:00', 'ended_at' => '2026-12-31 13:34:05',
        ]);

        $weekly = $this->actingAs($this->user)->get(route('time.weekly', $dates + ['project_id' => $project->id]));
        $page = $this->openPage($project, $dates);

        $weekly->assertOk()->assertViewHas('total', 124445)
            ->assertSee(route('projects.invoice', ['project' => $project] + $dates));
        $page->assertViewHas('seconds', $weekly->viewData('total'))
            ->assertSeeText(['Design', 'Review', '34:34'])
            ->assertSee('value="34:34"', false)
            ->assertDontSeeText('Billing Rounding');
        $this->assertSame([34.57], array_column($page->viewData('lines'), 'qty'));

        $response = $this->createInvoice($project, $page);
        $invoice = Invoice::latest('id')->first();
        $response->assertRedirect(route('invoices.show', $invoice));
        $this->assertCount(1, $invoice->items);
        $description = $invoice->items->first()->description;
        $this->assertStringContainsString($project->name, $description);
        $this->assertStringNotContainsString('Design', $description);
        $this->assertStringNotContainsString('Review', $description);
        $this->assertSame(34570.0, $invoice->total);
        $this->assertStringContainsString('34:34 h tracked)', $invoice->remarks);
        $this->assertClockPreview($invoice, '34:34', ['34.57', 'Design', 'Review']);
    }

    public function test_hourly_draft_saves_one_editable_summary_even_from_an_old_per_entry_link(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project(['rounding_minutes' => 60]);
        TimeEntry::factory()->for($project)->lasting(77, '2026-12-02 10:00')->create(['task' => 'Design']);
        TimeEntry::factory()->for($project)->lasting(16, '2026-12-03 10:00')->create(['task' => 'Review']);
        $page = $this->openPage($project, ['grouping' => 'entry', 'exact_time' => 0]);
        $profile = $page->viewData('profiles')->firstWhere('id', '!=', $page->viewData('options')['profile_id']);
        $page->assertSee('name="description"', false)->assertDontSee('name="exact_time"', false);
        $this->assertSame('project', $page->viewData('options')['grouping']);
        $this->assertSame([1.55], array_column($page->viewData('lines'), 'qty'));

        $response = $this->post(route('projects.invoice.store', $project), [
            'profile_id' => $profile->id,
            'invoice_date' => '2026-12-15',
            'description' => 'December website maintenance',
            'durations' => [$page->viewData('lines')[0]['key'] => '1:45'],
            'rate' => '1200',
            'hsn_sac' => '998314',
            'is_gst' => 1,
            'gst_rate' => '12',
            'fingerprint' => $page->viewData('fingerprint'),
        ] + $page->viewData('options'));

        $invoice = Invoice::latest('id')->first();
        $response->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame($profile->id, $invoice->profile_id);
        $this->assertSame('2026-12-15', $invoice->invoice_date->toDateString());
        $this->assertCount(1, $invoice->items);
        $item = $invoice->items->first();
        $this->assertSame('December website maintenance', $item->description);
        $this->assertSame(1.75, $item->qty);
        $this->assertSame(1200.0, $item->rate);
        $this->assertSame('998314', $item->hsn_sac);
        $this->assertSame(12.0, $item->gst_rate);
        $this->assertSame(2352.0, $invoice->total);
        $this->assertStringContainsString('1:33 h tracked, billed as 1:45 h', $invoice->remarks);
        $this->assertSame(5580, (int) $invoice->timeEntries()->sum('duration_seconds'));
        $this->assertSame(60, $project->fresh()->rounding_minutes);
        $this->assertClockPreview($invoice, '1:45', ['1.75', 'Design', 'Review']);
    }

    public function test_preview_shows_a_single_hour_even_without_gst(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        TimeEntry::factory()->for($project)->lasting(60)->create(['task' => 'Internal planning']);
        $page = $this->openPage($project);

        $response = $this->createInvoice($project, $page);

        $invoice = Invoice::latest('id')->first();
        $response->assertRedirect(route('invoices.show', $invoice));
        $this->assertFalse($invoice->is_gst);
        $this->assertClockPreview($invoice, '1:00', ['Internal planning']);
    }

    public function test_stale_per_task_duration_edits_are_rejected_without_billing_any_logs(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $logs = TimeEntry::factory()->for($project);
        $design = $logs->lasting(60, '2026-12-02 09:00')->create(['task' => 'Design']);
        $review = $logs->lasting(30, '2026-12-03 09:00')->create(['task' => 'Review']);
        $page = $this->openPage($project);
        $invoices = Invoice::count();

        $response = $this->post(route('projects.invoice.store', $project), [
            'grouping' => 'task',
            'durations' => ['old-design' => '1:30', 'old-review' => '0:45'],
            'fingerprint' => $page->viewData('fingerprint'),
        ] + $page->viewData('options'));

        $response->assertRedirect()->assertSessionHas('error');
        $this->assertSame($invoices, Invoice::count());
        $this->assertNull($design->fresh()->invoice_id);
        $this->assertNull($review->fresh()->invoice_id);
    }

    public function test_an_overlong_summary_leaves_the_logs_unbilled(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $entry = TimeEntry::factory()->for($project)->create();
        $page = $this->openPage($project);
        $invoices = Invoice::count();

        $response = $this->post(route('projects.invoice.store', $project), [
            'description' => str_repeat('A', 1991),
            'fingerprint' => $page->viewData('fingerprint'),
        ] + $page->viewData('options'));

        $response->assertSessionHasErrors('description');
        $this->assertSame($invoices, Invoice::count());
        $this->assertNull($entry->fresh()->invoice_id);
    }

    #[TestWith(['34.60'])]
    #[TestWith(['34:60'])]
    public function test_clock_input_carries_sixty_minutes_without_rounding_decimal_quantities(string $typed): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        TimeEntry::factory()->for($project)->lasting(1020, '2026-12-01 05:00')->create();
        TimeEntry::factory()->for($project)->lasting(1056, '2026-12-02 05:00')->create();
        $page = $this->openPage($project, ['grouping' => 'project']);
        $line = $page->viewData('lines')[0];
        $this->assertSame(34.6, $line['qty']);
        $page->assertSeeText('34:36')->assertDontSeeText('34.60 h')
            ->assertSee('name="durations['.$line['key'].']"', false)->assertSee('value="34:36"', false);

        $response = $this->post(route('projects.invoice.store', $project), [
            'durations' => [$line['key'] => $typed],
            'fingerprint' => $page->viewData('fingerprint'),
        ] + $page->viewData('options'));

        $invoice = Invoice::latest('id')->first();
        $response->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame(35.0, $invoice->items->first()->qty);
        $this->assertSame(35000.0, $invoice->total);
        $this->assertStringContainsString('34:36 h tracked, billed as 35:00 h', $invoice->remarks);
    }

    public function test_unchanged_hourly_summary_preserves_seconds_that_carry_into_the_next_hour(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $logs = TimeEntry::factory()->for($project);
        $logs->create(['started_at' => '2026-12-01 09:00:00', 'ended_at' => '2026-12-01 09:29:40']);
        $logs->create(['started_at' => '2026-12-02 09:00:00', 'ended_at' => '2026-12-02 09:30:44']);
        $page = $this->openPage($project, ['grouping' => 'entry']);
        $page->assertSee('value="1:00"', false);

        $response = $this->post(route('projects.invoice.store', $project), [
            'durations' => [$page->viewData('lines')[0]['key'] => '1:00'],
            'fingerprint' => $page->viewData('fingerprint'),
        ] + $page->viewData('options'));

        $invoice = Invoice::latest('id')->first();
        $response->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame(1010.0, $invoice->total);
        $this->assertClockPreview($invoice, '1:00', ['1:01']);
    }

    #[TestWith(['-1:00'])]
    #[TestWith(['34:600'])]
    #[TestWith(['99999:60'])]
    public function test_invalid_clock_input_leaves_the_log_unbilled(string $typed): void
    {
        $project = $this->project();
        $entry = TimeEntry::factory()->for($project)->create();
        $page = $this->openPage($project);
        $key = $page->viewData('lines')[0]['key'];
        $this->post(route('projects.invoice.store', $project), [
            'durations' => [$key => $typed],
        ] + $page->viewData('options'))->assertSessionHasErrors('durations.'.$key);
        $this->assertNull($entry->fresh()->invoice_id);
    }

    #[TestWith([523, 568, 18.18])]
    #[TestWith([62, 122, 3.07])]
    public function test_non_hourly_projects_keep_grouping_options_and_bill_the_same_total(int $first, int $second, float $hours): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project(['billing_type' => Project::BILLING_MONTHLY_HOURS, 'rounding_minutes' => 60]);
        TimeEntry::factory()->for($project)->lasting($first, '2026-12-02 08:00')->create(['task' => 'Design']);
        TimeEntry::factory()->for($project)->lasting($second, '2026-12-03 08:00')->create(['task' => 'Review']);

        foreach (['task', 'day', 'entry', 'project'] as $grouping) {
            $page = $this->openPage($project, ['grouping' => $grouping]);
            $this->assertCount($grouping === 'project' ? 1 : 2, $page->viewData('lines'));
            $this->assertSame($hours, round(array_sum(array_column($page->viewData('lines'), 'qty')), 2));
        }
    }

    public function test_billed_time_is_left_out_and_the_page_moves_to_the_next_cycle(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $billed = TimeEntry::factory()->for($project)->lasting(60, '2026-11-05 10:00')->create();
        $billed->forceFill(['invoice_id' => Invoice::first()->id])->save();
        TimeEntry::factory()->for($project)->lasting(60, '2026-12-03 10:00')->create();

        $page = $this->openPage($project);

        $this->assertSame('2026-12-01', $page->viewData('options')['from']);
        $this->assertSame('2026-12-31', $page->viewData('options')['to']);
        $this->assertCount(1, $page->viewData('entries'));
        $this->assertSame(0, $page->viewData('outsideRange'));
    }

    public function test_typed_hours_replace_the_tracked_hours_on_the_invoice(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $first = TimeEntry::factory()->for($project)->lasting(90, '2026-11-05 10:00')->create(['task' => 'Design']);
        $second = TimeEntry::factory()->for($project)->lasting(120, '2026-11-06 10:00')->create(['task' => 'Design']);
        $page = $this->openPage($project);
        $line = $page->viewData('lines')[0];

        $response = $this->createInvoice($project, $page, [$line['key'] => '4']);

        $invoice = Invoice::latest('id')->first();
        $response->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame(3.5, $line['qty']);
        $this->assertSame(4.0, $invoice->items()->first()->qty);
        $this->assertSame(4000.0, $invoice->total);
        $this->assertStringContainsString('3:30 h tracked, billed as 4.00 h', $invoice->remarks);
        $this->assertSame($invoice->id, $first->fresh()->invoice_id);
        $this->assertSame($invoice->id, $second->fresh()->invoice_id);
    }

    public function test_invoice_is_not_created_when_the_time_changed_after_the_page_opened(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $shown = TimeEntry::factory()->for($project)->lasting(60, '2026-11-05 10:00')->create();
        $page = $this->openPage($project);
        $invoices = Invoice::count();
        $synced = TimeEntry::factory()->for($project)->lasting(60, '2026-11-06 10:00')->create();

        $response = $this->createInvoice($project, $page);

        $response->assertRedirect()->assertSessionHas('error', 'The tracked time for these dates changed after this page was opened. Check the lines again, then create the invoice.');
        $this->assertSame($invoices, Invoice::count());
        $this->assertNull($shown->fresh()->invoice_id);
        $this->assertNull($synced->fresh()->invoice_id);
    }

    public function test_negative_hours_are_rejected_and_nothing_is_billed(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $entry = TimeEntry::factory()->for($project)->lasting(60, '2026-11-05 10:00')->create();
        $page = $this->openPage($project);
        $key = $page->viewData('lines')[0]['key'];
        $invoices = Invoice::count();

        $response = $this->createInvoice($project, $page, [$key => '-1']);

        $response->assertSessionHasErrors(['hours.'.$key => 'Hours cannot be negative.']);
        $this->assertSame($invoices, Invoice::count());
        $this->assertNull($entry->fresh()->invoice_id);
    }

    public function test_project_form_saves_the_billing_cycle_day(): void
    {
        $project = $this->project();

        $this->actingAs($this->user)->put(route('projects.update', $project), [
            'client_id' => $project->client_id, 'name' => $project->name, 'billing_type' => 'hourly',
            'hourly_rate' => 1000, 'status' => 'active', 'billing_cycle_day' => 24,
        ])->assertRedirect(route('projects.show', $project));

        $this->assertSame(24, $project->fresh()->billing_cycle_day);
    }

    public function test_project_form_rejects_a_billing_cycle_day_after_the_28th(): void
    {
        $project = $this->project();

        $this->actingAs($this->user)->put(route('projects.update', $project), [
            'client_id' => $project->client_id, 'name' => $project->name, 'billing_type' => 'hourly',
            'hourly_rate' => 1000, 'status' => 'active', 'billing_cycle_day' => 29,
        ])->assertSessionHasErrors(['billing_cycle_day' => 'The billing cycle day field must be between 1 and 28.']);

        $this->assertSame(1, $project->fresh()->billing_cycle_day);
    }

    public function test_hourly_draft_bills_only_selected_logs_even_when_they_share_a_task(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $logs = TimeEntry::factory()->for($project)->state(['task' => 'Design']);
        $first = $logs->lasting(60, '2026-12-01 09:00')->create();
        $skipped = $logs->lasting(120, '2026-12-02 09:00')->create();
        $last = $logs->lasting(30, '2026-12-03 09:00')->create();
        $selection = $first->id.','.$last->id;

        $page = $this->openPage($project, ['entry_ids' => $selection]);

        $this->assertSame([$first->id, $last->id], $page->viewData('entries')->modelKeys());
        $this->assertSame($selection, $page->viewData('options')['entry_ids']);
        $this->assertStringNotContainsString('entry_ids', $page->viewData('cycleLinks')['next']);
        $this->assertSame([1.5], array_column($page->viewData('lines'), 'qty'));
        $page->assertViewHas('outsideRange', 0)->assertViewHas('seconds', 5400);

        $response = $this->createInvoice($project, $page);
        $invoice = Invoice::latest('id')->first();
        $response->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame(1500.0, $invoice->total);
        $this->assertSame($invoice->id, $first->fresh()->invoice_id);
        $this->assertSame($invoice->id, $last->fresh()->invoice_id);
        $this->assertNull($skipped->fresh()->invoice_id);

        $remaining = $this->openPage($project);
        $remaining->assertSeeText(['01 Dec 2026 09:00 – 03 Dec 2026 09:30', '2 logs · 1:30 h', $invoice->number]);
        $this->assertSame([$skipped->id], $remaining->viewData('entries')->modelKeys());
    }

    public function test_selecting_logs_on_the_open_hourly_page_bills_only_that_subset_without_reloading(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $logs = TimeEntry::factory()->for($project);
        $first = $logs->lasting(45, '2026-12-01 09:00')->create(['task' => 'Design']);
        $skipped = $logs->lasting(90, '2026-12-02 09:00')->create(['task' => 'Research']);
        $last = $logs->lasting(30, '2026-12-03 09:00')->create(['task' => 'Review']);
        $page = $this->openPage($project);
        $page->assertViewHas('seconds', 9900);

        $response = $this->post(route('projects.invoice.store', $project), [
            'entry_ids' => $first->id.','.$last->id,
            'fingerprint' => $page->viewData('fingerprint'),
        ] + $page->viewData('options'));

        $invoice = Invoice::latest('id')->first();
        $response->assertRedirect(route('invoices.show', $invoice));
        $this->assertSame([1.25], $invoice->items->pluck('qty')->all());
        $this->assertSame(1250.0, $invoice->total);
        $this->assertSame([$first->id, $last->id], $invoice->timeEntries()->orderBy('id')->pluck('id')->all());
        $this->assertNull($skipped->fresh()->invoice_id);
    }

    public function test_hourly_log_list_links_billed_time_and_only_offers_eligible_logs_for_selection(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $invoice = Invoice::where('type', 'invoice')->firstOrFail();
        $logs = TimeEntry::factory()->for($project);
        $eligible = $logs->lasting(60, '2026-12-01 09:00')->create();
        $logs->for($invoice)->lasting(60, '2026-12-02 09:00')->create(['task' => 'Paid work']);
        $logs->nonBillable()->create(['task' => 'Internal meeting']);
        $logs->running()->create(['task' => 'In progress']);

        $page = $this->openPage($project);

        $page->assertSeeText(['Paid work', $invoice->number, 'Internal meeting', 'In progress'])
            ->assertSee('href="'.route('invoices.show', $invoice).'"', false);
        $document = new \DOMDocument;
        $document->loadHTML($page->getContent(), LIBXML_NOERROR | LIBXML_NONET);
        $checkboxes = (new \DOMXPath($document))->query('//input[@data-bill-entry and not(@disabled)]');
        $this->assertCount(1, $checkboxes);
        $this->assertSame((string) $eligible->id, $checkboxes->item(0)->getAttribute('value'));
    }

    public function test_changed_selected_log_stops_the_draft_without_billing_other_logs(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $chosen = TimeEntry::factory()->for($project)->create();
        $other = TimeEntry::factory()->for($project)->lasting(60, '2026-12-01 09:00')->create();
        $page = $this->openPage($project, ['entry_ids' => (string) $chosen->id]);
        $chosen->update(['ended_at' => $chosen->ended_at->addMinutes(15)]);
        $invoices = Invoice::count();

        $response = $this->createInvoice($project, $page);

        $response->assertRedirect()->assertSessionHas('error');
        $this->assertSame($invoices, Invoice::count());
        $this->assertNull($chosen->fresh()->invoice_id);
        $this->assertNull($other->fresh()->invoice_id);
    }

    #[TestWith([''])]
    #[TestWith(['invalid'])]
    public function test_empty_or_invalid_selection_never_bills_all_logs(string $selection): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $log = TimeEntry::factory()->for($project)->create();
        $page = $this->openPage($project);
        $invoices = Invoice::count();

        $response = $this->post(route('projects.invoice.store', $project), [
            'entry_ids' => $selection, 'fingerprint' => $page->viewData('fingerprint'),
        ] + $page->viewData('options'));

        $response->assertRedirect()->assertSessionHasErrors('entry_ids');
        $this->assertSame($invoices, Invoice::count());
        $this->assertNull($log->fresh()->invoice_id);
    }

    public function test_selection_with_a_log_from_another_project_rejects_the_whole_draft(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project();
        $log = TimeEntry::factory()->for($project)->create();
        $foreign = TimeEntry::factory()->create();
        $page = $this->openPage($project);
        $invoices = Invoice::count();

        $response = $this->post(route('projects.invoice.store', $project), [
            'entry_ids' => $log->id.','.$foreign->id,
            'fingerprint' => $page->viewData('fingerprint'),
        ] + $page->viewData('options'));

        $response->assertRedirect()->assertSessionHas('error');
        $this->assertSame($invoices, Invoice::count());
        $this->assertNull($log->fresh()->invoice_id);
        $this->assertNull($foreign->fresh()->invoice_id);
    }

    public function test_non_hourly_projects_reject_partial_log_selection(): void
    {
        $this->travelTo('2026-12-18 12:00:00');
        $project = $this->project(['billing_type' => Project::BILLING_FIXED_COST]);
        $logs = TimeEntry::factory()->for($project)->count(2)->create();
        $page = $this->openPage($project);
        $invoices = Invoice::count();

        $response = $this->post(route('projects.invoice.store', $project), [
            'entry_ids' => (string) $logs->first()->id,
            'fingerprint' => $page->viewData('fingerprint'),
        ] + $page->viewData('options'));

        $response->assertRedirect()->assertSessionHasErrors('entry_ids');
        $this->assertSame($invoices, Invoice::count());
        $this->assertSame(2, $project->timeEntries()->unbilled()->count());
    }
}

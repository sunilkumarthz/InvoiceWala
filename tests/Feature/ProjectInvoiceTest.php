<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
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
}

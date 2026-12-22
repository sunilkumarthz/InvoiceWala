<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use App\Support\DueDate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Fixtures\InvoiceFixtureSeeder;
use Tests\TestCase;

class DueDateTest extends TestCase
{
    use RefreshDatabase;

    public function test_due_date_is_one_week_later_and_never_on_a_weekend(): void
    {
        $this->assertSame('2026-11-02', DueDate::from('2026-10-26')->toDateString()); // Mon -> Mon
        $this->assertSame('2026-11-06', DueDate::from('2026-10-30')->toDateString()); // Fri -> Fri
        $this->assertSame('2026-11-09', DueDate::from('2026-10-31')->toDateString()); // Sat -> Sat, moved to Mon
        $this->assertSame('2026-11-09', DueDate::from('2026-11-01')->toDateString()); // Sun -> Sun, moved to Mon
        for ($d = Carbon::parse('2026-01-01'); $d->year === 2026; $d->addDay()) {
            $this->assertFalse(DueDate::from($d)->isWeekend(), $d->toDateString());
        }
    }

    public function test_convert_with_po_number_and_date_sets_due_date(): void
    {
        $this->seed(InvoiceFixtureSeeder::class);
        $user = User::first();
        $proforma = Invoice::where('type', 'proforma')->first();
        Invoice::where('converted_from_id', $proforma->id)->delete();

        $this->actingAs($user)->post(route('invoices.convert', $proforma), [
            'po_number' => 'PO-2002', 'invoice_date' => '2026-10-31',
        ])->assertRedirect()->assertSessionHas('success');

        $final = Invoice::where('converted_from_id', $proforma->id)->firstOrFail();
        $this->assertSame('PO-2002', $final->po_number);
        $this->assertSame('2026-10-31', $final->invoice_date->toDateString());
        $this->assertSame('2026-11-09', $final->due_date->toDateString());
        $this->assertSame($proforma->number, $final->number);
        $this->assertSame('draft', $final->status);
        $this->assertSame('sent', $proforma->fresh()->status);
    }

    public function test_converted_invoice_can_be_edited_and_saved(): void
    {
        $this->seed(InvoiceFixtureSeeder::class);
        $user = User::first();
        $proforma = Invoice::where('type', 'proforma')->first();
        Invoice::where('converted_from_id', $proforma->id)->delete();
        [$final] = $proforma->convertToFinal('PO-1', '2026-10-26');

        $this->actingAs($user)->get(route('invoices.edit', $final))->assertOk()->assertSee('id="dueDefault"', false);

        $items = $final->items->map(fn ($i) => $i->only(['description', 'hsn_sac', 'qty', 'rate', 'gst_rate', 'cess_rate']))->all();
        $this->actingAs($user)->put(route('invoices.update', $final), [
            'profile_id' => $final->profile_id, 'client_id' => $final->client_id, 'type' => $final->type, 'title' => $final->title,
            'template' => $final->template, 'number' => $final->number, 'invoice_date' => '2026-10-26', 'due_date' => '2026-11-02',
            'po_number' => 'PO-2002', 'status' => 'sent', 'is_gst' => $final->is_gst ? 1 : 0, 'show_signature' => 1, 'items' => $items,
        ])->assertSessionHasNoErrors()->assertRedirect(route('invoices.show', $final));

        $final->refresh();
        $this->assertSame('PO-2002', $final->po_number);
        $this->assertSame('sent', $final->status);
        $this->assertSame('2026-11-02', $final->due_date->toDateString());
    }

    public function test_new_invoice_form_suggests_due_date(): void
    {
        $this->seed(InvoiceFixtureSeeder::class);
        $this->actingAs(User::first())->get(route('invoices.create'))->assertOk()
            ->assertSee('name="due_date" id="due_date" value="'.DueDate::from(today())->toDateString().'"', false);
    }
}

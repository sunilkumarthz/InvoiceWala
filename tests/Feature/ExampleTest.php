<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Fixtures\InvoiceFixtureSeeder;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    private function seedApp(): User
    {
        $this->seed(InvoiceFixtureSeeder::class);

        return User::first();
    }

    public function test_root_shows_login_for_guests(): void
    {
        $this->get('/')->assertRedirect(route('login'));
        $this->get(route('login'))->assertOk()->assertSee('Login');
        $this->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_user_can_login_and_logout(): void
    {
        $this->seedApp();
        $this->post(route('login.attempt'), ['email' => 'admin@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post(route('login.attempt'), ['email' => 'admin@example.com', 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->get('/')->assertRedirect(route('dashboard'));
        $this->post(route('logout'))->assertRedirect(route('login'));
    }

    public function test_all_pages_render(): void
    {
        $user = $this->seedApp();
        $invoice = Invoice::first();
        $client = Client::first();
        $business = Profile::first();

        foreach ([
            route('dashboard'), route('invoices.index'), route('invoices.create'), route('invoices.show', $invoice),
            route('invoices.edit', $invoice), route('invoices.preview', $invoice), route('invoices.create', ['from' => $invoice->id]),
            route('invoices.index', ['status' => 'overdue', 'q' => 'SS']), route('clients.index'), route('clients.create'),
            route('clients.show', $client), route('clients.edit', $client), route('businesses.index'), route('businesses.create'),
            route('businesses.edit', $business), route('account'),
        ] as $url) {
            $this->actingAs($user)->get($url)->assertOk();
        }
        foreach (Invoice::all() as $inv) {
            $this->actingAs($user)->get(route('invoices.preview', $inv))->assertOk()->assertSee($inv->number);
        }
    }

    public function test_pdf_download(): void
    {
        $user = $this->seedApp();
        foreach (Invoice::all() as $inv) {
            $res = $this->actingAs($user)->get(route('invoices.pdf', $inv));
            $res->assertOk()->assertHeader('content-type', 'application/pdf');
            $this->assertStringStartsWith('%PDF', $res->getContent());
        }
        $this->actingAs($user)->get(route('invoices.export'))->assertOk();
    }

    public function test_intra_state_gst_invoice_uses_cgst_sgst_and_increments_number(): void
    {
        $user = $this->seedApp();
        $profile = Profile::where('name', 'Example Consulting')->first();
        $client = Client::create(['name' => 'Jaipur Co', 'state' => 'Rajasthan', 'gstin' => '08ABCDE1234F1Z5']);
        $number = $profile->suggestedNumber(today());

        $this->actingAs($user)->post(route('invoices.store'), [
            'profile_id' => $profile->id, 'client_id' => $client->id, 'type' => 'tax_invoice', 'title' => 'TAX INVOICE',
            'template' => 'classic', 'number' => $number, 'invoice_date' => today()->toDateString(), 'status' => 'draft',
            'is_gst' => 1, 'show_signature' => 1,
            'items' => [
                ['description' => 'Website development', 'hsn_sac' => '998314', 'qty' => 2, 'rate' => 10000, 'gst_rate' => 18, 'cess_rate' => 0],
                ['description' => 'Hosting', 'qty' => 1, 'rate' => 999.5, 'gst_rate' => 18],
            ],
        ])->assertRedirect()->assertSessionHasNoErrors();

        $inv = Invoice::where('number', $number)->first();
        $this->assertSame('cgst_sgst', $inv->tax_type);
        $this->assertSame('Rajasthan', $inv->place_of_supply);
        $this->assertEquals(20999.5, $inv->subtotal);
        $this->assertEquals(1889.96, $inv->cgst_total);
        $this->assertEquals(1889.95, $inv->sgst_total);
        $this->assertEquals(0, $inv->igst_total);
        $this->assertEquals(24779.41, $inv->total);
        $this->assertSame(4, $profile->fresh()->next_number);

        $this->actingAs($user)->get(route('invoices.pdf', $inv))->assertOk();
        $this->actingAs($user)->get(route('invoices.preview', $inv))->assertSee('CGST')->assertSee('SGST');

        // Same number for same business + type is rejected
        $this->actingAs($user)->post(route('invoices.store'), [
            'profile_id' => $profile->id, 'client_id' => $client->id, 'type' => 'tax_invoice', 'title' => 'TAX INVOICE',
            'template' => 'classic', 'number' => $number, 'invoice_date' => today()->toDateString(), 'status' => 'draft',
            'items' => [['description' => 'x', 'qty' => 1, 'rate' => 1]],
        ])->assertSessionHasErrors('number');
    }

    public function test_inter_state_gst_uses_igst_and_modern_layout_renders_tax(): void
    {
        $user = $this->seedApp();
        $profile = Profile::where('name', 'Acme Web Studio')->first();
        $client = Client::where('state', 'Haryana')->first();

        $this->actingAs($user)->post(route('invoices.store'), [
            'profile_id' => $profile->id, 'client_id' => $client->id, 'type' => 'invoice', 'title' => 'INVOICE',
            'template' => 'modern', 'number' => 'T-1', 'invoice_date' => today()->toDateString(), 'status' => 'sent',
            'is_gst' => 1, 'round_off_enabled' => 1,
            'items' => [['description' => 'Support', 'qty' => 1, 'rate' => 1001, 'gst_rate' => 18, 'cess_rate' => 1]],
        ])->assertSessionHasNoErrors();

        $inv = Invoice::where('number', 'T-1')->first();
        $this->assertSame('igst', $inv->tax_type);
        $this->assertEquals(180.18, $inv->igst_total);
        $this->assertEquals(10.01, $inv->cess_total);
        $this->assertEquals(1191.0, $inv->total);
        $this->assertEquals(-0.19, $inv->round_off);
        $this->actingAs($user)->get(route('invoices.preview', $inv))->assertSee('IGST @ 18%');
    }

    public function test_convert_proforma_status_and_delete(): void
    {
        $user = $this->seedApp();
        $proforma = Invoice::where('type', 'proforma')->first();
        // seeded proforma is already linked to the seeded invoice
        $this->actingAs($user)->post(route('invoices.convert', $proforma))->assertSessionHas('error');

        Invoice::where('converted_from_id', $proforma->id)->delete();
        $this->actingAs($user)->post(route('invoices.convert', $proforma))->assertRedirect();
        $new = Invoice::where('converted_from_id', $proforma->id)->first();
        $this->assertSame('invoice', $new->type);
        $this->assertSame($proforma->number, $new->number);
        $this->assertCount(1, $new->items);

        $this->actingAs($user)->patch(route('invoices.status', $new), ['status' => 'paid'])->assertRedirect();
        $this->assertSame('paid', $new->fresh()->status);
        $this->assertNotNull($new->fresh()->paid_at);

        $this->actingAs($user)->delete(route('invoices.destroy', $new))->assertRedirect(route('invoices.index'));
        $this->assertNull(Invoice::find($new->id));
    }

    public function test_clients_and_businesses_crud(): void
    {
        $user = $this->seedApp();
        $this->actingAs($user)->post(route('clients.store'), ['name' => 'Acme', 'gstin' => '27aaaaa0000a1z5'])->assertRedirect();
        $acme = Client::where('name', 'Acme')->first();
        $this->assertSame('Maharashtra', $acme->state);
        $this->assertSame('27AAAAA0000A1Z5', $acme->gstin);

        $this->actingAs($user)->postJson(route('clients.store'), ['name' => 'Quick'])->assertOk()->assertJsonPath('name', 'Quick');
        $this->actingAs($user)->delete(route('clients.destroy', $acme))->assertRedirect();
        $this->assertNull(Client::find($acme->id));

        // client with invoices cannot be deleted
        $used = Invoice::first()->client;
        $this->actingAs($user)->delete(route('clients.destroy', $used))->assertSessionHas('error');

        $this->actingAs($user)->post(route('businesses.store'), [
            'name' => 'New Biz', 'state' => 'Delhi', 'number_format' => 'NB-{NNN}', 'next_number' => 5, 'default_template' => 'classic',
        ])->assertRedirect(route('businesses.index'));
        $this->assertSame('NB-005', Profile::where('name', 'New Biz')->first()->suggestedNumber());
    }

    public function test_proforma_and_invoice_are_managed_as_one(): void
    {
        $user = $this->seedApp();
        $proforma = Invoice::where('type', 'proforma')->first();
        $final = Invoice::where('converted_from_id', $proforma->id)->first();

        // list: AC-11/25-26 appears as one row, marked "with proforma"; total is not doubled
        $html = $this->actingAs($user)->get(route('invoices.index'))->assertOk()->getContent();
        $this->assertSame(1, substr_count($html, 'data-href="'.route('invoices.show', $final).'"'));
        $this->assertStringNotContainsString(route('invoices.show', $proforma).'"', $html);
        $this->assertStringContainsString('with proforma', $html);
        $this->assertStringContainsString('<strong>2</strong> documents', $html);
        $this->assertStringContainsString('₹83,000.00', $html); // 75,000 + 8,000, proforma not counted

        // filtering by type=proforma still finds it
        $this->actingAs($user)->get(route('invoices.index', ['type' => 'proforma']))
            ->assertSee(route('invoices.show', $proforma), false);

        // detail page: both documents as tabs, from either id; the requested one is active
        foreach ([$final, $proforma] as $doc) {
            $this->actingAs($user)->get(route('invoices.show', $doc))->assertOk()
                ->assertSee('id="tab-proforma"', false)->assertSee('id="tab-invoice"', false)
                ->assertSee(route('invoices.pdf', $proforma), false)
                ->assertSee(route('invoices.pdf', $final), false)
                ->assertSee('src="'.route('invoices.preview', $doc).'"', false);
        }

        // dashboard and client page list it once
        $this->actingAs($user)->get(route('dashboard'))->assertDontSee(route('invoices.show', $proforma).'\'', false);

        // proforma without a final invoice: Invoice tab offers conversion
        $final->delete();
        $this->actingAs($user)->get(route('invoices.show', $proforma))->assertOk()
            ->assertSee('Not created yet')->assertSee(route('invoices.convert', $proforma), false);
        $this->actingAs($user)->get(route('invoices.index'))->assertSee(route('invoices.show', $proforma), false);

        // a plain invoice has no tabs
        $tax = Invoice::where('type', 'tax_invoice')->first();
        $this->actingAs($user)->get(route('invoices.show', $tax))->assertOk()->assertDontSee('id="tab-proforma"', false);
    }

    public function test_account_password_change(): void
    {
        $user = $this->seedApp();
        $this->actingAs($user)->put(route('account.update'), [
            'name' => 'Admin', 'email' => 'admin@example.com', 'current_password' => 'password',
            'password' => 'newpass123', 'password_confirmation' => 'newpass123',
        ])->assertSessionHasNoErrors();
        $this->post(route('logout'));
        $this->post(route('login.attempt'), ['email' => 'admin@example.com', 'password' => 'newpass123'])->assertRedirect(route('dashboard'));
    }
}

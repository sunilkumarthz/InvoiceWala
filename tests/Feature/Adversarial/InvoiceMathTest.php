<?php

namespace Tests\Feature\Adversarial;

use App\Models\ApiToken;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Profile;
use App\Models\User;
use App\Support\DueDate;
use App\Support\InvoiceCalculator;
use App\Support\InvoiceNumber;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Fixtures\InvoiceFixtureSeeder;
use Tests\TestCase;

/** Money, GST, numbering and date edge cases. */
class InvoiceMathTest extends TestCase
{
    use RefreshDatabase;

    private function user(): User
    {
        $this->seed(InvoiceFixtureSeeder::class);

        return User::first();
    }

    /** A valid form payload for the web invoice form. */
    private function payload(array $items, array $extra = []): array
    {
        $profile = Profile::first();

        return $extra + [
            'profile_id' => $profile->id, 'client_id' => Client::first()->id, 'type' => 'invoice', 'title' => 'INVOICE',
            'template' => 'modern', 'number' => 'T-'.uniqid(), 'invoice_date' => '2026-11-02', 'due_date' => '2026-11-09',
            'status' => 'draft', 'items' => $items,
        ];
    }

    /** Exact paise arithmetic with bcmath, rounding half up, as a reference for the float code. */
    private function exactAmount(string $qty, string $rate): string
    {
        $product = bcmul($qty, $rate, 6);

        return bcadd($product, bccomp($product, '0', 6) >= 0 ? '0.005' : '-0.005', 2);
    }

    public function test_line_amounts_match_exact_decimal_math(): void
    {
        mt_srand(2026);
        for ($i = 0; $i < 2000; $i++) {
            $qty = number_format(mt_rand(0, 99999) / 100, 2, '.', '');
            $rate = number_format(mt_rand(0, 99999999) / 100, 2, '.', '');
            $item = InvoiceCalculator::calculate([['qty' => $qty, 'rate' => $rate, 'gst_rate' => 18]], true, 'Rajasthan', 'Rajasthan')['items'][0];

            $this->assertSame($this->exactAmount($qty, $rate), number_format($item['amount'], 2, '.', ''), "$qty × $rate");
            // CGST + SGST always add up to the full tax, to the paisa.
            $this->assertSame(
                number_format(round($item['amount'] * 0.18, 2), 2, '.', ''),
                number_format($item['cgst'] + $item['sgst'], 2, '.', ''),
            );
        }
    }

    public function test_classic_float_traps_round_correctly(): void
    {
        $cases = [
            ['0.57', '100', '57.00'],
            ['1.1', '1.1', '1.21'],
            ['0.1', '0.7', '0.07'],
            ['3', '33.33', '99.99'],
            ['2.5', '99.99', '249.98'],   // 249.975 rounds half up
            ['1.15', '100', '115.00'],
            ['0.29', '100', '29.00'],
        ];
        foreach ($cases as [$qty, $rate, $expected]) {
            $amount = InvoiceCalculator::calculate([['qty' => $qty, 'rate' => $rate]], false, null, null)['items'][0]['amount'];
            $this->assertSame($expected, number_format($amount, 2, '.', ''), "$qty × $rate");
        }
    }

    public function test_stored_quantity_and_rate_multiply_to_the_stored_amount(): void
    {
        // The qty and rate columns keep two decimals. The amount must be worked out from the
        // values that are stored and printed, or "1.13 × 100.00" would show 112.50.
        $item = InvoiceCalculator::calculate([['qty' => '1.125', 'rate' => '100.005', 'gst_rate' => '18.125']], true, 'Rajasthan', 'Delhi')['items'][0];

        $this->assertSame(round($item['qty'], 2), $item['qty']);
        $this->assertSame(round($item['rate'], 2), $item['rate']);
        $this->assertSame(round($item['gst_rate'], 2), $item['gst_rate']);
        $this->assertSame(round($item['qty'] * $item['rate'], 2), $item['amount']);
        $this->assertSame(round($item['amount'] * $item['gst_rate'] / 100, 2), $item['igst']);
    }

    public function test_gst_split_of_an_odd_paisa_and_round_off(): void
    {
        $calc = InvoiceCalculator::calculate([['qty' => 1, 'rate' => '0.05', 'gst_rate' => 18]], true, 'Rajasthan', 'rajasthan ');
        $this->assertSame('cgst_sgst', $calc['totals']['tax_type']);
        $this->assertSame(0.01, $calc['totals']['cgst_total'] + $calc['totals']['sgst_total']);

        $up = InvoiceCalculator::calculate([['qty' => 1, 'rate' => '100.50']], false, null, null, true)['totals'];
        $this->assertSame([0.5, 101.0], [$up['round_off'], $up['total']]);
        $down = InvoiceCalculator::calculate([['qty' => 1, 'rate' => '100.49']], false, null, null, true)['totals'];
        $this->assertSame([-0.49, 100.0], [$down['round_off'], $down['total']]);

        $zero = InvoiceCalculator::calculate([['qty' => 0, 'rate' => 5000, 'gst_rate' => 18]], true, 'Rajasthan', 'Delhi')['totals'];
        $this->assertSame(0.0, (float) $zero['total']);
    }

    public function test_totals_too_large_for_the_database_are_refused(): void
    {
        $user = $this->user();
        // 999,999,999 × 999,999,999,999 does not fit a DECIMAL(14,2) column (MySQL would fail with a 500).
        $this->actingAs($user)->post(route('invoices.store'), $this->payload([
            ['description' => 'Huge', 'qty' => 999999999, 'rate' => 999999999999],
        ]))->assertSessionHasErrors('items');

        // Two huge lines that cancel out still overflow the line amount column.
        $this->actingAs($user)->post(route('invoices.store'), $this->payload([
            ['description' => 'Plus', 'qty' => 999999, 'rate' => 999999999999],
            ['description' => 'Minus', 'qty' => 999999, 'rate' => -999999999999],
        ]))->assertSessionHasErrors('items');

        $this->assertSame(3, Invoice::count());
    }

    public function test_negative_invoice_total_is_refused_but_discount_lines_work(): void
    {
        $user = $this->user();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload([
            ['description' => 'Discount', 'qty' => 1, 'rate' => -500],
        ]))->assertSessionHasErrors('items');

        $this->actingAs($user)->post(route('invoices.store'), $this->payload([
            ['description' => 'Work', 'qty' => 1, 'rate' => 1000],
            ['description' => 'Discount', 'qty' => 1, 'rate' => -250],
        ]))->assertSessionHasNoErrors();
        $this->assertSame(750.0, Invoice::latest('id')->first()->total);
    }

    public function test_indian_grouping_and_amount_in_words(): void
    {
        $this->assertSame('0.00', Money::inr(0));
        $this->assertSame('999.00', Money::inr(999));
        $this->assertSame('1,000.00', Money::inr(1000));
        $this->assertSame('1,00,000.00', Money::inr(100000));
        $this->assertSame('12,34,567.50', Money::inr(1234567.5));
        $this->assertSame('9,99,99,99,99,999.99', Money::inr('999999999999.99'));
        $this->assertSame('-1,234.50', Money::inr(-1234.5));
        $this->assertSame('0.00', Money::inr(-0.004), 'No "-0.00" for amounts that round to zero.');
        $this->assertSame('1,00,000', Money::short(100000));

        $this->assertSame('Zero rupees only', Money::words(0));
        $this->assertSame('Zero rupees and ninety nine paise only', Money::words(0.99));
        $this->assertSame('One lakh rupees only', Money::words(100000));
        $this->assertSame('One crore one lakh one thousand one hundred one rupees and one paise only', Money::words(10101101.01));
        $this->assertSame('One hundred crore rupees only', Money::words(1000000000));
        $this->assertSame('Ninety nine thousand nine hundred ninety nine crore ninety nine lakh ninety nine thousand nine hundred ninety nine rupees and ninety nine paise only', Money::words('999999999999.99'));
        $this->assertStringStartsWith('One rupee', Money::words(0.999));
        $this->assertStringStartsWith('Minus five hundred rupees', Money::words(-500));
    }

    public function test_financial_year_rolls_over_at_midnight_india_time(): void
    {
        $user = $this->user();
        $profile = Profile::first(); // AC-{N}/{FY}

        // 18:29:59 UTC on 31 March is 23:59:59 in India: still FY 2026-27.
        $this->travelTo(Carbon::parse('2027-03-31 18:29:59', 'UTC'));
        $this->actingAs($user)->getJson(route('invoices.next-number', ['profile_id' => $profile->id]))
            ->assertJsonPath('number', 'AC-12/26-27');

        // One second later it is 1 April in India: FY 2027-28, even though UTC is still 31 March.
        $this->travelTo(Carbon::parse('2027-03-31 18:30:00', 'UTC'));
        $this->actingAs($user)->getJson(route('invoices.next-number', ['profile_id' => $profile->id]))
            ->assertJsonPath('number', 'AC-12/27-28');

        $this->assertSame('2027-28/007|2028|01', InvoiceNumber::format('{FYFULL}/{NNN}|{YYYY}|{MM}', 7, '2028-01-15'));
        $this->assertSame('99-00', InvoiceNumber::format('{FY}', 1, '2099-04-01'));
        $this->assertSame('INV-123456', InvoiceNumber::format('INV-{NNN}', 123456, '2026-04-01'), 'Padding never cuts digits.');
    }

    public function test_due_dates_around_month_ends_and_leap_years(): void
    {
        $this->assertSame('2028-02-29', DueDate::from('2028-02-22')->toDateString()); // leap day, a Tuesday
        $this->assertSame('2027-03-05', DueDate::from('2027-02-26')->toDateString());
        $this->assertSame('2027-01-04', DueDate::from('2026-12-26')->toDateString()); // Saturday 2 Jan -> Monday
        $this->assertSame('2027-04-05', DueDate::from('2027-03-27')->toDateString()); // Saturday 3 Apr -> Monday
    }

    public function test_saved_suggested_number_advances_the_counter_once(): void
    {
        $user = $this->user();
        $profile = Profile::first();
        $number = $profile->suggestedNumber('2026-11-02');

        $this->actingAs($user)->post(route('invoices.store'), $this->payload([['description' => 'A', 'qty' => 1, 'rate' => 10]], ['number' => $number]))
            ->assertSessionHasNoErrors();
        $this->actingAs($user)->post(route('invoices.store'), $this->payload([['description' => 'B', 'qty' => 1, 'rate' => 10]], ['number' => $number]))
            ->assertSessionHasErrors('number');

        $this->assertSame(13, $profile->fresh()->next_number);
    }

    public function test_api_invoice_input_is_checked(): void
    {
        $user = $this->user();
        [, $plain] = ApiToken::issue($user, 'Desktop');
        $existing = Invoice::where('type', 'invoice')->first();
        $client = Client::first()->name; // The API only invoices clients that exist.

        // A number that is already used gives a 422, not a database error.
        $this->withToken($plain)->postJson('/api/v1/invoices', [
            'invoice_number' => $existing->number, 'client_name' => $client, 'total_amount' => 100,
        ])->assertUnprocessable()->assertJsonValidationErrors('invoice_number');

        // Amounts must fit the database column.
        $this->withToken($plain)->postJson('/api/v1/invoices', [
            'invoice_number' => 'API-1', 'client_name' => $client, 'total_amount' => 1e15,
        ])->assertUnprocessable()->assertJsonValidationErrors('total_amount');

        // "overdue" is worked out from the due date. It is never stored as a status.
        $this->withToken($plain)->postJson('/api/v1/invoices', [
            'invoice_number' => 'API-2', 'client_name' => $client, 'total_amount' => 100, 'status' => 'overdue', 'due_date' => '2026-01-01',
        ])->assertCreated()->assertJsonPath('data.status', 'overdue');
        $this->assertSame('sent', Invoice::where('number', 'API-2')->value('status'));
        $this->withToken($plain)->getJson('/api/v1/invoices?status=overdue')->assertOk()->assertJsonFragment(['invoice_number' => 'API-2']);

        // Marking paid records the payment date, so the dashboard counts it.
        $api = Invoice::where('number', 'API-2')->first();
        $this->withToken($plain)->putJson('/api/v1/invoices/'.$api->id, ['status' => 'paid'])->assertOk();
        $this->assertNotNull($api->fresh()->paid_at);

        // Odd search input does not break the list.
        $this->withToken($plain)->getJson('/api/v1/invoices?search[]=x&status[]=y&per_page=-5')->assertOk();
        $this->withToken($plain)->getJson('/api/v1/invoices?search=%25')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_api_cannot_overwrite_the_total_of_an_itemised_invoice(): void
    {
        $user = $this->user();
        [, $plain] = ApiToken::issue($user, 'Desktop');
        $invoice = Invoice::whereHas('items')->first();
        $total = $invoice->total;

        $this->withToken($plain)->putJson('/api/v1/invoices/'.$invoice->id, ['total_amount' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('total_amount');
        $this->assertSame($total, $invoice->fresh()->total);

        // Sending the same total back with a status change (what the desktop app does) still works.
        $this->withToken($plain)->putJson('/api/v1/invoices/'.$invoice->id, ['total_amount' => $total, 'status' => 'cancelled'])->assertOk();
        $this->assertSame('cancelled', $invoice->fresh()->status);
    }
}

<?php

namespace Tests\Fixtures;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\Profile;
use App\Models\User;
use App\Support\InvoiceCalculator;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/**
 * Test-only fixture: one login, two businesses, two clients and three invoices.
 *
 * Every name, number and address here is made up. It runs only on the in-memory
 * test database and is not part of the application's seeders.
 */
class InvoiceFixtureSeeder extends Seeder
{
    public function run(): void
    {
        User::updateOrCreate(
            ['email' => 'admin@example.com'],
            ['name' => 'Admin', 'password' => Hash::make('password')]
        );

        // Businesses (billed by): the first one is the default.
        $studio = Profile::create([
            'name' => 'Acme Web Studio',
            'address' => "1 Example Road\nJaipur, Rajasthan",
            'state' => 'Rajasthan',
            'pan' => 'AAAAA0000A',
            'bank_details' => "Account Holder: ACME WEB STUDIO\nAccount Number: 000000000000\nIFSC: TEST0000000",
            'jurisdiction' => 'Subject to Rajasthan jurisdiction only',
            'number_format' => 'AC-{N}/{FY}',
            'next_number' => 12,
            'default_template' => 'modern',
        ]);

        $consulting = Profile::create([
            'name' => 'Example Consulting',
            'address' => "2 Sample Street\nJaipur\nRajasthan\nIndia",
            'state' => 'Rajasthan',
            'bank_details' => "Account Holder: EXAMPLE CONSULTING\nAccount Number: 000000000001\nIFSC: TEST0000000",
            'default_notes' => 'It was great doing business with you.',
            'default_terms' => 'Please make the payment by the due date.',
            'number_format' => '{FYFULL}/{NNN}',
            'next_number' => 3,
            'default_template' => 'classic',
        ]);

        // Clients (billed to): one in another state, one with a GSTIN.
        $globex = Client::create([
            'name' => 'Globex Marketing Pvt Ltd',
            'address' => "3 Test Park\nGurugram, Haryana",
            'state' => 'Haryana',
        ]);

        $initech = Client::create([
            'name' => 'Initech Labs LLP',
            'address' => "4 Demo Tower\nNoida\nUttar Pradesh\nIndia",
            'state' => 'Uttar Pradesh',
            'gstin' => '09AAAAA0000A1Z5',
        ]);

        // A proforma with its final invoice, and a GST tax invoice.
        $item = [['description' => 'Website support (monthly)', 'qty' => 1, 'rate' => 75000]];

        $proforma = $this->invoice($studio, $globex, [
            'type' => 'proforma', 'title' => 'PERFORMA INVOICE', 'template' => 'modern',
            'number' => 'AC-11/25-26', 'invoice_date' => '2026-05-22', 'status' => 'sent',
            'bank_details' => $studio->bank_details,
        ], $item);

        $this->invoice($studio, $globex, [
            'type' => 'invoice', 'title' => 'INVOICE', 'template' => 'modern',
            'number' => 'AC-11/25-26', 'invoice_date' => '2026-06-17', 'po_number' => 'PO-1001',
            'status' => 'sent', 'bank_details' => $studio->bank_details, 'converted_from_id' => $proforma->id,
        ], $item);

        $this->invoice($consulting, $initech, [
            'type' => 'tax_invoice', 'title' => 'TAX INVOICE', 'template' => 'classic',
            'number' => '2026-27/002', 'invoice_date' => '2026-10-06', 'due_date' => '2026-10-14',
            'is_gst' => true, 'place_of_supply' => 'Uttar Pradesh', 'status' => 'sent',
            'notes' => $consulting->default_notes, 'terms' => $consulting->default_terms,
            'bank_details' => $consulting->bank_details, 'show_signature' => false,
        ], [[
            'description' => "Website consulting\nSeptember 2026 (8 hours)",
            'qty' => 8, 'rate' => 1000, 'gst_rate' => 0, 'cess_rate' => 0,
        ]]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function invoice(Profile $profile, Client $client, array $data, array $rows): Invoice
    {
        $calc = InvoiceCalculator::calculate($rows, $data['is_gst'] ?? false, $profile->state, $data['place_of_supply'] ?? null);

        $invoice = Invoice::create($data + $calc['totals'] + [
            'profile_id' => $profile->id,
            'client_id' => $client->id,
            'seller' => $profile->snapshot(),
            'buyer' => $client->snapshot(),
        ]);
        $invoice->items()->createMany($calc['items']);

        return $invoice;
    }
}

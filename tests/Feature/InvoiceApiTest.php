<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Which client and which business an invoice made through the desktop API gets. */
class InvoiceApiTest extends TestCase
{
    use RefreshDatabase;

    private function token(): string
    {
        return ApiToken::issue(User::factory()->create(), 'Desktop')[1];
    }

    private function business(string $name): Profile
    {
        return Profile::create(['name' => $name, 'state' => 'Rajasthan']);
    }

    private function client(string $name, string $address = '1 MG Road, Jaipur'): Client
    {
        return Client::create(['name' => $name, 'address' => $address, 'gstin' => '08ABCDE1234F1Z5']);
    }

    /** @param  array<string, mixed>  $fields */
    private function storeInvoice(string $token, array $fields): TestResponse
    {
        return $this->withToken($token)->postJson(route('api.v1.invoices.store'), $fields + [
            'invoice_number' => 'API-1', 'total_amount' => 500,
        ]);
    }

    public function test_store_reuses_the_client_given_by_id_and_returns_201(): void
    {
        $this->business('Main Co');
        $acme = $this->client('Acme Corp');

        $response = $this->storeInvoice($this->token(), ['client_id' => $acme->id]);

        $response->assertCreated()
            ->assertJsonPath('data.client_id', $acme->id)
            ->assertJsonPath('data.client_name', 'Acme Corp');

        $this->assertDatabaseCount('clients', 1);
        $this->assertSame('1 MG Road, Jaipur', Invoice::sole()->buyer['address']);
    }

    /** @return array<string, array{string}> */
    public static function nearDuplicateNames(): array
    {
        return [
            'other case' => ['acme CORP'],
            'outer spaces' => ['  Acme Corp  '],
            'repeated inner spaces' => ['Acme    Corp'],
            'tab between words' => ["Acme\tCorp"],
        ];
    }

    #[DataProvider('nearDuplicateNames')]
    public function test_store_reuses_a_client_whose_name_differs_only_in_case_or_spaces(string $typed): void
    {
        $this->business('Main Co');
        $acme = $this->client('Acme Corp');

        $response = $this->storeInvoice($this->token(), ['client_name' => $typed]);

        $response->assertCreated()->assertJsonPath('data.client_id', $acme->id);

        $this->assertDatabaseCount('clients', 1);
    }

    public function test_store_rejects_a_client_name_that_matches_no_client_with_422(): void
    {
        $this->business('Main Co');
        $this->client('Acme Corp');

        $response = $this->storeInvoice($this->token(), ['client_name' => 'Acme Crop']);

        $response->assertUnprocessable()->assertJsonValidationErrors([
            'client_name' => 'No client named "Acme Crop". Check the spelling, or add the client on the website first.',
        ]);

        $this->assertDatabaseCount('clients', 1);
        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_store_rejects_a_request_without_any_client_with_422(): void
    {
        $this->business('Main Co');

        $response = $this->storeInvoice($this->token(), []);

        $response->assertUnprocessable()
            ->assertJsonValidationErrors(['client_name' => 'Enter the client name (or send client_id).']);

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_store_bills_from_the_chosen_business(): void
    {
        $this->business('Main Co');
        $second = $this->business('Second Co');
        $acme = $this->client('Acme Corp');

        $response = $this->storeInvoice($this->token(), ['client_id' => $acme->id, 'profile_id' => $second->id]);

        $response->assertCreated()->assertJsonPath('data.profile_id', $second->id);

        $this->assertSame('Second Co', Invoice::sole()->seller['name']);
    }

    public function test_store_falls_back_to_the_first_business_without_a_profile_id(): void
    {
        $first = $this->business('Main Co');
        $this->business('Second Co');
        $acme = $this->client('Acme Corp');

        $response = $this->storeInvoice($this->token(), ['client_id' => $acme->id]);

        $response->assertCreated()->assertJsonPath('data.profile_id', $first->id);
    }

    public function test_store_checks_the_invoice_number_against_the_chosen_business_only(): void
    {
        $first = $this->business('Main Co');
        $second = $this->business('Second Co');
        $acme = $this->client('Acme Corp');
        $token = $this->token();
        $this->storeInvoice($token, ['client_id' => $acme->id, 'profile_id' => $first->id, 'invoice_number' => 'INV-7'])->assertCreated();

        $sameBusiness = $this->storeInvoice($token, ['client_id' => $acme->id, 'profile_id' => $first->id, 'invoice_number' => 'INV-7']);
        $otherBusiness = $this->storeInvoice($token, ['client_id' => $acme->id, 'profile_id' => $second->id, 'invoice_number' => 'INV-7']);

        $sameBusiness->assertUnprocessable()->assertJsonValidationErrors(['invoice_number' => 'This invoice number is already used.']);
        $otherBusiness->assertCreated()->assertJsonPath('data.profile_id', $second->id);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function badIds(): array
    {
        return [
            'unknown client id' => [['client_id' => 999], 'client_id'],
            'client id that is text' => [['client_id' => 'acme'], 'client_id'],
            'unknown business id' => [['profile_id' => 999], 'profile_id'],
            'business id that is text' => [['profile_id' => 'main'], 'profile_id'],
            'business id that is a list' => [['profile_id' => [1]], 'profile_id'],
        ];
    }

    /** @param  array<string, mixed>  $badField */
    #[DataProvider('badIds')]
    public function test_store_rejects_a_bad_id_with_422_and_saves_nothing(array $badField, string $errorKey): void
    {
        $this->business('Main Co');
        $this->client('Acme Corp');

        $response = $this->storeInvoice($this->token(), $badField + ['client_name' => 'Acme Corp']);

        $response->assertUnprocessable()->assertJsonValidationErrors([$errorKey]);

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('clients', 1);
    }

    public function test_update_moves_the_invoice_to_the_matched_client_and_its_details(): void
    {
        $this->business('Main Co');
        $acme = $this->client('Acme Corp');
        $beta = $this->client('Beta Ltd', '9 Park Street, Kolkata');
        $token = $this->token();
        $id = $this->storeInvoice($token, ['client_id' => $acme->id])->json('data.id');

        $response = $this->withToken($token)->putJson(route('api.v1.invoices.update', $id), ['client_name' => 'beta  ltd']);

        $response->assertOk()->assertJsonPath('data.client_id', $beta->id);

        $invoice = Invoice::findOrFail($id);
        $this->assertSame('Beta Ltd', $invoice->buyer['name']);
        $this->assertSame('9 Park Street, Kolkata', $invoice->buyer['address']);
        $this->assertDatabaseCount('clients', 2);
    }

    public function test_update_with_the_same_client_keeps_the_buyer_details_the_invoice_was_made_with(): void
    {
        $this->business('Main Co');
        $acme = $this->client('Acme Corp');
        $token = $this->token();
        $id = $this->storeInvoice($token, ['client_id' => $acme->id])->json('data.id');
        $acme->update(['address' => 'New office, Delhi']);

        $response = $this->withToken($token)->putJson(route('api.v1.invoices.update', $id), ['client_name' => 'Acme Corp', 'status' => 'sent']);

        $response->assertOk()->assertJsonPath('data.status', 'sent');

        $this->assertSame('1 MG Road, Jaipur', Invoice::findOrFail($id)->buyer['address']);
    }

    public function test_update_refuses_to_change_the_client_of_a_gst_invoice_with_422(): void
    {
        $this->business('Main Co');
        $acme = $this->client('Acme Corp');
        $beta = $this->client('Beta Ltd', '9 Park Street, Kolkata');
        $token = $this->token();
        $id = $this->storeInvoice($token, ['client_id' => $acme->id])->json('data.id');
        Invoice::whereKey($id)->update(['is_gst' => true, 'place_of_supply' => 'Rajasthan']);

        $response = $this->withToken($token)->putJson(route('api.v1.invoices.update', $id), ['client_id' => $beta->id, 'status' => 'sent']);

        $response->assertUnprocessable()->assertJsonValidationErrors([
            'client_id' => 'This is a GST invoice. Change its client on the website, so the place of supply and the tax are worked out again.',
        ]);

        $invoice = Invoice::findOrFail($id);
        $this->assertSame($acme->id, $invoice->client_id);
        $this->assertSame('Acme Corp', $invoice->buyer['name']);
        $this->assertSame('Rajasthan', $invoice->place_of_supply);
        $this->assertSame('draft', $invoice->status);
    }

    public function test_update_of_a_gst_invoice_that_resends_its_own_client_still_saves(): void
    {
        $this->business('Main Co');
        $acme = $this->client('Acme Corp');
        $token = $this->token();
        $id = $this->storeInvoice($token, ['client_id' => $acme->id])->json('data.id');
        Invoice::whereKey($id)->update(['is_gst' => true, 'place_of_supply' => 'Rajasthan']);

        $response = $this->withToken($token)->putJson(route('api.v1.invoices.update', $id), ['client_id' => $acme->id, 'status' => 'sent']);

        $response->assertOk()->assertJsonPath('data.status', 'sent');

        $this->assertSame('sent', Invoice::findOrFail($id)->status);
    }

    public function test_update_rejects_a_client_name_that_matches_no_client_with_422(): void
    {
        $this->business('Main Co');
        $acme = $this->client('Acme Corp');
        $token = $this->token();
        $id = $this->storeInvoice($token, ['client_id' => $acme->id])->json('data.id');

        $response = $this->withToken($token)->putJson(route('api.v1.invoices.update', $id), ['client_name' => 'Acme Crop', 'status' => 'paid']);

        $response->assertUnprocessable()->assertJsonValidationErrors(['client_name']);

        $invoice = Invoice::findOrFail($id);
        $this->assertSame($acme->id, $invoice->client_id);
        $this->assertSame('draft', $invoice->status);
        $this->assertDatabaseCount('clients', 1);
    }
}

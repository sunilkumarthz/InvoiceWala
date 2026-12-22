<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\Client;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** The client and business lists the desktop invoice form picks from. */
class ClientBusinessApiTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function listRoutes(): array
    {
        return [
            'clients' => ['api.v1.clients.index'],
            'businesses' => ['api.v1.businesses.index'],
        ];
    }

    #[DataProvider('listRoutes')]
    public function test_list_refuses_a_request_without_a_token(string $route): void
    {
        $this->getJson(route($route))->assertUnauthorized();
    }

    public function test_clients_lists_id_and_name_only_sorted_by_name(): void
    {
        $beta = Client::create(['name' => 'Beta Ltd', 'gstin' => '08ABCDE1234F1Z5', 'email' => 'beta@example.com']);
        $acme = Client::create(['name' => 'Acme Corp', 'address' => '1 MG Road, Jaipur']);
        $token = ApiToken::issue(User::factory()->create(), 'Desktop')[1];

        $response = $this->withToken($token)->getJson(route('api.v1.clients.index'));

        $response->assertOk()->assertExactJson(['data' => [
            ['id' => $acme->id, 'name' => 'Acme Corp'],
            ['id' => $beta->id, 'name' => 'Beta Ltd'],
        ]]);
    }

    public function test_businesses_lists_id_and_name_only_with_the_default_business_first(): void
    {
        $main = Profile::create(['name' => 'Zeta Main Co', 'state' => 'Rajasthan', 'bank_details' => 'Secret bank']);
        $second = Profile::create(['name' => 'Alpha Second Co', 'state' => 'Delhi']);
        $token = ApiToken::issue(User::factory()->create(), 'Desktop')[1];

        $response = $this->withToken($token)->getJson(route('api.v1.businesses.index'));

        $response->assertOk()->assertExactJson(['data' => [
            ['id' => $main->id, 'name' => 'Zeta Main Co'],
            ['id' => $second->id, 'name' => 'Alpha Second Co'],
        ]]);
    }
}

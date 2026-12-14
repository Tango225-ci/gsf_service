<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\Service;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ZoneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Tests\TestCase;

/**
 * Catalogue de l'app client (lot 3, tâches 3.1 et 3.2).
 */
class CatalogTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, ZoneSeeder::class, CatalogSeeder::class]);

        $this->client = User::factory()->create();
        $this->client->assignRole(Role::Client->value);
    }

    public function test_catalogue_lists_categories_services_and_zones(): void
    {
        $response = $this->actingAs($this->client)->getJson('/api/catalogue')->assertOk();

        $this->assertSame(['sejour', 'demarches', 'foncier', 'autre'], Arr::pluck($response->json('categories'), 'slug'));
        $zones = collect($response->json('zones'))->keyBy('nom');
        $this->assertNull($zones['Bingerville']['ville']);
        $this->assertSame($zones['Abidjan']['id'], $zones['Abidjan · Cocody']['ville']);

        $sejour = collect($response->json('categories.0.services'))->keyBy('slug');
        $this->assertSame('des', $sejour['residence-meublee']['mode']);
        $this->assertSame('nuit', $sejour['residence-meublee']['unite']);
        $this->assertSame(30, $sejour['residence-meublee']['acompte']);
        $this->assertSame('periode', $sejour['residence-meublee']['champs'][0]['type']);
        $this->assertSame('zone', $sejour['residence-meublee']['champs'][1]['type']);
        $this->assertSame('fixe', $sejour['accueil-aeroport']['mode']);
        $this->assertNull($sejour['accueil-aeroport']['acompte']);
        $this->assertSame(5000, $sejour['accueil-aeroport']['fraisGsf']);
    }

    public function test_service_sheet_shows_client_prices_options_and_fees_but_never_internal_costs(): void
    {
        $response = $this->actingAs($this->client)->getJson('/api/services/accueil-aeroport')->assertOk();

        $response->assertJsonPath('formules.0.libelle', 'Berline')
            ->assertJsonPath('formules.0.prix', 25000)
            ->assertJsonPath('inclus.0', 'Suivi du vol')
            ->assertJsonMissingPath('formules.0.internal_cost');
        $this->assertStringNotContainsString('15000', $response->getContent());

        $options = collect($response->json('options'))->keyBy('libelle');
        $this->assertSame('devis', $options['Destination hors Abidjan']['type']);
        $this->assertNull($options['Destination hors Abidjan']['montant']);

        $this->getJson('/api/services/extrait-acte-naissance')
            ->assertJsonPath('fraisOfficiels.0.montant', 500)
            ->assertJsonPath('procurationRequise', true);
    }

    public function test_quote_services_show_no_price(): void
    {
        $this->actingAs($this->client)->getJson('/api/services/dossier-acd')
            ->assertJsonPath('mode', 'devis')
            ->assertJsonPath('des', null)
            ->assertJsonPath('bienRequis', true);
    }

    public function test_unpublished_services_are_hidden(): void
    {
        Service::query()->where('slug', 'casier-judiciaire')->update(['published' => false]);

        $this->actingAs($this->client)->getJson('/api/services/casier-judiciaire')->assertNotFound();
        $slugs = collect($this->getJson('/api/catalogue')->json('categories'))->flatMap(fn (array $c) => Arr::pluck($c['services'], 'slug'));
        $this->assertNotContains('casier-judiciaire', $slugs);
    }

    public function test_catalogue_requires_login(): void
    {
        $this->getJson('/api/catalogue')->assertUnauthorized();
    }
}

<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\User;
use App\Models\Zone;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ZoneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * « Mes biens » : les terrains du client (lot 3).
 */
class ClientAssetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, ZoneSeeder::class]);
    }

    private function client(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::Client->value);
        $user->clientProfile()->create(['country_of_residence' => 'France', 'display_currency' => 'EUR']);

        return $user;
    }

    public function test_client_adds_updates_and_lists_assets(): void
    {
        $user = $this->client();
        $zone = Zone::query()->where('name', 'Bingerville')->value('id');

        $id = $this->actingAs($user)->postJson('/api/moi/biens', [
            'libelle' => ' Terrain de Bingerville ',
            'type' => 'terrain',
            'zone' => $zone,
            'lot' => '12',
            'ilot' => '4',
            'surface' => 500,
            'titre' => 'attestation_villageoise',
        ])->assertCreated()
            ->assertJsonPath('libelle', 'Terrain de Bingerville')
            ->assertJsonPath('zone.nom', 'Bingerville')
            ->assertJsonPath('titre', 'attestation_villageoise')
            ->assertJsonPath('demandes', 0)
            ->json('id');

        $this->patchJson("/api/moi/biens/{$id}", ['libelle' => 'Maison de Bingerville', 'type' => 'construction', 'titre' => 'acd'])
            ->assertOk()
            ->assertJsonPath('type', 'construction')
            ->assertJsonPath('titre', 'acd')
            ->assertJsonPath('zone', null);

        $this->getJson('/api/moi/biens')->assertOk()->assertJsonCount(1)->assertJsonPath('0.libelle', 'Maison de Bingerville');
    }

    public function test_asset_fields_are_validated(): void
    {
        $this->actingAs($this->client())->postJson('/api/moi/biens', ['type' => 'chateau', 'zone' => 'inconnue', 'surface' => 'grand'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['libelle', 'type', 'zone', 'surface', 'titre']);
    }

    public function test_assets_of_another_client_are_out_of_reach(): void
    {
        $owner = $this->client();
        $asset = $owner->clientProfile->assets()->create(['label' => 'Terrain', 'type' => 'land', 'title_type' => 'none']);

        $this->actingAs($this->client())->getJson('/api/moi/biens')->assertJsonCount(0);
        $this->patchJson("/api/moi/biens/{$asset->id}", ['libelle' => 'Volé', 'type' => 'terrain', 'titre' => 'aucun'])->assertNotFound();
        $this->deleteJson("/api/moi/biens/{$asset->id}")->assertNotFound();
    }

    public function test_asset_linked_to_a_request_cannot_be_deleted(): void
    {
        $this->seed(CatalogSeeder::class);
        $user = $this->client();
        $linked = $user->clientProfile->assets()->create(['label' => 'Terrain suivi', 'type' => 'land', 'title_type' => 'acd']);
        $free = $user->clientProfile->assets()->create(['label' => 'Terrain libre', 'type' => 'land', 'title_type' => 'none']);

        $this->actingAs($user)->postJson('/api/demandes', [
            'services' => [['service' => 'dossier-acd', 'reponses' => ['terrain' => $linked->id]]],
        ])->assertCreated();

        $this->deleteJson("/api/moi/biens/{$linked->id}")->assertConflict();
        $this->deleteJson("/api/moi/biens/{$free->id}")->assertNoContent();
        $this->getJson('/api/moi/biens')->assertJsonCount(1)->assertJsonPath('0.demandes', 1);
    }
}

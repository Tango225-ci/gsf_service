<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\ClientAsset;
use App\Models\PriceRule;
use App\Models\Service;
use App\Models\ServiceOption;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Zone;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ZoneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Formulaire de demande (lot 3, tâche 3.3) : envoi, montants, liste et détail.
 */
class ServiceRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, ZoneSeeder::class, CatalogSeeder::class]);
        $this->client = $this->newClient();
    }

    private function newClient(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::Client->value);
        $user->clientProfile()->create(['country_of_residence' => 'France', 'display_currency' => 'EUR']);

        return $user;
    }

    private function asset(User $user): ClientAsset
    {
        return $user->clientProfile->assets()->create(['label' => 'Terrain de Bingerville', 'type' => 'land', 'title_type' => 'acd']);
    }

    private function formule(string $service, string $label): string
    {
        return PriceRule::query()->whereRelation('service', 'slug', $service)->where('label', $label)->value('id');
    }

    private function option(string $service, string $label): string
    {
        return ServiceOption::query()->whereRelation('service', 'slug', $service)->where('label', $label)->value('id');
    }

    /**
     * @return array<string, mixed>
     */
    private function airportPickup(array $options = []): array
    {
        return [
            'service' => 'accueil-aeroport',
            'formule' => $this->formule('accueil-aeroport', 'SUV'),
            'options' => $options,
            'reponses' => [
                'vol' => 'AF702',
                'arrivee' => now()->addDays(10)->format('Y-m-d\T20:30'),
                'voyageurs' => ['adultes' => 2, 'enfants' => 1],
                'destination' => 'Cocody, Riviera 3',
            ],
        ];
    }

    public function test_fixed_price_request_is_paid_in_full(): void
    {
        $response = $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [$this->airportPickup([$this->option('accueil-aeroport', 'Arrivée entre 22 h et 6 h')])],
        ])->assertCreated();

        $response->assertJsonPath('titre', "Accueil à l'aéroport")
            ->assertJsonPath('statut', 'submitted')
            ->assertJsonPath('montants.sousTotal', 45000)
            ->assertJsonPath('montants.fraisGsf', 5000)
            ->assertJsonPath('montants.total', 50000)
            ->assertJsonPath('montants.acompte', 50000)
            ->assertJsonPath('montants.solde', 0)
            ->assertJsonPath('montants.complet', true)
            ->assertJsonPath('services.0.formule', 'SUV')
            ->assertJsonPath('suivi.0.commentaire', 'Demande envoyée');

        $this->assertMatchesRegularExpression('/^GSF-\d{4}-0001$/', $response->json('numero'));
        $this->assertSame(1, $response->json('services.0.quantite'));
    }

    public function test_per_unit_request_takes_a_deposit_then_a_balance(): void
    {
        $asset = $this->asset($this->client);

        $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [['service' => 'entretien-gardiennage', 'reponses' => ['terrain' => $asset->id, 'mois' => 4]]],
        ])->assertCreated()
            ->assertJsonPath('montants.sousTotal', 100000)
            ->assertJsonPath('montants.total', 105000)
            ->assertJsonPath('montants.acompte', 35000)
            ->assertJsonPath('montants.solde', 70000)
            ->assertJsonPath('services.0.quantite', 4)
            ->assertJsonPath('services.0.terrain.libelle', 'Terrain de Bingerville');
    }

    public function test_stay_with_several_services_waits_for_a_proposal(): void
    {
        $dates = ['debut' => now()->addDays(20)->toDateString(), 'fin' => now()->addDays(27)->toDateString()];

        $response = $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [
                ['service' => 'residence-meublee', 'reponses' => ['dates' => $dates, 'lieu' => Zone::query()->where('name', 'Abidjan · Cocody')->value('id'), 'occupants' => ['adultes' => 2], 'chambres' => '2', 'budget' => '50 000 à 75 000 F']],
                ['service' => 'location-vehicule', 'reponses' => ['dates' => $dates, 'chauffeur' => 'Oui', 'remise' => Zone::query()->where('name', 'Abidjan · Port-Bouët')->value('id'), 'adresse_remise' => 'Aéroport FHB', 'budget' => '25 000 à 40 000 F']],
                $this->airportPickup(),
            ],
        ])->assertCreated();

        $response->assertJsonPath('titre', 'Séjour et mobilité')
            ->assertJsonPath('montants.complet', false)
            ->assertJsonPath('services.0.surDevis', true)
            ->assertJsonPath('services.0.quantite', 7)
            ->assertJsonPath('services.1.quantite', 8)
            ->assertJsonPath('montants.total', 40000);
        // Échéance : la première date de la demande, ici l'arrivée à l'aéroport
        $this->assertSame(now()->addDays(10)->toDateString(), $response->json('echeance'));
    }

    public function test_switch_to_quote_option_removes_the_price(): void
    {
        $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [$this->airportPickup([$this->option('accueil-aeroport', 'Destination hors Abidjan')])],
        ])->assertCreated()
            ->assertJsonPath('services.0.surDevis', true)
            ->assertJsonPath('montants.total', 0)
            ->assertJsonPath('montants.complet', false);
    }

    public function test_official_fees_are_added_and_files_wait_for_later(): void
    {
        $zone = Zone::query()->where('name', 'Bingerville')->value('id');

        $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [['service' => 'extrait-acte-naissance', 'reponses' => [
                'commune' => $zone, 'nom_acte' => 'Koné Aïcha', 'reception' => 'Remise à un proche à Abidjan',
            ]]],
        ])->assertCreated()
            ->assertJsonPath('montants.sousTotal', 10500)
            ->assertJsonPath('montants.acompte', 15500);
    }

    public function test_missing_and_invalid_answers_are_explained(): void
    {
        $pickup = $this->airportPickup();
        unset($pickup['reponses']['vol']);
        $pickup['reponses']['voyageurs'] = ['adultes' => 0, 'enfants' => 2];
        $pickup['reponses']['arrivee'] = now()->subDay()->toDateString();
        unset($pickup['formule']);

        $this->actingAs($this->client)->postJson('/api/demandes', ['services' => [$pickup]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['services.0.reponses.vol', 'services.0.reponses.arrivee', 'services.0.reponses.voyageurs', 'services.0.formule'])
            ->assertJsonPath('errors', fn (array $errors): bool => $errors['services.0.reponses.vol'][0] === "Accueil à l'aéroport : « Numéro de vol » est à remplir.");
    }

    public function test_another_clients_asset_and_unknown_services_are_refused(): void
    {
        $foreign = $this->asset($this->newClient());
        Service::query()->where('slug', 'casier-judiciaire')->update(['published' => false]);

        $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [
                ['service' => 'visite-terrain', 'reponses' => ['terrain' => $foreign->id, 'prestations' => ['Photos']]],
                ['service' => 'casier-judiciaire', 'reponses' => ['lieu_naissance' => 'Abidjan']],
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['services.0.reponses.terrain', 'services.1.service']);

        $this->assertSame(0, ServiceRequest::query()->count());
    }

    public function test_land_visit_is_quoted_by_gsf(): void
    {
        $asset = $this->asset($this->client);

        $this->actingAs($this->client)->postJson('/api/demandes', ['services' => [[
            'service' => 'visite-terrain',
            'reponses' => ['terrain' => $asset->id, 'prestations' => ['Photos', 'Contrôle des bornes'], 'precisions' => 'Voir le voisin du lot 13'],
        ]]])->assertCreated()
            ->assertJsonPath('services.0.surDevis', true)
            ->assertJsonPath('services.0.formule', null)
            ->assertJsonPath('montants.total', 0)
            ->assertJsonPath('montants.complet', false)
            ->assertJsonPath('services.0.reponses.0.valeur', 'Photos, Contrôle des bornes');

        $this->postJson('/api/demandes', ['services' => [['service' => 'visite-terrain', 'reponses' => ['terrain' => $asset->id]]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['services.0.reponses.prestations']);
    }

    /**
     * Une demande envoyée avant le passage du lieu en commune et des occupants en compteurs
     * garde ses réponses en texte : elle s'affiche quand même, et un lieu qui n'est pas une commune est refusé.
     */
    public function test_answers_saved_in_an_older_format_are_still_shown(): void
    {
        $dates = ['debut' => now()->addDays(20)->toDateString(), 'fin' => now()->addDays(27)->toDateString()];
        $id = $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [['service' => 'residence-meublee', 'reponses' => ['dates' => $dates, 'lieu' => Zone::query()->where('name', 'Abidjan · Cocody')->value('id'), 'occupants' => ['adultes' => 2], 'chambres' => '2', 'budget' => '50 000 à 75 000 F']]],
        ])->assertCreated()->json('id');

        $item = ServiceRequest::query()->findOrFail($id)->items()->firstOrFail();
        $item->update(['answers' => [...$item->answers, 'lieu' => 'Cocody', 'occupants' => '3']]);

        $this->getJson('/api/demandes')->assertOk();
        $this->getJson("/api/demandes/{$id}")->assertOk()
            ->assertJsonPath('services.0.reponses', fn (array $reponses): bool => collect($reponses)->pluck('valeur')->contains('Cocody')
                && collect($reponses)->pluck('valeur')->contains('3'));

        $this->postJson('/api/demandes', [
            'services' => [['service' => 'residence-meublee', 'reponses' => ['dates' => $dates, 'lieu' => 'Cocody', 'occupants' => ['adultes' => 2], 'chambres' => '2', 'budget' => '50 000 à 75 000 F']]],
        ])->assertUnprocessable()->assertJsonValidationErrors(['services.0.reponses.lieu']);
    }

    public function test_numbers_follow_each_other(): void
    {
        $this->actingAs($this->client)->postJson('/api/demandes', ['services' => [$this->airportPickup()]])->assertCreated();
        $second = $this->postJson('/api/demandes', ['services' => [['service' => 'autre-demande', 'reponses' => ['description' => 'Un traiteur']]]])
            ->assertCreated();

        $this->assertStringEndsWith('-0002', $second->json('numero'));
    }

    public function test_client_sees_only_own_requests(): void
    {
        $other = $this->newClient();
        $this->actingAs($other)->postJson('/api/demandes', ['services' => [$this->airportPickup()]])->assertCreated();
        $id = ServiceRequest::query()->value('id');

        $this->actingAs($this->client)->getJson('/api/demandes')->assertOk()->assertJsonCount(0);
        $this->getJson("/api/demandes/{$id}")->assertNotFound();

        $this->actingAs($other)->getJson('/api/demandes')->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $id);
        $this->getJson("/api/demandes/{$id}")->assertOk()->assertJsonPath('services.0.reponses.0.libelle', 'Numéro de vol')
            ->assertJsonPath('services.0.reponses.2.valeur', '2 adultes, 1 enfant');
    }

    public function test_staff_cannot_send_requests(): void
    {
        $agent = User::factory()->create();
        $agent->assignRole(Role::Agent->value);

        $this->actingAs($agent)->postJson('/api/demandes', ['services' => [$this->airportPickup()]])->assertForbidden();
    }
}

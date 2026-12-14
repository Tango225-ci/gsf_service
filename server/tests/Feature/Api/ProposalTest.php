<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\Partner;
use App\Models\PartnerProperty;
use App\Models\PartnerVehicle;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Models\Zone;
use App\Support\VehicleBrands;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ZoneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Lot 4, tâche 4.3 : l'agent envoie des propositions (options au choix) ou des devis détaillés.
 */
class ProposalTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private Employee $agent;

    private PartnerProperty $villa;

    private PartnerVehicle $suv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, ZoneSeeder::class, CatalogSeeder::class]);

        $this->client = User::factory()->create();
        $this->client->assignRole(Role::Client->value);
        $this->client->clientProfile()->create(['country_of_residence' => 'France', 'display_currency' => 'EUR']);

        $this->agent = $this->agent();

        $owner = Partner::query()->create(['type' => 'property_owner', 'name' => 'M. Bamba']);
        $this->villa = $owner->properties()->create([
            'name' => 'Villa Riviera 3', 'bedrooms' => 3, 'capacity' => 6,
            'partner_price_per_night' => 42000, 'client_price_per_night' => 55000,
        ]);
        $renter = Partner::query()->create(['type' => 'vehicle_renter', 'name' => 'Abidjan Auto']);
        $this->suv = $renter->vehicles()->create(['model' => 'Toyota RAV4', 'partner_price_per_day' => 25000, 'client_price_per_day' => 35000]);
    }

    private function agent(): Employee
    {
        $user = User::factory()->create();
        $user->assignRole(Role::Agent->value);

        return $user->employee()->create(['job_title' => 'Agent']);
    }

    /**
     * Demande du client, déjà affectée à l'agent.
     *
     * @param  array<string, mixed>  $service
     */
    private function assignedRequest(array $service): ServiceRequest
    {
        $id = $this->actingAs($this->client)->postJson('/api/demandes', ['services' => [$service]])->assertCreated()->json('id');
        $request = ServiceRequest::query()->findOrFail($id);
        $request->update(['assigned_agent_id' => $this->agent->id, 'status' => 'assigned']);

        return $request;
    }

    private function stay(): ServiceRequest
    {
        return $this->assignedRequest(['service' => 'residence-meublee', 'reponses' => [
            'dates' => ['debut' => now()->addDays(20)->toDateString(), 'fin' => now()->addDays(27)->toDateString()],
            'lieu' => Zone::query()->where('name', 'Abidjan · Cocody')->value('id'),
            'occupants' => ['adultes' => 2],
            'chambres' => '2',
            'budget' => '50 000 à 75 000 F',
        ]]);
    }

    private function landVisit(): ServiceRequest
    {
        return $this->assignedRequest(['service' => 'visite-terrain', 'reponses' => [
            'terrain' => $this->client->clientProfile->assets()->create(['label' => 'Lot 12', 'type' => 'land', 'title_type' => 'acd'])->id,
            'prestations' => ['Photos', 'Vue aérienne par drone'],
        ]]);
    }

    /**
     * Envoi d'une option (ou plusieurs avec « options » dans $request) : la villa, 55 000 F la nuit × 7.
     *
     * @param  array<string, mixed>  $option  Champs de l'option à changer
     * @param  array<string, mixed>  $request  Champs communs à changer
     * @return array<string, mixed>
     */
    private function option(ServiceRequest $serviceRequest, array $option = [], array $request = []): array
    {
        return [
            'service' => $serviceRequest->items()->value('id'),
            'acompte' => 30,
            'valableJusquau' => now()->addDays(3)->toDateString(),
            'options' => [[
                'bien' => $this->villa->id,
                'description' => 'Piscine, à 5 minutes du Plateau',
                'prixUnitaire' => 55000,
                'quantite' => 7,
                'coutPartenaire' => 42000,
                'fraisGsf' => 40000,
                ...$option,
            ]],
            ...$request,
        ];
    }

    public function test_agent_sends_several_options_for_a_stay_at_once(): void
    {
        $request = $this->stay();
        $second = ['bien' => null, 'description' => 'Appartement 3 pièces à Cocody', 'lieu' => Zone::query()->where('name', 'Abidjan · Cocody')->value('id'), 'adresse' => 'Riviera 3, près de la pharmacie', 'carte' => 'https://maps.app.goo.gl/abc123', 'prixUnitaire' => 60000, 'quantite' => 7, 'fraisGsf' => 35000];

        $payload = $this->option($request);
        $payload['options'][] = $second;

        $this->actingAs($this->agent->user)->postJson("/api/equipe/demandes/{$request->id}/propositions", $payload)
            ->assertOk()
            ->assertJsonPath('statut', 'proposals_sent')
            ->assertJsonPath('services.0.aProposer', true)
            ->assertJsonPath('services.0.devisDetaille', false)
            ->assertJsonPath('services.0.unite', 'nuit')
            ->assertJsonPath('services.0.choixClient.budgetMin', 50000)
            ->assertJsonPath('services.0.choixClient.chambres', 2)
            ->assertJsonPath('services.0.choixClient.personnes', 2)
            ->assertJsonPath('services.0.propositions.0.libelle', 'Option A')
            ->assertJsonPath('services.0.propositions.0.bien.nom', 'Villa Riviera 3')
            ->assertJsonPath('services.0.propositions.0.total', 385000)
            ->assertJsonPath('services.0.propositions.0.fraisGsf', 40000)
            ->assertJsonPath('services.0.propositions.0.coutPartenaire', 42000)
            ->assertJsonPath('services.0.propositions.1.libelle', 'Option B')
            ->assertJsonPath('services.0.propositions.1.bien', null)
            ->assertJsonPath('services.0.propositions.1.total', 420000)
            ->assertJsonPath('services.0.propositions.1.fraisGsf', 35000)
            ->assertJsonPath('services.0.propositions.1.lieu', 'Abidjan · Cocody')
            ->assertJsonPath('services.0.propositions.1.adresse', 'Riviera 3, près de la pharmacie')
            ->assertJsonPath('services.0.propositions.1.carte', 'https://maps.app.goo.gl/abc123');

        // Le client est prévenu, sans jamais voir le prix partenaire
        $client = $this->actingAs($this->client)->getJson("/api/demandes/{$request->id}")->assertOk()
            ->assertJsonPath('statut', 'proposals_sent')
            ->assertJsonPath('suivi.1.commentaire', 'Propositions reçues : Résidence meublée (Option A, Option B)');
        $this->assertStringNotContainsString('coutPartenaire', $client->getContent());
        $this->assertStringNotContainsString(':42000,', $client->getContent());
    }

    public function test_proposals_respect_the_budget_and_choices_of_the_client(): void
    {
        $request = $this->stay();
        $this->actingAs($this->agent->user);
        $url = "/api/equipe/demandes/{$request->id}/propositions";

        // Budget choisi : 50 000 à 75 000 F la nuit
        $this->postJson($url, $this->option($request, ['prixUnitaire' => 45000]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['options.0.prixUnitaire'])
            ->assertJsonPath('errors', fn (array $errors): bool => str_contains($errors['options.0.prixUnitaire'][0], '50 000 F par nuit'));
        $this->postJson($url, $this->option($request, ['bien' => null, 'description' => 'Studio', 'prixUnitaire' => 30000]))
            ->assertUnprocessable()->assertJsonValidationErrors(['options.0.prixUnitaire']);

        // 2 chambres demandées : un bien d'une chambre est écarté
        $studio = Partner::query()->first()->properties()->create(['name' => 'Studio Zone 4', 'bedrooms' => 1, 'capacity' => 2, 'partner_price_per_night' => 30000, 'client_price_per_night' => 52000]);
        $this->postJson($url, $this->option($request, ['bien' => $studio->id]))
            ->assertUnprocessable()
            ->assertJsonPath('errors', fn (array $errors): bool => $errors['options.0.bien'][0] === 'Ne correspond pas aux choix du client : 2 chambres minimum.');

        // Hors de la commune choisie (Cocody)
        $this->villa->update(['zone_id' => Zone::query()->where('name', 'Abidjan · Marcory')->value('id')]);
        $this->postJson($url, $this->option($request))
            ->assertUnprocessable()
            ->assertJsonPath('errors', fn (array $errors): bool => str_contains($errors['options.0.bien'][0], 'hors de Abidjan · Cocody'));

        // La liste des biens indique pourquoi chacun est écarté
        $this->getJson('/api/equipe/partenaires?service='.$request->items()->value('id'))->assertOk()
            ->assertJsonPath('residences.0.nom', 'Studio Zone 4')
            ->assertJsonPath('residences.0.ecarts', ['2 chambres minimum'])
            ->assertJsonPath('residences.1.ecarts', ['hors de Abidjan · Cocody']);
    }

    public function test_a_residence_outside_partners_needs_its_place_and_location(): void
    {
        $request = $this->stay();
        $this->actingAs($this->agent->user);
        $url = "/api/equipe/demandes/{$request->id}/propositions";
        $other = ['bien' => null, 'description' => 'Duplex 3 chambres, piscine', 'coutPartenaire' => null];

        $this->postJson($url, $this->option($request, $other))
            ->assertUnprocessable()->assertJsonValidationErrors(['options.0.lieu', 'options.0.adresse']);

        // Le client a demandé Cocody : Marcory est écarté
        $this->postJson($url, $this->option($request, [...$other, 'lieu' => Zone::query()->where('name', 'Abidjan · Marcory')->value('id'), 'adresse' => 'Zone 4']))
            ->assertUnprocessable()
            ->assertJsonPath('errors', fn (array $errors): bool => $errors['options.0.lieu'][0] === 'Ne correspond pas aux choix du client : hors de Abidjan · Cocody.');
        $this->postJson($url, $this->option($request, [...$other, 'lieu' => Zone::query()->where('name', 'Abidjan · Cocody')->value('id'), 'adresse' => 'Angré', 'carte' => 'pas un lien']))
            ->assertUnprocessable()->assertJsonValidationErrors(['options.0.carte']);

        // Un bien du partenaire reprend le lieu et l'adresse de sa fiche
        $this->villa->update(['zone_id' => Zone::query()->where('name', 'Abidjan · Cocody')->value('id'), 'address' => 'Riviera Golf, villa 12']);
        $this->postJson($url, $this->option($request))
            ->assertOk()
            ->assertJsonPath('services.0.propositions.0.lieu', 'Abidjan · Cocody')
            ->assertJsonPath('services.0.propositions.0.adresse', 'Riviera Golf, villa 12');
    }

    public function test_vehicle_options_follow_driver_and_type_choices(): void
    {
        $request = $this->assignedRequest(['service' => 'location-vehicule', 'reponses' => [
            'dates' => ['debut' => now()->addDays(20)->toDateString(), 'fin' => now()->addDays(23)->toDateString()],
            'chauffeur' => 'Oui',
            'remise' => Zone::query()->where('name', 'Abidjan · Cocody')->value('id'),
            'categorie' => 'SUV',
            'budget' => '40 000 à 60 000 F',
        ]]);
        $item = $request->items()->value('id');
        $sedan = Partner::query()->where('type', 'vehicle_renter')->first()->vehicles()->create(['model' => 'Toyota Corolla', 'category' => 'Berline', 'driver_available' => true, 'partner_price_per_day' => 20000, 'client_price_per_day' => 45000]);
        $this->suv->update(['category' => 'SUV', 'driver_available' => false]);

        $this->actingAs($this->agent->user)->getJson("/api/equipe/partenaires?service={$item}")->assertOk()
            ->assertJsonPath('vehicules.0.nom', 'Toyota Corolla')
            ->assertJsonPath('vehicules.0.ecarts', ['pas un SUV'])
            ->assertJsonPath('vehicules.1.ecarts', ['sans chauffeur']);

        $option = ['coutPartenaire' => 25000, 'prixUnitaire' => 50000, 'quantite' => 4, 'fraisGsf' => 15000, 'description' => null];
        $this->postJson("/api/equipe/demandes/{$request->id}/propositions", $this->option($request, [...$option, 'bien' => $sedan->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['options.0.bien']);

        $this->suv->update(['driver_available' => true]);
        $this->postJson("/api/equipe/demandes/{$request->id}/propositions", $this->option($request, [...$option, 'bien' => $this->suv->id]))
            ->assertOk()
            ->assertJsonPath('services.0.unite', 'jour')
            ->assertJsonPath('services.0.propositions.0.bien.nom', 'Toyota RAV4')
            ->assertJsonPath('services.0.propositions.0.total', 200000);
    }

    public function test_agent_sends_a_detailed_quote(): void
    {
        $request = $this->landVisit();
        $item = $request->items()->value('id');
        $quote = ['service' => $item, 'fraisGsf' => 10000, 'acompte' => 50, 'valableJusquau' => now()->addDays(5)->toDateString()];

        $this->actingAs($this->agent->user)->postJson("/api/equipe/demandes/{$request->id}/propositions", [...$quote, 'lignes' => [
            ['libelle' => 'Visite et photos', 'type' => 'service', 'montant' => 30000],
            ['libelle' => 'Vue aérienne par drone', 'type' => 'option', 'montant' => 25000],
            ['libelle' => 'Frais de déplacement', 'type' => 'frais_officiels', 'montant' => 5000],
        ]])->assertOk()
            ->assertJsonPath('services.0.devisDetaille', true)
            ->assertJsonPath('services.0.choixClient', null)
            ->assertJsonPath('services.0.propositions.0.libelle', 'Devis')
            ->assertJsonPath('services.0.propositions.0.total', 60000)
            ->assertJsonPath('services.0.propositions.0.fraisGsf', 10000)
            ->assertJsonPath('services.0.propositions.0.acompte', 50)
            ->assertJsonPath('services.0.propositions.0.lignes.2.type', 'frais_officiels');

        $this->postJson("/api/equipe/demandes/{$request->id}/propositions", $quote)
            ->assertUnprocessable()->assertJsonValidationErrors(['lignes']);
        $this->postJson("/api/equipe/demandes/{$request->id}/propositions", [...$quote, 'lignes' => [['libelle' => 'Rien', 'type' => 'service', 'montant' => 0]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['lignes']);
        $this->postJson("/api/equipe/demandes/{$request->id}/propositions", [...$quote, 'options' => [['prixUnitaire' => 1, 'quantite' => 1, 'fraisGsf' => 0]]])
            ->assertUnprocessable()->assertJsonValidationErrors(['options', 'lignes']);
    }

    public function test_invalid_proposals_are_explained(): void
    {
        $request = $this->stay();
        $this->actingAs($this->agent->user);
        $url = "/api/equipe/demandes/{$request->id}/propositions";

        $this->postJson($url, $this->option($request, ['fraisGsf' => null, 'prixUnitaire' => 0], ['acompte' => 120, 'valableJusquau' => now()->subDay()->toDateString()]))
            ->assertUnprocessable()->assertJsonValidationErrors(['options.0.fraisGsf', 'options.0.prixUnitaire', 'acompte', 'valableJusquau']);
        $this->postJson($url, $this->option($request, ['bien' => $this->suv->id]))
            ->assertUnprocessable()->assertJsonValidationErrors(['options.0.bien']);
        $this->postJson($url, $this->option($request, ['bien' => null, 'description' => null]))
            ->assertUnprocessable()->assertJsonValidationErrors(['options.0.description']);
        $this->postJson($url, $this->option($request, [], ['lignes' => [['libelle' => 'X', 'type' => 'service', 'montant' => 1]]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['lignes']);
        $this->postJson($url, $this->option($request, [], ['service' => 'pas-un-identifiant']))
            ->assertUnprocessable()->assertJsonValidationErrors(['service']);
        $this->postJson($url, $this->option($request, [], ['options' => array_fill(0, 6, $this->option($request)['options'][0])]))
            ->assertUnprocessable()->assertJsonValidationErrors(['options']);

        // Un service à prix fixe ne passe pas par une proposition
        $other = $this->assignedRequest(['service' => 'autre-demande', 'reponses' => ['description' => 'Un traiteur']]);
        $fixed = $this->assignedRequest(['service' => 'casier-judiciaire', 'reponses' => ['lieu_naissance' => 'Abidjan']]);
        $this->actingAs($this->agent->user)->postJson("/api/equipe/demandes/{$fixed->id}/propositions", $this->option($fixed))
            ->assertUnprocessable()->assertJsonValidationErrors(['service']);
        // Prestation d'une autre demande
        $this->postJson($url, $this->option($request, [], ['service' => $other->items()->value('id')]))
            ->assertUnprocessable()->assertJsonValidationErrors(['service']);
    }

    public function test_only_the_assigned_agent_proposes(): void
    {
        $request = $this->stay();
        $url = "/api/equipe/demandes/{$request->id}/propositions";

        $this->actingAs($this->agent()->user)->postJson($url, $this->option($request))->assertForbidden();
        $this->actingAs($this->client)->postJson($url, $this->option($request))->assertForbidden();

        $coordinator = User::factory()->create();
        $coordinator->assignRole(Role::Coordinator->value);
        $coordinator->employee()->create(['job_title' => 'Coordinatrice']);
        $this->actingAs($coordinator)->postJson($url, $this->option($request))->assertForbidden();
    }

    public function test_agent_withdraws_a_proposal_not_yet_accepted(): void
    {
        $request = $this->stay();
        $this->actingAs($this->agent->user);
        $proposal = $this->postJson("/api/equipe/demandes/{$request->id}/propositions", $this->option($request))->json('services.0.propositions.0.id');

        $this->actingAs($this->agent()->user)->deleteJson("/api/equipe/propositions/{$proposal}")->assertForbidden();

        $this->actingAs($this->agent->user)->deleteJson("/api/equipe/propositions/{$proposal}")
            ->assertOk()
            ->assertJsonPath('statut', 'assigned')
            ->assertJsonPath('services.0.propositions.0.statut', 'withdrawn');
        $this->deleteJson("/api/equipe/propositions/{$proposal}")->assertUnprocessable();

        // Le libellé d'une proposition retirée n'est pas réutilisé
        $this->postJson("/api/equipe/demandes/{$request->id}/propositions", $this->option($request))
            ->assertOk()
            ->assertJsonPath('statut', 'proposals_sent')
            ->assertJsonPath('services.0.propositions.1.libelle', 'Option B');
    }

    public function test_options_carry_photos_that_only_the_people_concerned_can_see(): void
    {
        Storage::fake();
        $request = $this->stay();
        $this->actingAs($this->agent->user);

        $first = $this->post('/api/equipe/photos', ['photo' => UploadedFile::fake()->image('salon.jpg')], ['Accept' => 'application/json'])->assertCreated()->json('id');
        $second = $this->post('/api/equipe/photos', ['photo' => UploadedFile::fake()->image('chambre.jpg')], ['Accept' => 'application/json'])->assertCreated()->json('id');
        $this->post('/api/equipe/photos', ['photo' => UploadedFile::fake()->create('contrat.pdf', 10, 'application/pdf')], ['Accept' => 'application/json'])
            ->assertUnprocessable()->assertJsonValidationErrors(['photo']);

        $response = $this->postJson("/api/equipe/demandes/{$request->id}/propositions", $this->option($request, ['photos' => [$first, $second]]))
            ->assertOk()
            ->assertJsonCount(2, 'services.0.propositions.0.photos')
            ->assertJsonPath('services.0.propositions.0.photos.0.id', $first);
        $url = $response->json('services.0.propositions.0.photos.0.url');

        // Une photo déjà rattachée ne resert pas
        $this->postJson("/api/equipe/demandes/{$request->id}/propositions", $this->option($request, ['photos' => [$first]]))
            ->assertUnprocessable()->assertJsonValidationErrors(['options.0.photos']);

        // Le client de la demande voit la photo ; un autre client ou un autre agent, non
        $this->actingAs($this->client)->get($url)->assertOk();
        $stranger = User::factory()->create();
        $stranger->assignRole(Role::Client->value);
        $stranger->clientProfile()->create(['country_of_residence' => 'France', 'display_currency' => 'EUR']);
        $this->actingAs($stranger)->get($url)->assertNotFound();
        $this->actingAs($this->agent()->user)->get($url)->assertNotFound();
        $this->actingAs($this->client)->post('/api/equipe/photos', ['photo' => UploadedFile::fake()->image('x.jpg')], ['Accept' => 'application/json'])->assertForbidden();
    }

    public function test_a_vehicle_outside_partners_needs_a_brand_and_series(): void
    {
        $request = $this->assignedRequest(['service' => 'location-vehicule', 'reponses' => [
            'dates' => ['debut' => now()->addDays(20)->toDateString(), 'fin' => now()->addDays(23)->toDateString()],
            'chauffeur' => 'Non',
            'remise' => Zone::query()->where('name', 'Abidjan · Cocody')->value('id'),
            'budget' => '25 000 à 40 000 F',
        ]]);
        $this->actingAs($this->agent->user);
        $url = "/api/equipe/demandes/{$request->id}/propositions";
        $option = ['bien' => null, 'description' => null, 'coutPartenaire' => null, 'prixUnitaire' => 30000, 'quantite' => 4, 'fraisGsf' => 10000];

        $this->postJson($url, $this->option($request, $option))
            ->assertUnprocessable()->assertJsonValidationErrors(['options.0.marque', 'options.0.serie']);
        $this->postJson($url, $this->option($request, [...$option, 'marque' => 'Trabant', 'serie' => '601']))
            ->assertUnprocessable()->assertJsonValidationErrors(['options.0.marque']);

        $this->postJson($url, $this->option($request, [...$option, 'marque' => 'Hyundai', 'serie' => 'Tucson 2022']))
            ->assertOk()
            ->assertJsonPath('services.0.propositions.0.marque', 'Hyundai')
            ->assertJsonPath('services.0.propositions.0.serie', 'Tucson 2022')
            ->assertJsonPath('services.0.propositions.0.bien', ['type' => 'vehicule', 'nom' => 'Hyundai Tucson 2022', 'partenaire' => false]);

        $this->getJson('/api/equipe/partenaires')->assertOk()->assertJsonFragment(['marques' => VehicleBrands::ALL]);
    }

    public function test_team_sees_partner_assets_with_their_price(): void
    {
        $this->actingAs($this->agent->user)->getJson('/api/equipe/partenaires')
            ->assertOk()
            ->assertJsonPath('residences.0.nom', 'Villa Riviera 3')
            ->assertJsonPath('residences.0.prixPartenaire', 42000)
            ->assertJsonPath('vehicules.0.prixClient', 35000);

        $this->actingAs($this->client)->getJson('/api/equipe/partenaires')->assertForbidden();
    }
}

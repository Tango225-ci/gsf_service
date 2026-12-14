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
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ZoneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lot 4, tâche 4.4 : le client compare les propositions, en accepte une par prestation ; les montants sont figés.
 */
class AcceptProposalTest extends TestCase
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

    /**
     * Séjour avec deux options : A, la villa (55 000 × 7, frais 40 000) ; B, un appartement (60 000 × 7, frais 35 000).
     *
     * @return array{0: ServiceRequest, 1: string, 2: string}
     */
    private function stayWithTwoOptions(): array
    {
        $request = $this->stay();
        $payload = $this->option($request);
        $payload['options'][] = ['bien' => null, 'description' => 'Appartement 3 pièces', 'lieu' => Zone::query()->where('name', 'Abidjan · Cocody')->value('id'), 'adresse' => 'Riviera 3', 'prixUnitaire' => 60000, 'quantite' => 7, 'fraisGsf' => 35000];
        $this->actingAs($this->agent->user)->postJson("/api/equipe/demandes/{$request->id}/propositions", $payload)->assertOk();
        $ids = $request->items()->first()->proposals()->orderBy('label')->pluck('id');

        return [$request, $ids[0], $ids[1]];
    }

    public function test_client_sees_the_proposals_without_partner_price(): void
    {
        [$request] = $this->stayWithTwoOptions();

        $response = $this->actingAs($this->client)->getJson("/api/demandes/{$request->id}")->assertOk()
            ->assertJsonPath('services.0.propositions.0.libelle', 'Option A')
            ->assertJsonPath('services.0.propositions.0.bien.nom', 'Villa Riviera 3')
            ->assertJsonPath('services.0.propositions.0.prixUnitaire', 55000)
            ->assertJsonPath('services.0.propositions.0.expiree', false)
            ->assertJsonPath('services.0.propositions.1.lieu', 'Abidjan · Cocody')
            ->assertJsonPath('services.0.propositionAcceptee', null);
        $this->assertStringNotContainsString('coutPartenaire', $response->getContent());
        $this->assertStringNotContainsString('partenaire', $response->getContent());
    }

    public function test_client_accepts_an_option_and_the_amounts_are_frozen(): void
    {
        [$request, $optionA, $optionB] = $this->stayWithTwoOptions();

        $this->actingAs($this->client)->postJson("/api/demandes/{$request->id}/acceptation", ['choix' => [$optionB]])
            ->assertOk()
            ->assertJsonPath('statut', 'proposal_accepted')
            ->assertJsonPath('services.0.propositionAcceptee', $optionB)
            ->assertJsonPath('services.0.surDevis', false)
            ->assertJsonPath('services.0.montant', 420000)
            // L'option A, déclinée, n'est plus montrée
            ->assertJsonCount(1, 'services.0.propositions')
            ->assertJsonPath('services.0.propositions.0.statut', 'accepted')
            ->assertJsonPath('montants.complet', true)
            ->assertJsonPath('montants.sousTotal', 420000)
            ->assertJsonPath('montants.fraisGsf', 35000)
            ->assertJsonPath('montants.total', 455000)
            // 30 % de 420 000 + frais GSF
            ->assertJsonPath('montants.acompte', 161000)
            ->assertJsonPath('montants.solde', 294000)
            ->assertJsonPath('suivi.2.commentaire', 'Proposition acceptée : Résidence meublée (Option B)');

        $this->assertDatabaseHas('proposals', ['id' => $optionA, 'status' => 'declined']);

        // Une seule acceptation
        $this->postJson("/api/demandes/{$request->id}/acceptation", ['choix' => [$optionA]])
            ->assertUnprocessable()->assertJsonValidationErrors(['choix']);
    }

    public function test_client_accepts_a_detailed_quote(): void
    {
        $request = $this->assignedRequest(['service' => 'visite-terrain', 'reponses' => [
            'terrain' => $this->client->clientProfile->assets()->create(['label' => 'Lot 12', 'type' => 'land', 'title_type' => 'acd'])->id,
            'prestations' => ['Photos'],
        ]]);
        $this->actingAs($this->agent->user)->postJson("/api/equipe/demandes/{$request->id}/propositions", [
            'service' => $request->items()->value('id'), 'fraisGsf' => 10000, 'acompte' => 50, 'valableJusquau' => now()->addDays(5)->toDateString(),
            'lignes' => [
                ['libelle' => 'Visite et photos', 'type' => 'service', 'montant' => 55000],
                ['libelle' => 'Frais de déplacement', 'type' => 'frais_officiels', 'montant' => 5000],
            ],
        ])->assertOk();
        $quote = $request->items()->first()->proposals()->value('id');

        // 50 % des prestations + frais officiels + frais GSF à la commande
        $this->actingAs($this->client)->postJson("/api/demandes/{$request->id}/acceptation", ['choix' => [$quote]])
            ->assertOk()
            ->assertJsonPath('services.0.montant', 55000)
            ->assertJsonPath('services.0.fraisOfficiels', 5000)
            ->assertJsonPath('montants.total', 70000)
            ->assertJsonPath('montants.acompte', 42500)
            ->assertJsonPath('montants.solde', 27500);
    }

    public function test_choices_are_checked(): void
    {
        [$request, $optionA, $optionB] = $this->stayWithTwoOptions();
        [$other] = $this->stayWithTwoOptions();
        $foreign = $other->items()->first()->proposals()->value('id');

        $this->actingAs($this->client)->postJson("/api/demandes/{$request->id}/acceptation", ['choix' => [$optionA, $optionB]])
            ->assertUnprocessable()->assertJsonValidationErrors(['choix']);
        $this->postJson("/api/demandes/{$request->id}/acceptation", ['choix' => [$foreign]])
            ->assertUnprocessable()->assertJsonValidationErrors(['choix']);
        $this->postJson("/api/demandes/{$request->id}/acceptation", ['choix' => []])
            ->assertUnprocessable()->assertJsonValidationErrors(['choix']);

        // Expirée : plus acceptable
        $this->travel(4)->days();
        $this->getJson("/api/demandes/{$request->id}")->assertJsonPath('services.0.propositions.0.expiree', true);
        $this->postJson("/api/demandes/{$request->id}/acceptation", ['choix' => [$optionA]])
            ->assertUnprocessable()->assertJsonValidationErrors(['choix']);
    }

    public function test_only_the_client_of_the_request_accepts(): void
    {
        [$request, $optionA] = $this->stayWithTwoOptions();
        $stranger = User::factory()->create();
        $stranger->assignRole(Role::Client->value);
        $stranger->clientProfile()->create(['country_of_residence' => 'France', 'display_currency' => 'EUR']);

        $this->actingAs($stranger)->postJson("/api/demandes/{$request->id}/acceptation", ['choix' => [$optionA]])->assertForbidden();
        $this->actingAs($this->agent->user)->postJson("/api/demandes/{$request->id}/acceptation", ['choix' => [$optionA]])->assertForbidden();
    }
}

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
 * Lot 4, tâche 4.6 : expiration automatique des propositions et alertes de retard (demandes:alertes).
 */
class RequestAlertsTest extends TestCase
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

    private function coordinator(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::Coordinator->value);
        $user->employee()->create(['job_title' => 'Coordinatrice']);

        return $user;
    }

    /**
     * @return list<string>
     */
    private function texts(User $user): array
    {
        return $user->notifications()->get()->pluck('data.text')->all();
    }

    public function test_expired_proposals_are_closed_and_everyone_is_told(): void
    {
        $coordinator = $this->coordinator();
        $request = $this->stay();
        $this->actingAs($this->agent->user)->postJson("/api/equipe/demandes/{$request->id}/propositions", $this->option($request))->assertOk();

        // Encore valable : rien ne change
        $this->artisan('demandes:alertes')->assertSuccessful();
        $this->assertDatabaseHas('proposals', ['status' => 'sent']);

        $this->travel(4)->days();
        $this->artisan('demandes:alertes')->expectsOutputToContain('1 proposition(s) expirée(s)')->assertSuccessful();

        $this->assertDatabaseHas('proposals', ['status' => 'expired']);
        $this->assertSame('assigned', $request->fresh()->status->value);
        $this->assertContains('Proposition expirée : Résidence meublée (Option A)', $this->texts($this->client));
        $this->assertContains('Propositions expirées sans choix du client : Résidence meublée (Option A). Proposez à nouveau ou relancez le client.', $this->texts($this->agent->user));
        $this->assertCount(1, $this->texts($coordinator));

        // Le client ne peut plus l'accepter, et l'agent peut proposer à nouveau
        $this->actingAs($this->client)->getJson("/api/demandes/{$request->id}")->assertJsonCount(0, 'services.0.propositions');
        $this->actingAs($this->agent->user)->getJson("/api/equipe/demandes/{$request->id}")->assertJsonPath('services.0.aProposer', true);
    }

    public function test_client_is_reminded_once_before_proposals_expire(): void
    {
        $request = $this->stay();
        $this->actingAs($this->agent->user)->postJson("/api/equipe/demandes/{$request->id}/propositions", $this->option($request))->assertOk();

        $this->travel(54)->hours();
        $this->artisan('demandes:alertes');
        $this->artisan('demandes:alertes');

        $reminders = array_values(array_filter($this->texts($this->client), fn (string $text): bool => str_starts_with($text, 'Vos propositions expirent')));
        $this->assertCount(1, $reminders);
        $this->actingAs($this->client)->getJson('/api/notifications')->assertJsonPath('notifications.0.type', 'alerte');
    }

    public function test_team_is_alerted_once_about_unassigned_near_and_late_requests(): void
    {
        $coordinator = $this->coordinator();

        // Pas affectée depuis plus de 24 h
        $this->actingAs($this->client)->postJson('/api/demandes', ['services' => [['service' => 'autre-demande', 'reponses' => ['description' => 'Traiteur']]]])->assertCreated();
        // Affectée, arrivée dans 2 jours, rien proposé
        $near = $this->stay();
        $near->update(['due_at' => now()->addDays(2)]);
        // Affectée, arrivée passée
        $late = $this->stay();
        $late->update(['due_at' => now()->subDay()]);

        $this->travel(25)->hours();
        $this->artisan('demandes:alertes')->assertSuccessful();
        $this->artisan('demandes:alertes')->assertSuccessful();

        $texts = $this->texts($coordinator);
        $this->assertCount(3, $texts);
        $this->assertContains('À affecter depuis plus de 24 h', $texts);
        $this->assertContains('Échéance le '.$near->due_at->format('d/m/Y')." et rien n'a encore été proposé au client", $texts);
        $this->assertContains('En retard : échéance dépassée ('.$late->due_at->format('d/m/Y').')', $texts);

        // L'agent reçoit celles de ses demandes ; le client ne voit rien de tout cela
        $this->assertCount(2, $this->texts($this->agent->user));
        $this->assertCount(0, $this->texts($this->client));
        $this->actingAs($this->agent->user)->getJson("/api/equipe/demandes/{$late->id}")
            ->assertJsonPath('suivi.1.commentaire', 'En retard : échéance dépassée ('.$late->due_at->format('d/m/Y').')')
            ->assertJsonPath('suivi.1.visibleClient', false);
    }
}

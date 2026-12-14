<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\ServiceCategory;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ZoneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lot 4, tâches 4.1 et 4.2 : le coordinateur voit et affecte les demandes, l'agent voit les siennes.
 */
class TeamRequestTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private Employee $coordinator;

    private Employee $staySpecialist;

    private Employee $surveyor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, ZoneSeeder::class, CatalogSeeder::class]);

        $this->client = User::factory()->create(['first_name' => 'Aïcha', 'last_name' => 'Koné', 'phone' => '+33600000001']);
        $this->client->assignRole(Role::Client->value);
        $this->client->clientProfile()->create(['country_of_residence' => 'France', 'city' => 'Lyon', 'display_currency' => 'EUR', 'whatsapp' => '+33600000001']);

        $this->coordinator = $this->employee(Role::Coordinator, 'Coordinatrice');
        $this->staySpecialist = $this->employee(Role::Agent, 'Agent', ['sejour', 'demarches']);
        $this->surveyor = $this->employee(Role::Agent, 'Géomètre', ['foncier']);
    }

    /**
     * @param  list<string>  $skills
     */
    private function employee(Role $role, string $jobTitle, array $skills = []): Employee
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $employee = $user->employee()->create(['job_title' => $jobTitle]);
        $employee->skills()->sync(ServiceCategory::query()->whereIn('slug', $skills)->pluck('id'));

        return $employee;
    }

    private function sendRequest(string $description = 'Trouver un traiteur'): string
    {
        return $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [['service' => 'autre-demande', 'reponses' => ['description' => $description]]],
        ])->assertCreated()->json('id');
    }

    public function test_coordinator_sees_every_open_request_with_the_client_contact(): void
    {
        $id = $this->sendRequest();

        $this->actingAs($this->coordinator->user)->getJson('/api/equipe/demandes')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $id)
            ->assertJsonPath('0.agent', null)
            ->assertJsonPath('0.client.nom', 'Aïcha Koné')
            ->assertJsonPath('0.client.whatsapp', '+33600000001')
            ->assertJsonPath('0.services.0.reponses.0.valeur', 'Trouver un traiteur');
    }

    public function test_agents_are_suggested_by_skill_then_by_load(): void
    {
        $id = $this->sendRequest();
        $landRequest = $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [['service' => 'visite-terrain', 'reponses' => [
                'terrain' => $this->client->clientProfile->assets()->create(['label' => 'Lot 12', 'type' => 'land', 'title_type' => 'acd'])->id,
                'prestations' => ['Photos'],
            ]]],
        ])->assertCreated()->json('id');

        $this->actingAs($this->coordinator->user)->getJson("/api/equipe/agents?demande={$landRequest}")
            ->assertOk()
            ->assertJsonCount(2)
            ->assertJsonPath('0.id', $this->surveyor->id)
            ->assertJsonPath('0.suggere', true)
            ->assertJsonPath('1.suggere', false);

        // Charge : la demande affectée compte dans les dossiers de l'agent
        $this->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => $this->surveyor->id])->assertOk();
        $this->getJson('/api/equipe/agents')->assertOk()
            ->assertJsonPath('0.id', $this->staySpecialist->id)
            ->assertJsonPath('1.dossiers', 1);
    }

    public function test_coordinator_assigns_then_reassigns_a_request(): void
    {
        $id = $this->sendRequest();

        $this->actingAs($this->coordinator->user)
            ->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => $this->staySpecialist->id, 'note' => 'Joignable le soir'])
            ->assertOk()
            ->assertJsonPath('statut', 'assigned')
            ->assertJsonPath('agent.id', $this->staySpecialist->id)
            ->assertJsonPath('affectation.note', 'Joignable le soir')
            ->assertJsonPath('affectation.par', $this->coordinator->user->fullName());

        $this->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => $this->staySpecialist->id])
            ->assertUnprocessable();

        $this->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => $this->surveyor->id])
            ->assertOk()
            ->assertJsonPath('agent.id', $this->surveyor->id)
            ->assertJsonPath('affectation.note', null);

        $this->assertDatabaseCount('assignments', 2);
        $this->assertDatabaseHas('assignments', ['agent_id' => $this->staySpecialist->id, 'end_reason' => 'Réaffectée']);

        // Le client voit qui suit sa demande
        $this->actingAs($this->client)->getJson("/api/demandes/{$id}")
            ->assertOk()
            ->assertJsonPath('agent.nom', $this->surveyor->user->fullName())
            ->assertJsonPath('suivi.2.commentaire', 'Nouvel agent : '.$this->surveyor->user->fullName());
    }

    public function test_assignment_needs_an_active_agent(): void
    {
        $id = $this->sendRequest();
        $this->staySpecialist->update(['active' => false]);

        $this->actingAs($this->coordinator->user)->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => $this->staySpecialist->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['agent']);
        $this->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => $this->coordinator->id])
            ->assertUnprocessable()->assertJsonValidationErrors(['agent']);
        $this->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => 'Yao'])
            ->assertUnprocessable()->assertJsonValidationErrors(['agent']);
    }

    public function test_agent_sees_only_assigned_requests(): void
    {
        $mine = $this->sendRequest('Un traiteur');
        $other = $this->sendRequest('Un photographe');
        $this->actingAs($this->coordinator->user)->postJson("/api/equipe/demandes/{$mine}/affectation", ['agent' => $this->staySpecialist->id, 'note' => 'Client pressé'])->assertOk();

        $this->actingAs($this->staySpecialist->user)->getJson('/api/equipe/demandes')
            ->assertOk()->assertJsonCount(1)->assertJsonPath('0.id', $mine);
        $this->getJson("/api/equipe/demandes/{$mine}")->assertOk()
            ->assertJsonPath('affectation.note', 'Client pressé')
            ->assertJsonPath('suivi.1.visibleClient', true);
        $this->getJson("/api/equipe/demandes/{$other}")->assertNotFound();
    }

    public function test_only_the_team_can_use_these_routes(): void
    {
        $id = $this->sendRequest();

        $this->actingAs($this->client)->getJson('/api/equipe/demandes')->assertForbidden();
        $this->getJson('/api/equipe/agents')->assertForbidden();
        $this->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => $this->staySpecialist->id])->assertForbidden();

        $this->actingAs($this->staySpecialist->user)->getJson('/api/equipe/agents')->assertForbidden();
        $this->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => $this->staySpecialist->id])->assertForbidden();
        $this->getJson('/api/equipe/demandes/pas-un-identifiant')->assertNotFound();
    }
}

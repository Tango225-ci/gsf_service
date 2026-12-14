<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ZoneSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Lot 6, tâche 6.5 (début) : le client reçoit une notification dans l'app à chaque changement de sa demande.
 */
class NotificationTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private Employee $coordinator;

    private Employee $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, ZoneSeeder::class, CatalogSeeder::class]);

        $this->client = User::factory()->create(['first_name' => 'Aïcha', 'last_name' => 'Koné']);
        $this->client->assignRole(Role::Client->value);
        $this->client->clientProfile()->create(['country_of_residence' => 'France', 'city' => 'Lyon', 'display_currency' => 'EUR']);

        $this->coordinator = $this->employee(Role::Coordinator);
        $this->agent = $this->employee(Role::Agent);
    }

    private function employee(Role $role): Employee
    {
        $user = User::factory()->create();
        $user->assignRole($role->value);
        $employee = $user->employee()->create(['job_title' => 'Agent']);
        $employee->skills()->sync(ServiceCategory::query()->pluck('id'));

        return $employee;
    }

    private function sendRequest(): string
    {
        return $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [['service' => 'autre-demande', 'reponses' => ['description' => 'Trouver un traiteur']]],
        ])->assertCreated()->json('id');
    }

    public function test_client_is_notified_when_the_team_changes_the_request(): void
    {
        $id = $this->sendRequest();

        // Sa propre demande envoyée ne le notifie pas
        $this->getJson('/api/notifications/non-lues')->assertOk()->assertExactJson(['nonLues' => 0]);

        $this->actingAs($this->coordinator->user)->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => $this->agent->id])->assertOk();

        $number = ServiceRequest::query()->findOrFail($id)->number;
        $this->actingAs($this->client)->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonPath('nonLues', 1)
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.texte', 'Prise en charge par '.$this->agent->user->fullName())
            ->assertJsonPath('notifications.0.demande.id', $id)
            ->assertJsonPath('notifications.0.demande.numero', $number)
            ->assertJsonPath('notifications.0.lue', false);

        // L'équipe n'est pas notifiée des événements du client
        $this->assertCount(0, $this->coordinator->user->notifications);
    }

    public function test_internal_events_do_not_notify_the_client(): void
    {
        $id = $this->sendRequest();
        ServiceRequest::query()->findOrFail($id)->timeline()->create([
            'type' => 'note', 'comment' => 'Client difficile à joindre', 'visible_to_client' => false, 'occurred_at' => now(),
        ]);

        $this->assertCount(0, $this->client->notifications);
    }

    public function test_client_marks_notifications_as_read(): void
    {
        $id = $this->sendRequest();
        $this->actingAs($this->coordinator->user)->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => $this->agent->id])->assertOk();
        $other = $this->employee(Role::Agent);
        $this->postJson("/api/equipe/demandes/{$id}/affectation", ['agent' => $other->id])->assertOk();

        $this->actingAs($this->client)->getJson('/api/notifications')->assertJsonPath('nonLues', 2);
        $first = $this->client->notifications()->first();

        // Personne d'autre ne peut lire ses notifications
        $this->actingAs($this->coordinator->user)->postJson("/api/notifications/{$first->id}/lue")->assertNotFound();

        $this->actingAs($this->client)->postJson("/api/notifications/{$first->id}/lue")->assertOk()->assertExactJson(['nonLues' => 1]);
        $this->postJson('/api/notifications/lues')->assertOk()->assertExactJson(['nonLues' => 0]);
        $this->getJson('/api/notifications')->assertJsonPath('notifications.0.lue', true)->assertJsonPath('notifications.1.lue', true);
    }

    public function test_notifications_need_a_login(): void
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
    }
}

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
 * Messagerie dans l'app : l'agent écrit au client dans le fil de la demande, le client répond.
 */
class MessageTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private Employee $coordinator;

    private Employee $agent;

    private string $requestId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, ZoneSeeder::class, CatalogSeeder::class]);

        $this->client = User::factory()->create(['first_name' => 'Aïcha', 'last_name' => 'Koné']);
        $this->client->assignRole(Role::Client->value);
        $this->client->clientProfile()->create(['country_of_residence' => 'France', 'city' => 'Lyon', 'display_currency' => 'EUR']);

        $this->coordinator = $this->employee(Role::Coordinator);
        $this->agent = $this->employee(Role::Agent);

        $this->requestId = $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [['service' => 'autre-demande', 'reponses' => ['description' => 'Trouver un traiteur']]],
        ])->assertCreated()->json('id');
        $this->actingAs($this->coordinator->user)->postJson("/api/equipe/demandes/{$this->requestId}/affectation", ['agent' => $this->agent->id])->assertOk();
    }

    private function employee(Role $role): Employee
    {
        $user = User::factory()->create(['first_name' => 'Yao', 'last_name' => 'Kouassi']);
        $user->assignRole($role->value);
        $employee = $user->employee()->create(['job_title' => 'Agent']);
        $employee->skills()->sync(ServiceCategory::query()->pluck('id'));

        return $employee;
    }

    public function test_agent_writes_to_the_client_who_is_notified_and_replies(): void
    {
        // Après la notification de prise en charge
        $this->travel(1)->minutes();

        $this->actingAs($this->agent->user)->postJson("/api/conversations/{$this->requestId}", ['texte' => '  Bonjour, quel est votre budget ?  '])
            ->assertCreated()
            ->assertJsonPath('avec', 'Aïcha Koné')
            ->assertJsonPath('messages.0.texte', 'Bonjour, quel est votre budget ?')
            ->assertJsonPath('messages.0.deMoi', true)
            ->assertJsonPath('messages.0.duClient', false);

        // Le client voit le fil non lu et une notification qui ouvre la conversation
        $this->actingAs($this->client)->getJson('/api/conversations')
            ->assertOk()
            ->assertJsonPath('0.id', $this->requestId)
            ->assertJsonPath('0.avec', $this->agent->user->fullName())
            ->assertJsonPath('0.nonLus', 1)
            ->assertJsonPath('0.dernier.deMoi', false);
        $this->getJson('/api/notifications')
            ->assertJsonPath('notifications.0.type', 'message')
            ->assertJsonPath('notifications.0.texte', 'Message de '.$this->agent->user->fullName().' : Bonjour, quel est votre budget ?')
            ->assertJsonPath('notifications.0.demande.id', $this->requestId);

        // Ouvrir le fil marque le message lu
        $this->getJson("/api/conversations/{$this->requestId}")->assertOk()->assertJsonPath('messages.0.deMoi', false);
        $this->getJson('/api/conversations')->assertJsonPath('0.nonLus', 0);

        // Le client répond : l'agent affecté est notifié
        $this->postJson("/api/conversations/{$this->requestId}", ['texte' => '200 000 F'])->assertCreated()->assertJsonPath('messages.1.duClient', true);
        $this->assertSame(1, $this->agent->user->unreadNotifications()->count());
        $this->assertSame(0, $this->coordinator->user->unreadNotifications()->count());

        $this->actingAs($this->agent->user)->getJson("/api/conversations/{$this->requestId}")
            ->assertJsonPath('messages.0.lu', true)
            ->assertJsonPath('messages.1.lu', true);
    }

    public function test_only_the_client_the_assigned_agent_and_the_coordinator_see_the_thread(): void
    {
        $otherAgent = $this->employee(Role::Agent);
        $otherClient = User::factory()->create();
        $otherClient->assignRole(Role::Client->value);
        $otherClient->clientProfile()->create(['country_of_residence' => 'France', 'city' => 'Paris', 'display_currency' => 'EUR']);

        $this->actingAs($otherAgent->user)->getJson("/api/conversations/{$this->requestId}")->assertNotFound();
        $this->postJson("/api/conversations/{$this->requestId}", ['texte' => 'Bonjour'])->assertNotFound();
        $this->actingAs($otherClient)->getJson("/api/conversations/{$this->requestId}")->assertNotFound();
        $this->getJson('/api/conversations')->assertOk()->assertJsonCount(0);

        // Le coordinateur peut écrire ; il ne marque pas lus les messages destinés à l'agent
        $this->actingAs($this->client)->postJson("/api/conversations/{$this->requestId}", ['texte' => 'Bonjour'])->assertCreated();
        $this->actingAs($this->coordinator->user)->getJson("/api/conversations/{$this->requestId}")->assertOk()->assertJsonPath('messages.0.lu', false);
        $this->getJson('/api/conversations')->assertJsonCount(1);
    }

    public function test_message_text_is_required_and_limited(): void
    {
        $this->actingAs($this->agent->user)->postJson("/api/conversations/{$this->requestId}", ['texte' => '   '])
            ->assertUnprocessable()->assertJsonValidationErrors(['texte']);
        $this->postJson("/api/conversations/{$this->requestId}", ['texte' => str_repeat('a', 2001)])
            ->assertUnprocessable()->assertJsonValidationErrors(['texte']);
    }
}

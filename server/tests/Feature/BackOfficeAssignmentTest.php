<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Filament\Resources\ServiceRequests\Pages\ListServiceRequests;
use App\Models\Employee;
use App\Models\ServiceCategory;
use App\Models\ServiceRequest;
use App\Models\User;
use App\Support\RequestAssignment;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\RoleSeeder;
use Database\Seeders\ZoneSeeder;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot 4, tâche 4.1 (back-office) : le coordinateur voit les demandes et les affecte depuis le back-office,
 * avec les mêmes règles que dans l'app.
 */
class BackOfficeAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $client;

    private User $coordinator;

    private Employee $agent;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RoleSeeder::class, ZoneSeeder::class, CatalogSeeder::class]);

        $this->client = User::factory()->create(['first_name' => 'Aïcha', 'last_name' => 'Koné']);
        $this->client->assignRole(Role::Client->value);
        $this->client->clientProfile()->create(['country_of_residence' => 'France', 'city' => 'Lyon', 'display_currency' => 'EUR']);

        $this->coordinator = $this->staff(Role::Coordinator)->user;
        $this->agent = $this->staff(Role::Agent, ['sejour', 'autre']);

        Filament::setCurrentPanel('admin');
    }

    /**
     * @param  list<string>  $skills
     */
    private function staff(Role $role, array $skills = []): Employee
    {
        $user = User::factory()->withAppAuthentication()->create();
        $user->assignRole($role->value);
        $employee = $user->employee()->create(['job_title' => $role->label()]);
        $employee->skills()->sync(ServiceCategory::query()->whereIn('slug', $skills)->pluck('id'));

        return $employee;
    }

    private function sendRequest(): ServiceRequest
    {
        $id = $this->actingAs($this->client)->postJson('/api/demandes', [
            'services' => [['service' => 'autre-demande', 'reponses' => ['description' => 'Trouver un traiteur']]],
        ])->assertCreated()->json('id');

        return ServiceRequest::query()->findOrFail($id);
    }

    public function test_coordinator_assigns_then_reassigns_from_the_back_office(): void
    {
        $request = $this->sendRequest();
        $other = $this->staff(Role::Agent);
        $this->actingAs($this->coordinator);

        Livewire::test(ListServiceRequests::class)
            ->assertCanSeeTableRecords([$request])
            ->callAction(TestAction::make('assign')->table($request), ['agent' => $this->agent->id, 'note' => 'Joignable le soir'])
            ->assertHasNoFormErrors()
            ->assertNotified();

        $request->refresh();
        $this->assertSame($this->agent->id, $request->assigned_agent_id);
        $this->assertSame('assigned', $request->status->value);
        $this->assertDatabaseHas('assignments', ['agent_id' => $this->agent->id, 'note' => 'Joignable le soir', 'assigned_by_id' => $this->coordinator->employee->id]);
        // Le client est prévenu, comme depuis l'app
        $this->assertSame(1, $this->client->unreadNotifications()->count());

        Livewire::test(ListServiceRequests::class)
            ->callAction(TestAction::make('assign')->table($request), ['agent' => $other->id])
            ->assertHasNoFormErrors();

        $this->assertSame($other->id, $request->fresh()->assigned_agent_id);
        $this->assertDatabaseHas('assignments', ['agent_id' => $this->agent->id, 'end_reason' => 'Réaffectée']);
    }

    public function test_suggested_agents_come_first_then_the_least_busy(): void
    {
        $request = $this->sendRequest();
        $surveyor = $this->staff(Role::Agent, ['foncier']);
        $busy = $this->staff(Role::Agent, ['autre']);
        app(RequestAssignment::class)->assign($this->sendRequest(), $busy, $this->coordinator);

        $agents = app(RequestAssignment::class)->agents($request);

        $this->assertSame([$this->agent->id, $busy->id, $surveyor->id], $agents->pluck('id')->all());
        $this->assertTrue($agents[0]->suggested);
        $this->assertSame(1, $agents[1]->open_requests_count);
    }

    public function test_only_coordinator_and_admin_assign(): void
    {
        $request = $this->sendRequest();

        $this->actingAs($this->staff(Role::Manager)->user);
        Livewire::test(ListServiceRequests::class)
            ->assertCanSeeTableRecords([$request])
            ->assertActionHidden(TestAction::make('assign')->table($request));

        $this->actingAs($this->staff(Role::Admin)->user);
        Livewire::test(ListServiceRequests::class)
            ->assertActionVisible(TestAction::make('assign')->table($request));
    }
}

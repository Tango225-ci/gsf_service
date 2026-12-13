<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Filament\Resources\Employees\Pages\CreateEmployee;
use App\Filament\Resources\Employees\Pages\EditEmployee;
use App\Filament\Resources\Employees\Pages\ListEmployees;
use App\Models\Employee;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Comptes du personnel créés par l'admin uniquement (lot 1, tâche 1.3).
 */
class StaffAccountsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->admin = $this->staff(Role::Admin);
        $this->actingAs($this->admin);
        Filament::setCurrentPanel('admin');
    }

    private function staff(Role $role, array $attributes = []): User
    {
        $user = User::factory()->withAppAuthentication()->create($attributes);
        $user->assignRole($role->value);
        $user->employee()->create(['job_title' => $role->label()]);

        return $user;
    }

    public function test_admin_creates_a_geometer_agent(): void
    {
        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'first_name' => 'Didier',
                'last_name' => 'K.',
                'email' => 'Didier@GSF.test',
                'phone' => '+225 07 00 00 00 13',
                'role' => Role::Agent->value,
                'job_title' => 'Géomètre',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $user = User::query()->where('email', 'didier@gsf.test')->sole();
        $this->assertSame('+2250700000013', $user->phone);
        $this->assertTrue($user->hasRole(Role::Agent->value));
        $this->assertNull($user->password);
        $this->assertSame('Géomètre', $user->employee->job_title);
        $this->assertTrue($user->employee->active);
    }

    public function test_back_office_roles_need_a_password(): void
    {
        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'first_name' => 'Mariam', 'last_name' => 'C.', 'email' => 'mariam@gsf.test', 'role' => Role::Coordinator->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['password' => 'required']);

        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'first_name' => 'Mariam', 'last_name' => 'C.', 'email' => 'mariam@gsf.test', 'role' => Role::Coordinator->value,
                'password' => 'un-mot-de-passe-solide',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertTrue(Hash::check('un-mot-de-passe-solide', User::query()->where('email', 'mariam@gsf.test')->value('password')));
    }

    public function test_email_and_phone_must_be_unique(): void
    {
        $this->staff(Role::Agent, ['email' => 'yao@gsf.test', 'phone' => '+2250700000011']);

        Livewire::test(CreateEmployee::class)
            ->fillForm([
                'first_name' => 'Yao', 'last_name' => 'Bis', 'email' => 'yao@gsf.test', 'phone' => '+225 07 00 00 00 11', 'role' => Role::Agent->value,
            ])
            ->call('create')
            ->assertHasFormErrors(['email', 'phone']);
    }

    public function test_admin_suspends_an_agent_and_revokes_app_access(): void
    {
        $agent = $this->staff(Role::Agent);
        $agent->createToken('app');

        Livewire::test(EditEmployee::class, ['record' => $agent->employee->getKey()])
            ->fillForm(['status' => UserStatus::Suspended->value, 'role' => Role::Coordinator->value])
            ->call('save')
            ->assertHasNoFormErrors();

        $agent->refresh();
        $this->assertSame(UserStatus::Suspended, $agent->status);
        $this->assertTrue($agent->hasRole(Role::Coordinator->value));
        $this->assertSame(0, $agent->tokens()->count());
    }

    public function test_admin_cannot_change_own_role_or_status(): void
    {
        Livewire::test(EditEmployee::class, ['record' => $this->admin->employee->getKey()])
            ->assertFormFieldIsDisabled('role')
            ->assertFormFieldIsDisabled('status');
    }

    public function test_admin_resets_lost_two_factor(): void
    {
        $agent = $this->staff(Role::Coordinator);

        Livewire::test(EditEmployee::class, ['record' => $agent->employee->getKey()])
            ->callAction('resetTwoFactor');

        $agent->refresh();
        $this->assertFalse($agent->two_factor_enabled);
        $this->assertNull($agent->getAppAuthenticationSecret());
    }

    public function test_only_admins_manage_staff(): void
    {
        Livewire::test(ListEmployees::class)->assertOk()->assertCanSeeTableRecords(Employee::all());

        $this->actingAs($this->staff(Role::Manager));
        $this->get('/admin/personnel')->assertForbidden();
        $this->get('/admin/personnel/create')->assertForbidden();

        $this->actingAs($this->staff(Role::Coordinator));
        $this->get('/admin/personnel')->assertForbidden();
    }
}

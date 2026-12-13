<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Le back-office (/admin) est réservé au coordinateur, aux managers et aux admins,
 * avec la double authentification obligatoire.
 */
class BackOfficeAccessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    /**
     * @return array<string, array{Role, int}>
     */
    public static function roles(): array
    {
        return [
            'admin' => [Role::Admin, 200],
            'manager' => [Role::Manager, 200],
            'coordinateur' => [Role::Coordinator, 200],
            'agent' => [Role::Agent, 403],
            'client' => [Role::Client, 403],
        ];
    }

    #[DataProvider('roles')]
    public function test_back_office_access_depends_on_role(Role $role, int $expectedStatus): void
    {
        $user = User::factory()->withAppAuthentication()->create();
        $user->assignRole($role->value);

        $this->actingAs($user)->get('/admin')->assertStatus($expectedStatus);
    }

    public function test_staff_without_two_factor_must_set_it_up_first(): void
    {
        $user = User::factory()->create();
        $user->assignRole(Role::Coordinator->value);

        $this->actingAs($user)->get('/admin')->assertRedirect('/admin/multi-factor-authentication/set-up');
    }

    public function test_two_factor_secret_is_encrypted_and_flagged(): void
    {
        $user = User::factory()->create();
        $user->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');

        $this->assertTrue($user->fresh()->two_factor_enabled);
        $this->assertNotSame('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', $user->getRawOriginal('app_authentication_secret'));
        $this->assertSame('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', $user->fresh()->getAppAuthenticationSecret());
    }

    public function test_suspended_staff_cannot_access_back_office(): void
    {
        $user = User::factory()->suspended()->withAppAuthentication()->create();
        $user->assignRole(Role::Admin->value);

        $this->actingAs($user)->get('/admin')->assertForbidden();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }
}

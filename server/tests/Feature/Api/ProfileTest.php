<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Profil client, proches sur place, devise (tâche 1.2) et suppression du compte (tâche 1.4).
 */
class ProfileTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function client(): User
    {
        $user = User::factory()->create(['first_name' => 'Aïcha', 'last_name' => 'Koné']);
        $user->assignRole(Role::Client->value);
        $user->clientProfile()->create(['country_of_residence' => 'France', 'city' => 'Paris', 'display_currency' => 'EUR', 'whatsapp' => '+33612345678']);

        return $user;
    }

    private function agent(): User
    {
        $user = User::factory()->create();
        $user->assignRole(Role::Agent->value);
        $user->employee()->create(['job_title' => 'Agent']);

        return $user;
    }

    public function test_client_updates_profile_and_currency(): void
    {
        $user = $this->client();

        $this->actingAs($user)->patchJson('/api/moi', [
            'prenom' => 'Aïcha Marie',
            'ville' => 'Lyon',
            'devise' => 'CAD',
            'langue' => 'en',
        ])
            ->assertOk()
            ->assertJsonPath('prenom', 'Aïcha Marie')
            ->assertJsonPath('nom', 'Koné')
            ->assertJsonPath('langue', 'en')
            ->assertJsonPath('profil.ville', 'Lyon')
            ->assertJsonPath('profil.devise', 'CAD')
            ->assertJsonPath('profil.pays_residence', 'France');
    }

    public function test_phone_and_email_cannot_be_changed_from_the_profile(): void
    {
        $user = $this->client();
        $phone = $user->phone;

        $this->actingAs($user)->patchJson('/api/moi', ['telephone' => '+2250700000000', 'email' => 'autre@exemple.com'])->assertOk();

        $this->assertSame($phone, $user->fresh()->phone);
    }

    public function test_invalid_currency_is_refused(): void
    {
        $this->actingAs($this->client())->patchJson('/api/moi', ['devise' => 'GBP'])->assertJsonValidationErrors('devise');
    }

    public function test_client_manages_relatives_on_site(): void
    {
        $user = $this->client();

        $id = $this->actingAs($user)->postJson('/api/moi/proches', [
            'nom_complet' => 'Fatou Koné', 'telephone' => '+2250700000020', 'relation' => 'Sœur', 'ville' => 'Abidjan',
        ])->assertCreated()->json('id');

        $this->getJson('/api/moi/proches')->assertOk()->assertJsonCount(1)->assertJsonPath('0.relation', 'Sœur');

        $this->patchJson("/api/moi/proches/{$id}", ['nom_complet' => 'Fatou K.', 'ville' => 'Bingerville'])
            ->assertOk()
            ->assertJsonPath('ville', 'Bingerville')
            ->assertJsonPath('telephone', null);

        $this->deleteJson("/api/moi/proches/{$id}")->assertNoContent();
        $this->assertDatabaseCount('beneficiaries', 0);
    }

    public function test_relative_requires_a_name(): void
    {
        $this->actingAs($this->client())->postJson('/api/moi/proches', ['ville' => 'Abidjan'])->assertJsonValidationErrors('nom_complet');
    }

    public function test_client_cannot_touch_another_clients_relatives(): void
    {
        $other = $this->client();
        $relative = $other->clientProfile->beneficiaries()->create(['full_name' => 'Fatou Koné']);

        $this->actingAs($this->client());
        $this->patchJson("/api/moi/proches/{$relative->id}", ['nom_complet' => 'Piraté'])->assertNotFound();
        $this->deleteJson("/api/moi/proches/{$relative->id}")->assertNotFound();
        $this->assertDatabaseHas('beneficiaries', ['id' => $relative->id, 'full_name' => 'Fatou Koné']);
    }

    public function test_relatives_are_for_clients_only(): void
    {
        $this->actingAs($this->agent())->getJson('/api/moi/proches')->assertForbidden();
    }

    public function test_client_deletes_account_and_personal_data_is_erased(): void
    {
        $user = $this->client();
        $user->clientProfile->beneficiaries()->create(['full_name' => 'Fatou Koné']);
        $user->devices()->create(['push_token' => 'ExponentPushToken[test]', 'platform' => 'ios']);
        $token = $user->createToken('app')->plainTextToken;

        $this->withToken($token)->deleteJson('/api/moi')->assertNoContent();

        $deleted = User::withTrashed()->find($user->id);
        $this->assertSoftDeleted($deleted);
        $this->assertSame(UserStatus::Deleted, $deleted->status);
        $this->assertSame('Compte', $deleted->first_name);
        $this->assertNull($deleted->phone);
        $this->assertNull($deleted->email);
        $this->assertNull($deleted->clientProfile->whatsapp);
        $this->assertDatabaseCount('beneficiaries', 0);
        $this->assertDatabaseCount('devices', 0);
        $this->assertDatabaseCount('personal_access_tokens', 0);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/moi')->assertUnauthorized();
    }

    public function test_deleted_phone_can_register_again(): void
    {
        $user = $this->client();
        $phone = $user->phone;
        $user->deleteAndAnonymize();

        $this->postJson('/api/inscription', [
            'prenom' => 'Aïcha', 'nom' => 'Koné', 'telephone' => $phone, 'pays_residence' => 'France', 'devise' => 'EUR', 'conditions_acceptees' => true,
        ])->assertOk();
    }

    public function test_staff_cannot_delete_their_account_from_the_app(): void
    {
        $agent = $this->agent();

        $this->actingAs($agent)->deleteJson('/api/moi')->assertForbidden();
        $this->assertNotSoftDeleted($agent);
    }
}

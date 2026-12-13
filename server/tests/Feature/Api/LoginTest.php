<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\LoginCode;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Connexion à l'app par code à 6 chiffres (lot 1, tâche 1.1).
 */
class LoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Notification::fake();
    }

    private function client(array $attributes = []): User
    {
        $user = User::factory()->create(['phone' => '+33612345678', 'email' => 'aicha@client.test', ...$attributes]);
        $user->assignRole(Role::Client->value);
        $user->clientProfile()->create(['country_of_residence' => 'France', 'city' => 'Paris']);

        return $user;
    }

    /**
     * Le code envoyé au dernier destinataire (lu dans la notification simulée).
     */
    private function sentCode(): string
    {
        $code = null;
        Notification::assertSentOnDemand(LoginCodeNotification::class, function (LoginCodeNotification $notification) use (&$code): bool {
            $code = $notification->code;

            return true;
        });

        return $code;
    }

    public function test_code_is_sent_by_sms_to_a_registered_phone_written_with_spaces(): void
    {
        $this->client();

        $this->postJson('/api/connexion/code', ['identifiant' => '+33 6 12 34 56 78'])
            ->assertOk()
            ->assertExactJson(['inscrit' => true, 'canal' => 'sms']);

        Notification::assertSentOnDemand(
            LoginCodeNotification::class,
            fn (LoginCodeNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['sms'] === '+33612345678',
        );
        $this->assertDatabaseCount('login_codes', 1);
        $this->assertNotSame($this->sentCode(), LoginCode::query()->value('code_hash'));
    }

    public function test_code_is_sent_by_email_whatever_the_case(): void
    {
        $this->client();

        $this->postJson('/api/connexion/code', ['identifiant' => ' Aicha@Client.TEST '])
            ->assertOk()
            ->assertJson(['inscrit' => true, 'canal' => 'email']);

        Notification::assertSentOnDemand(
            LoginCodeNotification::class,
            fn (LoginCodeNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'aicha@client.test',
        );
    }

    public function test_unknown_identifier_invites_to_register_without_sending_a_code(): void
    {
        $this->postJson('/api/connexion/code', ['identifiant' => '+2250700009999'])
            ->assertOk()
            ->assertExactJson(['inscrit' => false]);

        Notification::assertNothingSent();
    }

    public function test_invalid_identifiers_are_rejected(): void
    {
        $this->postJson('/api/connexion/code', ['identifiant' => '0612'])->assertJsonValidationErrors('identifiant');
        $this->postJson('/api/connexion/code', ['identifiant' => 'aicha@'])->assertJsonValidationErrors('identifiant');
        $this->postJson('/api/connexion/code', [])->assertJsonValidationErrors('identifiant');
    }

    public function test_suspended_account_cannot_request_a_code(): void
    {
        $this->client(['status' => 'suspended']);

        $this->postJson('/api/connexion/code', ['identifiant' => '+33612345678'])->assertForbidden();
        Notification::assertNothingSent();
    }

    public function test_managers_and_admins_use_the_back_office_not_the_app(): void
    {
        $admin = User::factory()->create(['email' => 'admin@gsf.test']);
        $admin->assignRole(Role::Admin->value);

        $this->postJson('/api/connexion/code', ['identifiant' => 'admin@gsf.test'])->assertForbidden();
    }

    public function test_valid_code_returns_a_token_and_the_user(): void
    {
        $user = $this->client();
        $this->postJson('/api/connexion/code', ['identifiant' => '+33612345678']);

        $response = $this->postJson('/api/connexion/verifier', [
            'identifiant' => '+33 6 12 34 56 78', 'code' => $this->sentCode(), 'appareil' => 'iPhone de test',
        ]);

        $response->assertOk()
            ->assertJsonPath('utilisateur.id', $user->id)
            ->assertJsonPath('utilisateur.role', 'client')
            ->assertJsonPath('utilisateur.profil.ville', 'Paris');
        $this->assertDatabaseHas('personal_access_tokens', ['tokenable_id' => $user->id, 'name' => 'iPhone de test']);

        $this->withToken($response->json('jeton'))->getJson('/api/moi')->assertOk()->assertJsonPath('prenom', $user->first_name);
    }

    public function test_agent_and_coordinator_get_their_app_role(): void
    {
        $agent = User::factory()->create(['email' => 'yao@gsf.test']);
        $agent->assignRole(Role::Agent->value);
        $coordinator = User::factory()->create(['email' => 'mariam@gsf.test']);
        $coordinator->assignRole(Role::Coordinator->value);

        foreach (['yao@gsf.test' => 'agent', 'mariam@gsf.test' => 'coordinateur'] as $email => $role) {
            Notification::fake();
            $this->postJson('/api/connexion/code', ['identifiant' => $email]);
            $this->postJson('/api/connexion/verifier', ['identifiant' => $email, 'code' => $this->sentCode()])
                ->assertOk()
                ->assertJsonPath('utilisateur.role', $role)
                ->assertJsonPath('utilisateur.profil', null);
        }
    }

    public function test_code_can_only_be_used_once(): void
    {
        $this->client();
        $this->postJson('/api/connexion/code', ['identifiant' => '+33612345678']);
        $code = $this->sentCode();

        $this->postJson('/api/connexion/verifier', ['identifiant' => '+33612345678', 'code' => $code])->assertOk();
        $this->postJson('/api/connexion/verifier', ['identifiant' => '+33612345678', 'code' => $code])->assertJsonValidationErrors('code');
    }

    public function test_wrong_code_is_rejected_and_blocks_after_five_attempts(): void
    {
        $this->client();
        $this->postJson('/api/connexion/code', ['identifiant' => '+33612345678']);
        $code = $this->sentCode();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($i = 0; $i < LoginCode::MAX_ATTEMPTS; $i++) {
            $this->postJson('/api/connexion/verifier', ['identifiant' => '+33612345678', 'code' => $wrong])->assertJsonValidationErrors('code');
        }

        $this->postJson('/api/connexion/verifier', ['identifiant' => '+33612345678', 'code' => $code])->assertJsonValidationErrors('code');
    }

    public function test_expired_code_is_rejected(): void
    {
        $this->client();
        $this->postJson('/api/connexion/code', ['identifiant' => '+33612345678']);
        $code = $this->sentCode();

        $this->travel(LoginCode::LIFETIME_MINUTES + 1)->minutes();

        $this->postJson('/api/connexion/verifier', ['identifiant' => '+33612345678', 'code' => $code])->assertJsonValidationErrors('code');
    }

    public function test_a_new_code_replaces_the_previous_one(): void
    {
        $this->client();
        $this->postJson('/api/connexion/code', ['identifiant' => '+33612345678']);
        $first = $this->sentCode();
        Notification::fake();
        $this->postJson('/api/connexion/code', ['identifiant' => '+33612345678']);
        $second = $this->sentCode();

        if ($first !== $second) {
            $this->postJson('/api/connexion/verifier', ['identifiant' => '+33612345678', 'code' => $first])->assertJsonValidationErrors('code');
        }
        $this->postJson('/api/connexion/verifier', ['identifiant' => '+33612345678', 'code' => $second])->assertOk();
    }

    public function test_sending_codes_is_rate_limited(): void
    {
        $this->client();

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/connexion/code', ['identifiant' => '+33612345678'])->assertOk();
        }

        $this->postJson('/api/connexion/code', ['identifiant' => '+33 6 12 34 56 78'])->assertTooManyRequests();
    }

    public function test_logout_revokes_the_token(): void
    {
        $user = $this->client();
        $token = $user->createToken('app')->plainTextToken;

        $this->withToken($token)->postJson('/api/deconnexion')->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_suspended_account_loses_access_with_an_existing_token(): void
    {
        $user = $this->client();
        $token = $user->createToken('app')->plainTextToken;
        $user->update(['status' => 'suspended']);

        $this->withToken($token)->getJson('/api/moi')->assertUnauthorized();
        $this->assertDatabaseCount('personal_access_tokens', 0);
    }

    public function test_api_requires_a_token(): void
    {
        $this->getJson('/api/moi')->assertUnauthorized();
    }
}

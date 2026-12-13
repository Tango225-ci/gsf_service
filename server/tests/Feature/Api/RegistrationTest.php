<?php

namespace Tests\Feature\Api;

use App\Enums\Role;
use App\Models\User;
use App\Notifications\LoginCodeNotification;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Création d'un compte client, confirmée par un code SMS (lot 1, tâche 1.1).
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        Notification::fake();
    }

    /**
     * @return array<string, mixed>
     */
    private function form(array $overrides = []): array
    {
        return [
            'prenom' => 'Aïcha',
            'nom' => 'Koné',
            'telephone' => '+33 6 12 34 56 78',
            'email' => 'Aicha@Exemple.com',
            'pays_residence' => 'France',
            'devise' => 'EUR',
            'conditions_acceptees' => true,
            ...$overrides,
        ];
    }

    private function sentCode(): string
    {
        $code = null;
        Notification::assertSentOnDemand(LoginCodeNotification::class, function (LoginCodeNotification $notification) use (&$code): bool {
            $code = $notification->code;

            return true;
        });

        return $code;
    }

    public function test_registration_sends_a_code_but_creates_no_account_yet(): void
    {
        $this->postJson('/api/inscription', $this->form())
            ->assertOk()
            ->assertExactJson(['canal' => 'sms', 'telephone' => '+33612345678']);

        Notification::assertSentOnDemand(
            LoginCodeNotification::class,
            fn (LoginCodeNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['sms'] === '+33612345678' && $notification->isRegistration,
        );
        $this->assertDatabaseCount('users', 0);
    }

    public function test_confirming_the_code_creates_the_client_account(): void
    {
        $this->postJson('/api/inscription', $this->form());

        $response = $this->postJson('/api/inscription/confirmer', ['identifiant' => '+33612345678', 'code' => $this->sentCode()]);

        $response->assertCreated()
            ->assertJsonPath('utilisateur.prenom', 'Aïcha')
            ->assertJsonPath('utilisateur.telephone', '+33612345678')
            ->assertJsonPath('utilisateur.email', 'aicha@exemple.com')
            ->assertJsonPath('utilisateur.role', 'client')
            ->assertJsonPath('utilisateur.profil.pays_residence', 'France')
            ->assertJsonPath('utilisateur.profil.devise', 'EUR');

        $user = User::query()->sole();
        $this->assertTrue($user->hasRole(Role::Client->value));
        $this->assertNotNull($user->clientProfile);
        $this->withToken($response->json('jeton'))->getJson('/api/moi')->assertOk();
    }

    public function test_registration_code_cannot_be_used_to_log_in(): void
    {
        $this->postJson('/api/inscription', $this->form());

        $this->postJson('/api/connexion/verifier', ['identifiant' => '+33612345678', 'code' => $this->sentCode()])
            ->assertJsonValidationErrors('code');
    }

    public function test_wrong_code_creates_no_account(): void
    {
        $this->postJson('/api/inscription', $this->form());
        $wrong = $this->sentCode() === '000000' ? '111111' : '000000';

        $this->postJson('/api/inscription/confirmer', ['identifiant' => '+33612345678', 'code' => $wrong])
            ->assertJsonValidationErrors('code');
        $this->assertDatabaseCount('users', 0);
    }

    public function test_phone_or_email_already_used_is_refused(): void
    {
        User::factory()->create(['phone' => '+33612345678', 'email' => 'aicha@exemple.com']);

        $this->postJson('/api/inscription', $this->form())
            ->assertJsonValidationErrors(['telephone', 'email']);
        Notification::assertNothingSent();
    }

    public function test_required_fields_and_terms(): void
    {
        $this->postJson('/api/inscription', $this->form(['prenom' => '', 'telephone' => '612', 'devise' => 'GBP', 'conditions_acceptees' => false]))
            ->assertJsonValidationErrors(['prenom', 'telephone', 'devise', 'conditions_acceptees']);
    }

    public function test_email_is_optional(): void
    {
        $this->postJson('/api/inscription', $this->form(['email' => null]))->assertOk();

        $this->postJson('/api/inscription/confirmer', ['identifiant' => '+33612345678', 'code' => $this->sentCode()])
            ->assertCreated()
            ->assertJsonPath('utilisateur.email', null);
    }

    public function test_account_taken_meanwhile_is_not_created_twice(): void
    {
        $this->postJson('/api/inscription', $this->form());
        $code = $this->sentCode();
        User::factory()->create(['phone' => '+33612345678']);

        $this->postJson('/api/inscription/confirmer', ['identifiant' => '+33612345678', 'code' => $code])
            ->assertJsonValidationErrors('identifiant');
        $this->assertDatabaseCount('users', 1);
    }
}

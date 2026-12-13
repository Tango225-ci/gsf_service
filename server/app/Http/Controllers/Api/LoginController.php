<?php

namespace App\Http\Controllers\Api;

use App\Enums\LoginChannel;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RequestLoginCodeRequest;
use App\Http\Requests\Api\VerifyLoginCodeRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\LoginCodes;
use App\Support\LoginIdentifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Connexion à l'app par code à 6 chiffres, envoyé par SMS ou par email.
 */
class LoginController extends Controller
{
    public function __construct(private LoginCodes $loginCodes) {}

    /**
     * Envoie un code si un compte existe pour ce numéro ou cet email.
     * Sinon, l'app propose de créer un compte (décision du 27/11/2026).
     */
    public function requestCode(RequestLoginCodeRequest $request): JsonResponse
    {
        $identifier = $request->identifier();
        $user = $this->findUser($identifier);

        if ($user === null) {
            return response()->json(['inscrit' => false]);
        }

        $this->ensureCanLogIn($user);

        $code = $this->loginCodes->send($identifier);

        return response()->json([
            'inscrit' => true,
            'canal' => $identifier->channel->value,
            ...self::developmentCode($code),
        ]);
    }

    /**
     * Vérifie le code et renvoie un jeton Sanctum.
     */
    public function verify(VerifyLoginCodeRequest $request): JsonResponse
    {
        $identifier = $request->identifier();

        if ($this->loginCodes->verify($identifier, $request->string('code')->toString()) === null) {
            throw ValidationException::withMessages(['code' => 'Code incorrect ou expiré. Demandez un nouveau code.']);
        }

        $user = $this->findUser($identifier);

        if ($user === null) {
            throw ValidationException::withMessages(['code' => 'Code incorrect ou expiré. Demandez un nouveau code.']);
        }

        $this->ensureCanLogIn($user);

        if ($identifier->channel === LoginChannel::Email && $user->email_verified_at === null) {
            $user->forceFill(['email_verified_at' => now()])->save();
        }

        return response()->json([
            'jeton' => $user->createToken($request->deviceName())->plainTextToken,
            'utilisateur' => new UserResource($user),
        ]);
    }

    /**
     * Déconnexion : le jeton de cet appareil n'est plus valable.
     */
    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()->delete();

        return response()->noContent();
    }

    /**
     * En développement seulement, le code est renvoyé à l'app pour être affiché
     * (pas encore de fournisseur de SMS).
     *
     * @return array{code_developpement?: string}
     */
    public static function developmentCode(string $code): array
    {
        return app()->isLocal() ? ['code_developpement' => $code] : [];
    }

    private function findUser(LoginIdentifier $identifier): ?User
    {
        return User::query()
            ->where($identifier->channel === LoginChannel::Email ? 'email' : 'phone', $identifier->destination)
            ->where('status', '!=', UserStatus::Deleted)
            ->first();
    }

    private function ensureCanLogIn(User $user): void
    {
        abort_unless($user->isActive(), 403, 'Ce compte est suspendu. Contactez GSF Service.');
        abort_unless($user->canUseMobileApp(), 403, "Ce compte s'utilise sur le back-office web, pas dans l'app.");
    }
}

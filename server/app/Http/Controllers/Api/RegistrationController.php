<?php

namespace App\Http\Controllers\Api;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RegisterRequest;
use App\Http\Requests\Api\VerifyLoginCodeRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Support\LoginCodes;
use App\Support\LoginIdentifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Création d'un compte client, confirmée par un code envoyé par SMS au numéro saisi.
 * Le compte n'existe qu'une fois le code confirmé.
 */
class RegistrationController extends Controller
{
    public function __construct(private LoginCodes $loginCodes) {}

    public function store(RegisterRequest $request): JsonResponse
    {
        $registration = $request->registration();
        $code = $this->loginCodes->send(LoginIdentifier::parse($registration['phone']), $registration);

        return response()->json([
            'canal' => 'sms',
            'telephone' => $registration['phone'],
            ...LoginController::developmentCode($code),
        ]);
    }

    /**
     * Confirme le code et crée le compte : utilisateur, rôle client et profil client.
     */
    public function confirm(VerifyLoginCodeRequest $request): JsonResponse
    {
        $loginCode = $this->loginCodes->verify($request->identifier(), $request->string('code')->toString(), forRegistration: true);

        if ($loginCode === null) {
            throw ValidationException::withMessages(['code' => 'Code incorrect ou expiré. Demandez un nouveau code.']);
        }

        /** @var array{first_name: string, last_name: string, phone: string, email: ?string, locale: string, country_of_residence: string, city: ?string, display_currency: string} $data */
        $data = $loginCode->registration;

        $alreadyTaken = User::query()
            ->where('phone', $data['phone'])
            ->when($data['email'], fn ($query, string $email) => $query->orWhere('email', $email))
            ->exists();

        if ($alreadyTaken) {
            throw ValidationException::withMessages(['identifiant' => 'Ce numéro ou cet email a déjà un compte. Connectez-vous.']);
        }

        $user = DB::transaction(function () use ($data): User {
            $user = User::query()->create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'phone' => $data['phone'],
                'email' => $data['email'],
                'locale' => $data['locale'],
                'status' => UserStatus::Active,
            ]);
            $user->assignRole(Role::Client->value);
            $user->clientProfile()->create([
                'country_of_residence' => $data['country_of_residence'],
                'city' => $data['city'],
                'display_currency' => $data['display_currency'],
            ]);

            return $user;
        });

        return response()->json([
            'jeton' => $user->createToken($request->deviceName())->plainTextToken,
            'utilisateur' => new UserResource($user),
        ], 201);
    }
}

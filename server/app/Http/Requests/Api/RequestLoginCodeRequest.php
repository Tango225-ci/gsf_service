<?php

namespace App\Http\Requests\Api;

use App\Support\LoginIdentifier;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Demande d'un code de connexion : un numéro de téléphone (avec indicatif) ou une adresse email.
 */
class RequestLoginCodeRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'identifiant' => ['required', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                $value = trim((string) $value);
                if (str_contains($value, '@')) {
                    if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                        $fail("Cette adresse email n'est pas valide.");
                    }

                    return;
                }
                if (! LoginIdentifier::isValidPhone($value)) {
                    $fail("Ce numéro n'est pas valide. Indiquez-le avec l'indicatif du pays.");
                }
            }],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'identifiant.required' => 'Indiquez votre numéro de téléphone ou votre adresse email.',
        ];
    }

    public function identifier(): LoginIdentifier
    {
        return LoginIdentifier::parse($this->string('identifiant')->toString());
    }
}

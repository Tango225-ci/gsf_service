<?php

namespace App\Http\Requests\Api;

use App\Support\LoginIdentifier;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Création d'un compte client. Le numéro de téléphone est obligatoire : il reçoit le code
 * de confirmation et sert à joindre le client.
 */
class RegisterRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge([
            'telephone' => $this->filled('telephone') ? LoginIdentifier::normalizePhone($this->string('telephone')->toString()) : null,
            'email' => $this->filled('email') ? mb_strtolower(trim($this->string('email')->toString())) : null,
        ]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'prenom' => ['required', 'string', 'max:100'],
            'nom' => ['required', 'string', 'max:100'],
            'telephone' => ['required', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (! LoginIdentifier::isValidPhone((string) $value)) {
                    $fail("Ce numéro n'est pas valide. Indiquez-le avec l'indicatif du pays.");
                }
            }, Rule::unique('users', 'phone')],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')],
            'pays_residence' => ['required', 'string', 'max:100'],
            'ville' => ['nullable', 'string', 'max:100'],
            'devise' => ['required', Rule::in(['XOF', 'EUR', 'USD', 'CAD'])],
            'langue' => ['nullable', Rule::in(['fr', 'en'])],
            'conditions_acceptees' => ['accepted'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'prenom.required' => 'Indiquez votre prénom.',
            'nom.required' => 'Indiquez votre nom.',
            'telephone.required' => 'Indiquez votre numéro de téléphone.',
            'telephone.unique' => 'Ce numéro a déjà un compte. Connectez-vous avec lui.',
            'email.email' => "Cette adresse email n'est pas valide.",
            'email.unique' => 'Cette adresse email a déjà un compte. Connectez-vous avec elle.',
            'pays_residence.required' => 'Indiquez votre pays de résidence.',
            'devise.required' => "Choisissez la devise d'affichage.",
            'devise.in' => "Choisissez la devise d'affichage.",
            'conditions_acceptees.accepted' => "Acceptez les conditions d'utilisation pour créer votre compte.",
        ];
    }

    /**
     * Informations gardées avec le code jusqu'à la confirmation.
     *
     * @return array{first_name: string, last_name: string, phone: string, email: ?string, locale: string, country_of_residence: string, city: ?string, display_currency: string}
     */
    public function registration(): array
    {
        return [
            'first_name' => trim($this->string('prenom')->toString()),
            'last_name' => trim($this->string('nom')->toString()),
            'phone' => $this->string('telephone')->toString(),
            'email' => $this->input('email'),
            'locale' => $this->input('langue') ?? 'fr',
            'country_of_residence' => $this->string('pays_residence')->toString(),
            'city' => $this->input('ville'),
            'display_currency' => $this->string('devise')->toString(),
        ];
    }
}

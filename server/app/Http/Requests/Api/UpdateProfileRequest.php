<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Modification du profil. Le téléphone et l'email servent à se connecter :
 * ils ne se modifient pas ici (il faudrait d'abord vérifier le nouveau par un code).
 */
class UpdateProfileRequest extends FormRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'prenom' => ['sometimes', 'required', 'string', 'max:100'],
            'nom' => ['sometimes', 'required', 'string', 'max:100'],
            'langue' => ['sometimes', Rule::in(['fr', 'en'])],
            'pays_residence' => ['sometimes', 'required', 'string', 'max:100'],
            'ville' => ['sometimes', 'nullable', 'string', 'max:100'],
            'devise' => ['sometimes', Rule::in(['XOF', 'EUR', 'USD', 'CAD'])],
            'whatsapp' => ['sometimes', 'nullable', 'string', 'max:30'],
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
            'pays_residence.required' => 'Indiquez votre pays de résidence.',
            'devise.in' => "Choisissez la devise d'affichage.",
        ];
    }
}

<?php

namespace App\Http\Requests\Api;

/**
 * Saisie du code reçu, pour se connecter ou pour confirmer une inscription.
 * Pour une inscription, l'identifiant est le numéro de téléphone saisi.
 */
class VerifyLoginCodeRequest extends RequestLoginCodeRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'code' => ['required', 'digits:6'],
            'appareil' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            ...parent::messages(),
            'code.required' => 'Saisissez le code reçu.',
            'code.digits' => 'Le code contient 6 chiffres.',
        ];
    }

    /**
     * Nom du jeton Sanctum : l'appareil qui se connecte (« iPhone d'Aïcha »).
     */
    public function deviceName(): string
    {
        return $this->filled('appareil') ? $this->string('appareil')->toString() : 'app';
    }
}

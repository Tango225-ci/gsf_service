<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Un proche du client sur place (reçoit un document, accueille un agent…).
 */
class BeneficiaryRequest extends FormRequest
{
    /**
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return [
            'nom_complet' => ['required', 'string', 'max:150'],
            'telephone' => ['nullable', 'string', 'max:30'],
            'relation' => ['nullable', 'string', 'max:100'],
            'ville' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'nom_complet.required' => 'Indiquez le nom de votre proche.',
        ];
    }

    /**
     * @return array{full_name: string, phone: mixed, relation: mixed, city: mixed}
     */
    public function attributesForModel(): array
    {
        return [
            'full_name' => trim($this->string('nom_complet')->toString()),
            'phone' => $this->input('telephone'),
            'relation' => $this->input('relation'),
            'city' => $this->input('ville'),
        ];
    }
}

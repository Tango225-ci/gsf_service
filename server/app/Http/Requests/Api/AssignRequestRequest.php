<?php

namespace App\Http\Requests\Api;

use App\Enums\Role;
use App\Enums\UserStatus;
use App\Models\Employee;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Affectation d'une demande à un agent, par le coordinateur.
 */
class AssignRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->hasRole(Role::Coordinator->value);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'agent' => ['bail', 'required', 'uuid', function (string $attribute, mixed $value, Closure $fail): void {
                $isActiveAgent = Employee::query()
                    ->whereKey($value)
                    ->where('active', true)
                    ->whereHas('user', fn ($user) => $user->role(Role::Agent->value)->where('status', UserStatus::Active))
                    ->exists();

                if (! $isActiveAgent) {
                    $fail('Choisissez un agent actif de l\'équipe.');
                }
            }],
            'note' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'agent.required' => 'Choisissez un agent.',
            'agent.uuid' => 'Choisissez un agent actif de l\'équipe.',
            'note.max' => 'La note ne doit pas dépasser 1 000 caractères.',
        ];
    }
}

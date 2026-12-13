<?php

namespace App\Filament\Resources\Employees\Pages;

use App\Enums\UserStatus;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Models\Employee;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Création d'un compte du personnel : le compte de connexion (User), son rôle et sa fiche Employee.
 */
class CreateEmployee extends CreateRecord
{
    protected static string $resource = EmployeeResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Employee {
            $user = User::query()->create([
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'email' => mb_strtolower($data['email']),
                'phone' => $data['phone'] ?? null,
                'password' => filled($data['password'] ?? null) ? $data['password'] : null,
                'status' => UserStatus::Active,
            ]);
            $user->assignRole($data['role']);

            return $user->employee()->create([
                'job_title' => $data['job_title'] ?? null,
                'active' => $data['active'] ?? true,
            ]);
        });
    }
}

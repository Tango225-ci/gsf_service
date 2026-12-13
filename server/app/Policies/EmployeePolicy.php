<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Employee;
use App\Models\User;

/**
 * Les comptes du personnel sont créés et gérés par l'admin uniquement (docs/CADRAGE.md § 3).
 * Pas de suppression : un compte se suspend, pour garder l'historique.
 */
class EmployeePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Admin->value);
    }

    public function view(User $user, Employee $employee): bool
    {
        return $user->hasRole(Role::Admin->value);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Admin->value);
    }

    public function update(User $user, Employee $employee): bool
    {
        return $user->hasRole(Role::Admin->value);
    }

    public function delete(User $user, Employee $employee): bool
    {
        return false;
    }

    public function restore(User $user, Employee $employee): bool
    {
        return false;
    }

    public function forceDelete(User $user, Employee $employee): bool
    {
        return false;
    }
}

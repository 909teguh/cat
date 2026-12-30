<?php

namespace App\Policies;

use App\Models\Enrollment;
use App\Models\User;

class EnrollmentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isSupervisor();
    }

    public function view(User $user, Enrollment $model): bool
    {
        return $user->isAdmin() || $user->isSupervisor();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Enrollment $model): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Enrollment $model): bool
    {
        return $user->isAdmin() && $model->started_at === null;
    }
}

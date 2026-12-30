<?php

namespace App\Policies;

use App\Models\ExamSession;
use App\Models\User;

class ExamSessionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin() || $user->isSupervisor();
    }

    public function view(User $user, ExamSession $model): bool
    {
        return $user->isAdmin() || $user->isSupervisor();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, ExamSession $model): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, ExamSession $model): bool
    {
        return $user->isAdmin() && $model->canBeDeleted();
    }
}

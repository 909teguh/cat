<?php

namespace App\Policies;

use App\Models\ExamType;
use App\Models\User;

class ExamTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, ExamType $model): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, ExamType $model): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, ExamType $model): bool
    {
        return $user->isAdmin() && ! $model->exams()->exists();
    }
}

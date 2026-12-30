<?php

namespace App\Policies;

use App\Models\Exam;
use App\Models\User;

class ExamPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Exam $model): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Exam $model): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Exam $model): bool
    {
        return $user->isAdmin() && ! $model->sessions()->exists();
    }
}

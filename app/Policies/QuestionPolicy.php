<?php

namespace App\Policies;

use App\Models\Question;
use App\Models\User;

class QuestionPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Question $model): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Question $model): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Question $model): bool
    {
        return $user->isAdmin() && ! $model->isUsedInAnyPackage();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}

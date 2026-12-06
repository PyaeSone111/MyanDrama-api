<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    public function viewAny(User $actor): bool
    {
        return $actor->can('users.view');
    }

    public function view(User $actor, User $user): bool
    {
        return $actor->can('users.view');
    }

    public function create(User $actor): bool
    {
        return $actor->can('users.create');
    }

    public function update(User $actor, User $user): bool
    {
        if ($user->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            return false;
        }

        return $actor->can('users.update');
    }

    public function delete(User $actor, User $user): bool
    {
        if ($user->id === $actor->id) {
            return false;
        }

        if ($user->isSuperAdmin() && ! $actor->isSuperAdmin()) {
            return false;
        }

        return $actor->can('users.delete');
    }

    public function restore(User $actor, User $user): bool
    {
        return $actor->can('users.restore');
    }

    public function suspend(User $actor, User $user): bool
    {
        if ($user->id === $actor->id) {
            return false;
        }

        return $actor->can('users.suspend');
    }
}

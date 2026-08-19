<?php

namespace App\Policies;

use App\Models\User;

/**
 * Staff accounts belong to the administrators.
 *
 * An inventory manager runs the warehouse, not the company: they cannot create accounts,
 * change anybody's role, or promote themselves. Nobody, including an administrator, may
 * delete their own account, because an application with no administrator left in it is an
 * application nobody can get back into.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->role->managesUsers();
    }

    public function view(User $user, User $model): bool
    {
        return $user->role->managesUsers();
    }

    public function create(User $user): bool
    {
        return $user->role->managesUsers();
    }

    public function update(User $user, User $model): bool
    {
        return $user->role->managesUsers();
    }

    public function delete(User $user, User $model): bool
    {
        return $user->role->managesUsers()
            && ! $user->is($model);
    }
}

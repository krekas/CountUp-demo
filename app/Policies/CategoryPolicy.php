<?php

namespace App\Policies;

use App\Models\Category;
use App\Models\User;

/**
 * Every member of staff may browse the catalogue. Only administrators and
 * inventory managers may change it, and a category that still has products
 * cannot be deleted at all: it must be emptied first.
 */
class CategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Category $category): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role->managesCatalogue();
    }

    public function update(User $user, Category $category): bool
    {
        return $user->role->managesCatalogue();
    }

    public function delete(User $user, Category $category): bool
    {
        return $user->role->managesCatalogue()
            && $category->products()->doesntExist();
    }
}

<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

/**
 * A product that has ever moved stock or appeared on a purchase order is part of
 * the audit trail, so it can only be discontinued, never deleted.
 */
class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Product $product): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role->managesCatalogue();
    }

    public function update(User $user, Product $product): bool
    {
        return $user->role->managesCatalogue();
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->role->managesCatalogue()
            && $product->stockMovements()->doesntExist()
            && $product->purchaseOrderItems()->doesntExist();
    }

    /**
     * A bulk import writes the catalogue and can put stock on the shelf, so it needs the
     * same trust as doing both by hand.
     */
    public function import(User $user): bool
    {
        return $user->role->managesCatalogue() && $user->role->exchangesData();
    }

    public function export(User $user): bool
    {
        return $user->role->exchangesData();
    }
}

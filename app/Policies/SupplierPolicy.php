<?php

namespace App\Policies;

use App\Models\Supplier;
use App\Models\User;

/**
 * Suppliers with trading history are never deleted, only deactivated, so that
 * purchase orders keep pointing at a real company.
 */
class SupplierPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Supplier $supplier): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role->managesCatalogue();
    }

    public function update(User $user, Supplier $supplier): bool
    {
        return $user->role->managesCatalogue();
    }

    public function delete(User $user, Supplier $supplier): bool
    {
        return $user->role->managesCatalogue()
            && $supplier->purchaseOrders()->doesntExist()
            && $supplier->products()->doesntExist();
    }
}

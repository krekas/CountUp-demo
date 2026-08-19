<?php

namespace App\Policies;

use App\Models\StockMovement;
use App\Models\User;

/**
 * Stock movements are an audit trail, so they are immutable for everybody, including
 * administrators. A mistake is fixed by recording a new `Correction` movement that
 * explains itself, never by rewriting or deleting history.
 */
class StockMovementPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, StockMovement $stockMovement): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role->managesInventory();
    }

    public function update(User $user, StockMovement $stockMovement): bool
    {
        return false;
    }

    public function delete(User $user, StockMovement $stockMovement): bool
    {
        return false;
    }

    public function export(User $user): bool
    {
        return $user->role->exchangesData();
    }
}

<?php

namespace App\Policies;

use App\Enums\PurchaseOrderStatus;
use App\Models\PurchaseOrder;
use App\Models\User;

/**
 * Everybody in the office may look at what has been ordered, because that is how you
 * answer "when is it arriving?". Only the roles that manage inventory may commit the
 * company to a purchase, or say that a delivery has landed.
 *
 * A purchase order stops being editable once it leaves the building: an order that has
 * been received or cancelled is history, and history is not rewritten. Deleting one is
 * only ever allowed while it is still a draft that nobody has acted on.
 */
class PurchaseOrderPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return true;
    }

    public function create(User $user): bool
    {
        return $user->role->managesInventory();
    }

    public function update(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->role->managesInventory()
            && $purchaseOrder->status->isEditable();
    }

    public function delete(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->role->managesInventory()
            && $purchaseOrder->status === PurchaseOrderStatus::Draft;
    }

    /**
     * Booking in a delivery moves stock, so it needs the same trust as any other movement.
     */
    public function receive(User $user, PurchaseOrder $purchaseOrder): bool
    {
        return $user->role->managesInventory()
            && $purchaseOrder->status->isReceivable();
    }

    public function export(User $user): bool
    {
        return $user->role->exchangesData();
    }
}

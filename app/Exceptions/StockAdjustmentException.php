<?php

namespace App\Exceptions;

use App\Enums\StockMovementType;
use App\Models\Product;
use RuntimeException;

class StockAdjustmentException extends RuntimeException
{
    public static function zeroQuantity(): self
    {
        return new self('A stock movement must change the balance by at least one unit.');
    }

    public static function notesRequired(StockMovementType $type): self
    {
        return new self("A {$type->getLabel()} movement must be explained in the notes.");
    }

    public static function insufficientStock(Product $product, int $quantity): self
    {
        return new self(sprintf(
            'Cannot remove %d from %s: only %d in stock. Stock is never allowed to go negative.',
            abs($quantity),
            $product->name,
            $product->quantity_on_hand,
        ));
    }
}

<?php

namespace Database\Seeders;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Enums\UserRole;
use App\Models\Product;
use App\Models\PurchaseOrderItem;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Builds an audit trail that ends exactly where the seeded product balance sits.
 *
 * Seeding strategy: every product starts with an `Initial` movement, then replays
 * the receipts recorded against its purchase orders, plus invented trading activity
 * (sales, returns, damages, corrections). The history is simulated chronologically,
 * outgoing movements are never allowed to push the balance below zero, and a final
 * reconciling movement lands the product on the balance the ProductSeeder set. So
 * `balance_after` on the newest movement always equals `products.quantity_on_hand`.
 */
class StockMovementSeeder extends Seeder
{
    /** @var Collection<int, User> */
    private Collection $operators;

    public function run(): void
    {
        $this->operators = User::query()
            ->whereIn('role', [UserRole::Administrator, UserRole::InventoryManager])
            ->get();

        $receiptsByProduct = PurchaseOrderItem::query()
            ->with('purchaseOrder')
            ->where('quantity_received', '>', 0)
            ->get()
            ->groupBy('product_id');

        Product::query()->with([])->chunk(50, function (Collection $products) use ($receiptsByProduct): void {
            foreach ($products as $product) {
                $this->seedHistoryFor($product, $receiptsByProduct->get($product->id, collect()));
            }
        });
    }

    /**
     * @param  Collection<int, PurchaseOrderItem>  $receipts
     */
    private function seedHistoryFor(Product $product, Collection $receipts): void
    {
        $events = $this->receiptEvents($receipts)
            ->merge($this->tradingEvents($product))
            ->sortBy('occurred_at')
            ->values();

        $incoming = $events->where('quantity', '>', 0)->sum('quantity');
        $outgoing = abs((int) $events->where('quantity', '<', 0)->sum('quantity'));

        $balance = max(0, $product->quantity_on_hand - $incoming + $outgoing);

        $movements = [];
        $openedAt = $events->first()['occurred_at'] ?? Carbon::now()->subMonths(6);

        $movements[] = $this->movement($product, [
            'type' => StockMovementType::Initial,
            'quantity' => $balance,
            'balance_after' => $balance,
            'notes' => 'Opening balance recorded at system go-live.',
            'occurred_at' => $openedAt->copy()->subDay(),
        ]);

        foreach ($events as $event) {
            $quantity = $event['quantity'];

            if ($quantity < 0) {
                // Never let invented history drive the balance below zero.
                $quantity = -min(abs($quantity), $balance);

                if ($quantity === 0) {
                    continue;
                }
            }

            $balance += $quantity;

            $movements[] = $this->movement($product, [...$event, 'quantity' => $quantity, 'balance_after' => $balance]);
        }

        if ($balance !== $product->quantity_on_hand) {
            $difference = $product->quantity_on_hand - $balance;

            $movements[] = $this->movement($product, [
                'type' => $difference > 0 ? StockMovementType::CustomerReturn : StockMovementType::Sale,
                'quantity' => $difference,
                'balance_after' => $product->quantity_on_hand,
                'occurred_at' => $this->reconciledAfter($events),
            ]);
        }

        StockMovement::query()->insert($movements);
    }

    /**
     * When the movement that lands the product on its final balance happened.
     *
     * It has to be the newest movement in the history, otherwise the audit trail would
     * end on a balance the product does not actually hold.
     *
     * @param  Collection<int, array<string, mixed>>  $events
     */
    private function reconciledAfter(Collection $events): Carbon
    {
        $reconciledAt = Carbon::now()->subHours(fake()->numberBetween(1, 12));
        $latestEvent = $events->max('occurred_at');

        if ($latestEvent !== null && Carbon::parse($latestEvent)->greaterThanOrEqualTo($reconciledAt)) {
            return Carbon::parse($latestEvent)->addHour();
        }

        return $reconciledAt;
    }

    /**
     * Receipts already recorded against purchase orders become linked movements.
     *
     * @param  Collection<int, PurchaseOrderItem>  $receipts
     * @return Collection<int, array<string, mixed>>
     */
    private function receiptEvents(Collection $receipts): Collection
    {
        return $receipts
            ->filter(fn (PurchaseOrderItem $item): bool => $item->purchaseOrder->status !== PurchaseOrderStatus::Cancelled)
            ->map(fn (PurchaseOrderItem $item): array => [
                'type' => StockMovementType::PurchaseReceived,
                'quantity' => $item->quantity_received,
                'purchase_order_item_id' => $item->id,
                'reference' => $item->purchaseOrder->po_number,
                'notes' => null,
                'occurred_at' => $item->purchaseOrder->received_at
                    ?? $item->purchaseOrder->sent_at?->copy()->addDays(4)
                    ?? Carbon::parse($item->purchaseOrder->order_date)->addDays(4),
            ])
            ->values();
    }

    /**
     * Invented trading activity: sales, returns and the occasional problem.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function tradingEvents(Product $product): Collection
    {
        $events = collect();
        $salesCount = fake()->numberBetween(2, 7);

        for ($i = 0; $i < $salesCount; $i++) {
            $events->push([
                'type' => StockMovementType::Sale,
                'quantity' => -fake()->numberBetween(1, max(1, (int) ceil($product->default_reorder_quantity / 3))),
                'reference' => 'INV-'.fake()->numerify('#####'),
                'notes' => null,
                'occurred_at' => Carbon::now()->subDays(fake()->numberBetween(6, 170)),
            ]);
        }

        if (fake()->boolean(20)) {
            $events->push([
                'type' => StockMovementType::Damaged,
                'quantity' => -fake()->numberBetween(1, 3),
                'reference' => null,
                'notes' => fake()->randomElement([
                    'Carton crushed in transit, unit unusable.',
                    'Dropped during put-away, housing cracked.',
                    'Water damage found during aisle inspection.',
                ]),
                'occurred_at' => Carbon::now()->subDays(fake()->numberBetween(1, 21)),
            ]);
        }

        if (fake()->boolean(15)) {
            $events->push([
                'type' => StockMovementType::Correction,
                'quantity' => fake()->randomElement([-2, -1, 1, 2]),
                'reference' => 'STOCKTAKE',
                'notes' => 'Stocktake variance corrected after shelf count.',
                'occurred_at' => Carbon::now()->subDays(fake()->numberBetween(1, 14)),
            ]);
        }

        if (fake()->boolean(12)) {
            $events->push([
                'type' => StockMovementType::CustomerReturn,
                'quantity' => fake()->numberBetween(1, 2),
                'reference' => 'CR-'.fake()->numerify('####'),
                'notes' => 'Returned unused, resaleable condition.',
                'occurred_at' => Carbon::now()->subDays(fake()->numberBetween(2, 60)),
            ]);
        }

        return $events;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private function movement(Product $product, array $attributes): array
    {
        $occurredAt = $attributes['occurred_at'];

        return [
            'product_id' => $product->id,
            'user_id' => $this->operators->random()->id,
            'purchase_order_item_id' => $attributes['purchase_order_item_id'] ?? null,
            'type' => $attributes['type']->value,
            'quantity' => $attributes['quantity'],
            'balance_after' => $attributes['balance_after'],
            'reference' => $attributes['reference'] ?? null,
            'notes' => $attributes['notes'] ?? null,
            'occurred_at' => $occurredAt,
            'created_at' => $occurredAt,
            'updated_at' => $occurredAt,
        ];
    }
}

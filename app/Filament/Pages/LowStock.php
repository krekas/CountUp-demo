<?php

namespace App\Filament\Pages;

use App\Filament\Pages\Tables\LowStockTable;
use App\Models\Product;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * The purchasing to-do list: everything that has run low or run out, what is already on
 * its way, and how much to order to fix it.
 *
 * It is a page rather than another view of the product resource because it answers a
 * different question. The product list asks "what do we sell?"; this asks "what do we
 * need to buy today?", and it exists to be acted on, not browsed: pick the rows, raise
 * the orders, done.
 */
class LowStock extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|UnitEnum|null $navigationGroup = 'Inventory';

    protected static ?int $navigationSort = 2;

    protected static ?string $title = 'Low stock';

    protected string $view = 'filament.pages.low-stock';

    public static function canAccess(): bool
    {
        return auth()->user()?->can('viewAny', Product::class) ?? false;
    }

    /**
     * Nudge the office towards the page when there is something to do, and stay quiet
     * when there is not.
     *
     * The count is cached briefly: it appears in the sidebar of every page, and a
     * replenishment picture that is a minute out of date costs nobody anything.
     */
    public static function getNavigationBadge(): ?string
    {
        $count = cache()->remember(
            'low-stock.navigation-badge',
            now()->addMinute(),
            fn (): int => LowStockTable::needsAttentionQuery()->count(),
        );

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public function getSubheading(): string|Htmlable|null
    {
        return 'Products at or below their minimum level. Anything already on order is shown as incoming, and does not need ordering again.';
    }

    public function table(Table $table): Table
    {
        return LowStockTable::configure($table);
    }
}

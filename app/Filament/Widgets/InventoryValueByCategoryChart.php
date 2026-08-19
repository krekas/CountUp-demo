<?php

namespace App\Filament\Widgets;

use App\Actions\Reporting\InventoryStatistics;
use App\Models\Product;
use Filament\Widgets\ChartWidget;

/**
 * Where the money is sitting. Value is `quantity on hand × purchase price`, so this is what
 * the shelves cost the company, not what they would sell for.
 */
class InventoryValueByCategoryChart extends ChartWidget
{
    protected static ?int $sort = 5;

    protected ?string $pollingInterval = null;

    protected ?string $heading = 'Stock value by category';

    protected ?string $description = 'Quantity on hand at purchase price.';

    public static function canView(): bool
    {
        return auth()->user()?->can('viewAny', Product::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getData(): array
    {
        $categories = app(InventoryStatistics::class)->valueByCategory();

        return [
            'datasets' => [
                [
                    'label' => 'Stock value',
                    'data' => $categories->pluck('value')->all(),
                    'backgroundColor' => '#f59e0b',
                ],
            ],
            'labels' => $categories->pluck('name')->all(),
        ];
    }

    protected function getType(): string
    {
        return 'bar';
    }

    /**
     * @return array<string, mixed>
     */
    protected function getOptions(): array
    {
        return [
            'plugins' => [
                'legend' => ['display' => false],
            ],
            'scales' => [
                'y' => ['beginAtZero' => true],
            ],
        ];
    }
}

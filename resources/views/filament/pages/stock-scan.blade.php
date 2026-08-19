<x-filament-panels::page>
    {{-- One big box that keeps the focus: the scanner types into it and presses enter. --}}
    <form wire:submit="lookUp">
        {{ $this->form }}

        <x-filament::button type="submit" size="lg" class="mt-4 w-full sm:w-auto">
            Look up
        </x-filament::button>
    </form>

    @php
        $product = $this->getProduct();
        $status = $this->getProductStatus();
    @endphp

    @if ($product)
        <x-filament::section>
            <x-slot name="heading">{{ $product->name }}</x-slot>

            <x-slot name="description">
                <span class="font-mono">{{ $product->sku }}</span>
                @if ($product->barcode)
                    &middot; <span class="font-mono">{{ $product->barcode }}</span>
                @endif
            </x-slot>

            <x-slot name="headerEnd">
                <x-filament::badge :color="$status->getColor()" :icon="$status->getIcon()">
                    {{ $status->getLabel() }}
                </x-filament::badge>
            </x-slot>

            <dl class="grid grid-cols-2 gap-4 sm:grid-cols-4">
                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">On the shelf</dt>
                    <dd class="text-3xl font-bold tabular-nums text-gray-950 dark:text-white">
                        {{ $product->quantity_on_hand }}
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">Minimum</dt>
                    <dd class="text-3xl font-bold tabular-nums text-gray-500 dark:text-gray-400">
                        {{ $product->minimum_stock_level }}
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">Incoming</dt>
                    <dd class="text-3xl font-bold tabular-nums text-gray-500 dark:text-gray-400">
                        {{ $product->incomingQuantity() ?: '—' }}
                    </dd>
                </div>

                <div>
                    <dt class="text-sm text-gray-500 dark:text-gray-400">Location</dt>
                    <dd class="text-lg font-medium text-gray-950 dark:text-white">
                        {{ $product->storage_location ?? 'Not set' }}
                    </dd>
                </div>
            </dl>

            {{-- Big targets: this is being tapped with a thumb, holding a box. --}}
            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                {{ $this->receiveStockAction }}
                {{ $this->removeStockAction }}
                {{ $this->recordMovementAction }}
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>

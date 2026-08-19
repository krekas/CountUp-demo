@if ($modules)
    <svg
        class="ean13"
        width="{{ $width }}"
        height="{{ $height }}"
        viewBox="0 0 {{ $width }} {{ $height }}"
        role="img"
        aria-label="Barcode {{ $digits }}"
        shape-rendering="crispEdges"
        xmlns="http://www.w3.org/2000/svg"
    >
        <rect width="{{ $width }}" height="{{ $height }}" fill="#fff" />

        @foreach (str_split($modules) as $index => $module)
            @if ($module === '1')
                <rect x="{{ $index * $moduleWidth }}" y="0" width="{{ $moduleWidth }}" height="{{ $height }}" fill="#000" />
            @endif
        @endforeach
    </svg>
@endif

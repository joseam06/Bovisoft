@props(['label', 'icon', 'href', 'linkLabel' => 'Ver detalles', 'tone' => 'red'])

<article {{ $attributes->class(['dashboard-metric']) }} data-tone="{{ $tone }}">
    <div class="dashboard-metric-heading">
        <span class="dashboard-metric-icon" aria-hidden="true"><i class="fa-solid {{ $icon }}"></i></span>
        <div class="dashboard-metric-heading-text">
            <p class="dashboard-metric-label">{{ $label }}</p>
            <p class="dashboard-metric-value">{{ $value }}</p>
        </div>
    </div>
    @if($slot->isNotEmpty())<div class="dashboard-metric-details">{{ $slot }}</div>@endif
    <div class="dashboard-metric-footer">
        <span class="dashboard-metric-summary">{{ $summary }}</span>
        <a href="{{ $href }}" class="dashboard-metric-link" aria-label="{{ $linkLabel }}: {{ $label }}">
            {{ $linkLabel }}<i class="fa-solid fa-arrow-right" aria-hidden="true"></i>
        </a>
    </div>
</article>

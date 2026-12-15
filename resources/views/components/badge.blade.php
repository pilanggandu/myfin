@props([
    'variant' => 'default',
])
@php
    $classes = match($variant) {
        'personal' => 'bg-cream text-charcoal border border-line',
        'shared' => 'bg-forest-light text-forest border border-forest/20',
        'active' => 'bg-forest-light text-forest border border-forest/20',
        'inactive' => 'bg-cream text-muted border border-line',
        default => 'bg-ivory text-charcoal border border-line',
    };
@endphp

<span {{ $attributes->merge(['class' => 'inline-flex items-center px-2.5 py-0.5 rounded-md text-[11px] font-semibold ' . $classes]) }}>
    {{ $slot }}
</span>

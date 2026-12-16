@props(['name', 'title', 'subtitle' => null, 'icon' => 'lucide:plus', 'size' => 'md', 'open' => false])

<div x-data="{ show: @js((bool) $open) }"
     x-on:open-dialog.window="if ($event.detail === @js($name)) show = true"
     x-on:close-dialog.window="if ($event.detail === @js($name)) show = false"
     x-on:keydown.escape.window="show = false"
     x-effect="if (show) $nextTick(() => { const f = $el.querySelector('input:not([type=hidden]):not([readonly]), select, textarea'); if (f) f.focus(); })"
     x-show="show" x-cloak x-transition.opacity.duration.150ms
     class="md-wrap" @click.self="show = false"
     role="dialog" aria-modal="true" aria-label="{{ $title }}">
    <div class="md-panel md-{{ $size }}">
        <div class="md-head">
            <span class="ac-chip-icon tone-success"><iconify-icon icon="{{ $icon }}"></iconify-icon></span>
            <div>
                <h3>{{ $title }}</h3>
                @if ($subtitle)<p>{{ $subtitle }}</p>@endif
            </div>
            <button type="button" class="ac-icon-btn md-close" @click="show = false" aria-label="Fermer">
                <iconify-icon icon="lucide:x"></iconify-icon>
            </button>
        </div>
        <div class="md-body">
            {{ $slot }}
        </div>
    </div>
</div>
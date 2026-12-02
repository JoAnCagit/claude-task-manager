@php
    $current = \Filament\Facades\Filament::getTenant();
    $tenants = auth()->user()->getTenants(\Filament\Facades\Filament::getCurrentPanel())
        ->reject(fn ($tenant) => $tenant->is($current));
    // Al cambiar de organización se conserva la página actual (si es el panel, se abre el panel).
    $last = \App\Http\Middleware\RememberLastPage::relativePath(request());
    $last = $last !== null ? '/'.$last : '';
@endphp

@if ($current)
    <x-filament::dropdown placement="bottom-start" teleport style="margin-inline-start:1.5rem;">
        <x-slot name="trigger">
            <button type="button" class="tenant-switcher-btn" style="background:transparent;border:1px solid color-mix(in oklab, var(--tb-fg, currentColor) 45%, transparent);display:flex;align-items:center;gap:.5rem;padding:.35rem .6rem;border-radius:.5rem;font-size:.875rem;font-weight:600;">
                <span>{{ $current->nombre }}</span>
                <x-filament::icon icon="heroicon-m-chevron-down" style="width:1rem;height:1rem;" />
            </button>
        </x-slot>

        <x-filament::dropdown.list>
            @forelse ($tenants as $tenant)
                <x-filament::dropdown.list.item tag="a" :href="\Filament\Facades\Filament::getUrl($tenant) . $last">
                    {{ $tenant->nombre }}
                </x-filament::dropdown.list.item>
            @empty
                <x-filament::dropdown.list.item>No hay otras organizaciones</x-filament::dropdown.list.item>
            @endforelse
        </x-filament::dropdown.list>
    </x-filament::dropdown>
@endif

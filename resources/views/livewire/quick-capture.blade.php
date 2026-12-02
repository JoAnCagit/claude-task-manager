{{-- Captura rápida: sin botón visible, se abre con Alt+N desde cualquier página del panel. --}}
<div x-data x-on:keydown.window.alt.n.prevent="$wire.mountAction('capture')">
    <x-filament-actions::modals />
</div>

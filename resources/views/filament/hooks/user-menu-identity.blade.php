@php
    $user = filament()->auth()->user();
@endphp

{{-- Quién tiene la sesión iniciada, encima de «Perfil». --}}
<div class="fi-user-menu-identity">
    <p class="fi-user-menu-identity-name">{{ $user->name }}</p>
    <p class="fi-user-menu-identity-email">{{ $user->email }}</p>
</div>

<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;
use Symfony\Component\HttpFoundation\Response;

/**
 * Recuerda la última página visitada dentro de una organización (ruta relativa a la organización)
 * para reabrirla al entrar de nuevo al panel y al cambiar de organización.
 */
class RememberLastPage
{
    public const COOKIE = 'ultima_pagina';

    public function handle(Request $request, Closure $next): Response
    {
        $tenant = Filament::getTenant();
        $isDashboard = $request->route()?->getName() === 'filament.admin.pages.dashboard';

        // Entrada «en frío» al panel (sin venir de otra página nuestra): ir a la última página usada.
        if ($tenant && $isDashboard && $request->isMethod('GET') && ! $this->comesFromHere($request)) {
            $last = $this->sanitize($request->cookie(self::COOKIE));

            if ($last !== null) {
                return redirect(Filament::getUrl($tenant).'/'.$last);
            }
        }

        $response = $next($request);

        if ($tenant
            && $request->isMethod('GET')
            && ! $request->header('X-Livewire')
            && $response->getStatusCode() === 200
            && ! $isDashboard
        ) {
            $relative = static::relativePath($request);

            if ($relative !== null) {
                Cookie::queue(self::COOKIE, $relative, 60 * 24 * 365);
            }
        }

        return $response;
    }

    /** Ruta de la página actual sin el prefijo de organización (p. ej. «tasks?proyecto=3»), o null en el panel. */
    public static function relativePath(Request $request): ?string
    {
        $tenant = $request->route('tenant');
        $prefix = 'admin/organizacion/'.(is_object($tenant) ? $tenant->getKey() : $tenant);
        $path = $request->path();

        if (! str_starts_with($path, $prefix.'/')) {
            return null;
        }

        $relative = substr($path, strlen($prefix) + 1);
        $query = $request->getQueryString();

        return $relative.($query ? '?'.$query : '');
    }

    private function sanitize(mixed $value): ?string
    {
        if (! is_string($value) || $value === '' || str_contains($value, '//') || str_contains($value, '..') || preg_match('/^[a-z0-9\-_\/]+(\?[^\s#]*)?$/i', $value) !== 1) {
            return null;
        }

        return $value;
    }

    private function comesFromHere(Request $request): bool
    {
        $referer = parse_url((string) $request->headers->get('referer'), PHP_URL_HOST);

        return $referer !== null && $referer === $request->getHost();
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Quien tenga que cambiar su contraseña (p. ej., el administrador inicial con la clave
 * provisional) solo puede ver la página de cambio de contraseña o cerrar sesión.
 */
class EnsurePasswordIsChanged
{
    public const ROUTE = 'password.change';

    public function handle(Request $request, Closure $next): Response
    {
        $user = Filament::auth()->user();
        $panel = Filament::getCurrentOrDefaultPanel();

        if (
            $user?->must_change_password
            && ! $request->routeIs($panel->generateRouteName(self::ROUTE), $panel->generateRouteName('auth.logout'))
        ) {
            return redirect()->route($panel->generateRouteName(self::ROUTE));
        }

        return $next($request);
    }
}

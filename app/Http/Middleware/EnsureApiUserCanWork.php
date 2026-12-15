<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Igual que en el panel: con una contraseña provisional no se puede trabajar hasta cambiarla. */
class EnsureApiUserCanWork
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_if(
            (bool) $request->user()?->must_change_password,
            403,
            'Tienes una contraseña provisional: entra en el panel y cámbiala para volver a usar este acceso.',
        );

        return $next($request);
    }
}

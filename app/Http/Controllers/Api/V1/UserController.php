<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** De quién es el token: lo usa el instalador de la skill para comprobar que el acceso funciona. */
class UserController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => ['nombre' => $request->user()->name]]);
    }
}

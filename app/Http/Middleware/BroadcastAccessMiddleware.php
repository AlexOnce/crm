<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class BroadcastAccessMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! in_array($user->role, ['admin', 'supervisor'], true)) {
            return response()->json([
                'success' => false,
                'message' => 'Acceso denegado: Se requieren permisos para enviar Avisos SMS.',
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}

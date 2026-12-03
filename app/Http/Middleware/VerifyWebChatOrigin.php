<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyWebChatOrigin
{
    /**
     * Valida que las peticiones al WebChat provengan únicamente de dominios oficiales de TAMep
     * para prevenir suplantación, abuso desde scripts externos y ataques automatizados.
     */
    public function handle(Request $request, Closure $next): Response
    {
        // En entornos locales/desarrollo permitir pruebas desde localhost
        if (! app()->environment('production')) {
            return $next($request);
        }

        $allowedHosts = [
            'tamep.bo',
            'www.tamep.bo',
            'testing.tamep.bo',
            'boot.tamep.bo',
        ];

        $origin = (string) $request->headers->get('Origin', '');
        $referer = (string) $request->headers->get('Referer', '');
        $source = $origin !== '' ? $origin : $referer;

        if ($source === '') {
            return response()->json([
                'success' => false,
                'message' => 'Acceso denegado: origen de solicitud no autorizado.',
            ], 403);
        }

        $host = strtolower((string) parse_url($source, PHP_URL_HOST));
        if (! in_array($host, $allowedHosts, true)) {
            return response()->json([
                'success' => false,
                'message' => 'Acceso denegado: dominio no autorizado para el WebChat.',
            ], 403);
        }

        return $next($request);
    }
}

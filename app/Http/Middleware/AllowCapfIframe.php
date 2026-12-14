<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Permite que o formulário público do CAPF seja incorporado via iframe
 * em domínios autorizados (ex.: Landing Page no Joomla / SP Page Builder).
 */
class AllowCapfIframe
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->remove('X-Frame-Options');

        $allowedOrigins = config('capf.iframe_allowed_origins');

        if (! empty($allowedOrigins)) {
            $ancestors = "'self' ".implode(' ', $allowedOrigins);
            $response->headers->set('Content-Security-Policy', "frame-ancestors {$ancestors}");
        } else {
            $response->headers->set('Content-Security-Policy', 'frame-ancestors *');
        }

        return $response;
    }
}

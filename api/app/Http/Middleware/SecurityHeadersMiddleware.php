<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Add security-related HTTP response headers.
 * Recommended for production (HTTPS). Safe to use in all environments.
 */
class SecurityHeadersMiddleware
{
    private const PERMISSIONS_POLICY = 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), browsing-topics=()';

    // JSON never loads anything, so it can deny every source.
    private const CSP_JSON = "default-src 'none'; frame-ancestors 'none'";

    // HTML pages (Filament panel, Horizon) run Livewire/Alpine with inline and eval-based scripts;
    // a source list would break them, so the policy only limits framing, plugins and the base URL.
    private const CSP_HTML = "frame-ancestors 'self'; object-src 'none'; base-uri 'self'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('Permissions-Policy', self::PERMISSIONS_POLICY);

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $this->isJson($response) ? self::CSP_JSON : self::CSP_HTML);
        }

        if ($this->isSecureRequest($request)) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains; preload');
        }

        return $response;
    }

    private function isJson(Response $response): bool
    {
        return str_contains((string) $response->headers->get('Content-Type'), 'json');
    }

    private function isSecureRequest(Request $request): bool
    {
        return $request->secure();
    }
}

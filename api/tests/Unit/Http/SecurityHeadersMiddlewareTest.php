<?php

declare(strict_types=1);

namespace Tests\Unit\Http;

use App\Http\Middleware\SecurityHeadersMiddleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

final class SecurityHeadersMiddlewareTest extends TestCase
{
    public function test_json_response_gets_a_deny_all_content_security_policy(): void
    {
        // Given an API endpoint answering with JSON
        $response = $this->handle(new JsonResponse(['status' => 'ok']));

        // Then nothing may be loaded or framed from it
        $this->assertSame("default-src 'none'; frame-ancestors 'none'", $response->headers->get('Content-Security-Policy'));
    }

    public function test_html_response_gets_a_csp_that_keeps_admin_panel_scripts_working(): void
    {
        // Given an HTML page such as the Filament panel or Horizon
        $response = $this->handle(new Response('<html></html>', 200, ['Content-Type' => 'text/html; charset=utf-8']));

        // Then the policy limits framing, plugins and base URL, but not script sources
        $csp = $response->headers->get('Content-Security-Policy');
        $this->assertSame("frame-ancestors 'self'; object-src 'none'; base-uri 'self'", $csp);
    }

    public function test_every_response_gets_the_common_security_headers(): void
    {
        $response = $this->handle(new JsonResponse([]), secure: true);

        $this->assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->headers->get('Referrer-Policy'));
        $this->assertSame(
            'camera=(), microphone=(), geolocation=(), payment=(), usb=(), browsing-topics=()',
            $response->headers->get('Permissions-Policy'),
        );
        $this->assertSame('max-age=31536000; includeSubDomains; preload', $response->headers->get('Strict-Transport-Security'));
    }

    public function test_plain_http_request_gets_no_hsts(): void
    {
        $response = $this->handle(new JsonResponse([]), secure: false);

        $this->assertFalse($response->headers->has('Strict-Transport-Security'));
    }

    public function test_csp_set_by_the_application_is_kept(): void
    {
        // Given a response that already carries its own policy
        $own = new Response('<html></html>', 200, [
            'Content-Type' => 'text/html',
            'Content-Security-Policy' => "default-src 'self'",
        ]);

        $response = $this->handle($own);

        $this->assertSame("default-src 'self'", $response->headers->get('Content-Security-Policy'));
    }

    private function handle(Response $response, bool $secure = true): Response
    {
        $request = Request::create(($secure ? 'https' : 'http').'://moviemind.test/');

        return (new SecurityHeadersMiddleware)->handle($request, static fn () => $response);
    }
}

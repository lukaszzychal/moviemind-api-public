<?php

use App\Http\Middleware\AdaptiveRateLimit;
use App\Http\Middleware\AdminBasicAuth;
use App\Http\Middleware\AdminTokenAuth;
use App\Http\Middleware\ApiKeyAuth;
use App\Http\Middleware\HorizonBasicAuth;
use App\Http\Middleware\PlanBasedRateLimit;
use App\Http\Middleware\PlanFeatureMiddleware;
use App\Http\Middleware\RequestIdMiddleware;
use App\Http\Middleware\SecurityHeadersMiddleware;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\HandleCors;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Trust all proxies (Docker/Nginx)
        $middleware->trustProxies(at: '*');
        // Enable CORS for browser clients (frontend on separate origin).
        $middleware->append(HandleCors::class);

        // Add request-id and correlation-id middleware globally
        $middleware->append(RequestIdMiddleware::class);
        $middleware->append(SetLocale::class);
        // Security headers (X-Content-Type-Options, X-Frame-Options, Referrer-Policy, HSTS when HTTPS)
        $middleware->append(SecurityHeadersMiddleware::class);

        $middleware->alias([
            'horizon.basic' => HorizonBasicAuth::class,
            'admin.basic' => AdminBasicAuth::class,
            'admin.token' => AdminTokenAuth::class,
            'adaptive.rate.limit' => AdaptiveRateLimit::class,
            'api.key.auth' => ApiKeyAuth::class,
            'plan.rate.limit' => PlanBasedRateLimit::class,
            'plan.feature' => PlanFeatureMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

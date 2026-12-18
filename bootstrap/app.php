<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__ . '/../routes/web.php',
        commands: __DIR__ . '/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->validateCsrfTokens(except: [
            '/',
            '/login',
            'sso/login',
        ]);
        $middleware->alias([
            'role' => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'role_or_permission' => \Spatie\Permission\Middleware\RoleOrPermissionMiddleware::class,
            'sensitive' => \App\Http\Middleware\EnsureSensitiveAccess::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\SecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Sunucu post_max_size sınırını aşan istekleri zarifçe geri çevir (413 Payload Too Large)
        $exceptions->render(function (\Illuminate\Http\Exceptions\PostTooLargeException $e, \Illuminate\Http\Request $request) {
            $serverLimit = ini_get('post_max_size') ?: '40M';
            $message = "Yüklemeye çalıştığınız dosya sunucu PHP üst sınırını ({$serverLimit}) aşıyor. Daha büyük dosyalar için sistem yöneticisiyle iletişime geçiniz veya dosyaları bölerek yükleyiniz.";

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => $message,
                ], 413);
            }

            return back()->withInput()->withErrors(['Hata' => $message]);
        });
    })->create();

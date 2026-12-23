<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'check.desktop' => \App\Http\Middleware\CheckViewDesktopPermission::class,
            'check.mobile'  => \App\Http\Middleware\CheckViewMobilePermission::class,
            'applicant.auth' => \App\Http\Middleware\ApplicantAuth::class,
            'applicant.onboarded' => \App\Http\Middleware\EnsureApplicantProfileComplete::class,
            'mobile.auth' => \App\Http\Middleware\MobileAuth::class,
        ]);
        // Header keamanan untuk semua respons (web, API, file)
        $middleware->append(\App\Http\Middleware\SecurityHeaders::class);
        // Proxy (Cloudflare / load balancer) hanya dipercaya bila TRUSTED_PROXIES diisi, agar IP
        // pengunjung tidak bisa dipalsukan lewat header X-Forwarded-For (melewati batas login).
        if ($proxies = env('TRUSTED_PROXIES')) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        $middleware->web(append: [
            \App\Http\Middleware\MarkDownloadComplete::class,
            \App\Http\Middleware\EnsureAccountActive::class,
        ]);
        $middleware->api(append: [
            \App\Http\Middleware\EnsureAccountActive::class,
        ]);
        // Dibaca JS untuk menutup popup loading setelah download dimulai.
        $middleware->encryptCookies(except: [
            'download_token',
        ]);
        // Tidak ada pengecualian CSRF: editor surat sudah mengirim X-CSRF-TOKEN.
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

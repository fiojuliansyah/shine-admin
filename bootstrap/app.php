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
        $middleware->validateCsrfTokens(except: [
            'manage/letters/upload-image',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

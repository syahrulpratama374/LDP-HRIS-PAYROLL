<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use App\Http\Middleware\DynamicRolePermission; // <-- 1. Tambahkan Import Ini
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'role' => \App\Http\Middleware\CheckRole::class,
            'dynamic.role' => DynamicRolePermission::class, // <-- 2. Tambahkan Alias Ini
        ]);

        // Sesuai Playbook: Seluruh user yang berhasil login diarahkan ke satu endpoint tunggal
        $middleware->redirectUsersTo('/dashboard');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Halaman error 403/404 bergaya aplikasi (Inertia) agar tidak tampil sebagai
        // halaman Laravel polos atau modal iframe. 500/503 sengaja tidak diubah.
        $exceptions->respond(function (Response $response, Throwable $exception, Request $request) {
            $status = $response->getStatusCode();

            if (! in_array($status, [403, 404], true) || $request->is('api/*') || $request->expectsJson()) {
                return $response;
            }

            // Pesan khusus dari abort(403, '...') ditampilkan; pesan generik diabaikan.
            // Pesan 404 tidak pernah ditampilkan (bisa berisi nama model dari findOrFail).
            $pesanGenerik = [
                '',
                'Forbidden',
                'This action is unauthorized.',
                'Anda tidak memiliki hak akses untuk membuka halaman ini.',
            ];
            $pesan = $status === 403 && ! in_array(trim($exception->getMessage()), $pesanGenerik, true)
                ? $exception->getMessage()
                : null;

            return Inertia::render('Error', [
                'status' => $status,
                'pesan' => $pesan,
            ])->toResponse($request)->setStatusCode($status);
        });
    })->create();
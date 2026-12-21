<?php

use App\Http\Middleware\AddSecurityHeaders;
use App\Http\Middleware\AuthenticatePatient;
use App\Http\Middleware\EnsureAuthSessionValid;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\ClinicSetting;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;
use Spatie\Permission\Middleware\RoleOrPermissionMiddleware;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->encryptCookies(except: ['appearance', 'sidebar_state']);

        $middleware->redirectUsersTo(function (Request $request): string {
            if ($request->routeIs('patient.*') || $request->is('care', 'care/*')) {
                return route('patient.dashboard');
            }

            return route('dashboard');
        });

        $middleware->alias([
            'auth.patient' => AuthenticatePatient::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
            'role_or_permission' => RoleOrPermissionMiddleware::class,
        ]);

        $middleware->web(append: [
            EnsureAuthSessionValid::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            AddSecurityHeaders::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->expectsJson() || $request->is('api/*'),
        );

        $exceptions->respond(function (Response $response, Throwable $exception, Request $request): Response {
            $statusCode = $response->getStatusCode();

            if (
                ! in_array($statusCode, [403, 404], true)
                || ! in_array($request->method(), ['GET', 'HEAD'], true)
                || $request->expectsJson()
                || $request->is('api/*')
            ) {
                return $response;
            }

            $isPatientSignedIn = false;
            $isStaffSignedIn = false;

            if ($request->hasSession()) {
                try {
                    $isPatientSignedIn = Auth::guard('patient')->check();
                    $isStaffSignedIn = Auth::guard('web')->check();
                } catch (Throwable) {
                    // Ignore guard resolution failures on error responses
                }
            }

            if ($statusCode === 403 && (! $isPatientSignedIn || $isStaffSignedIn)) {
                return $response;
            }

            try {
                $clinicSetting = ClinicSetting::current();
            } catch (Throwable) {
                $clinicSetting = new ClinicSetting;
            }

            $clinicName = trim((string) ($clinicSetting->clinic_name ?? '')) ?: (string) config('app.name', 'ClinicConnect');

            return Inertia::render('Error', [
                'status' => $statusCode,
                'name' => $clinicName,
                'clinic' => [
                    'name' => $clinicName,
                    'tagline' => $clinicSetting->resolvedTagline(),
                    'doctorName' => $clinicSetting->doctor_name,
                    'logoUrl' => $clinicSetting->logoUrl(),
                    'phone' => $clinicSetting->phone,
                ],
                'requestedPath' => '/'.ltrim($request->path(), '/'),
                'isPatientSignedIn' => $isPatientSignedIn,
            ])->toResponse($request)->setStatusCode($statusCode);
        });
    })->create();

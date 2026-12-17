<?php

namespace App\Http\Middleware;

use App\Models\ClinicSetting;
use App\Models\User;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $staffUser = $request->user('web');
        $patientUser = $request->user('patient');
        $isPatientRoute = $request->routeIs('patient.*') || $request->is('care', 'care/*');

        $activeGuard = $isPatientRoute
            ? ($patientUser !== null ? 'patient' : ($staffUser !== null ? 'web' : null))
            : ($staffUser !== null ? 'web' : ($patientUser !== null ? 'patient' : null));

        $activeUser = $activeGuard === 'patient' ? $patientUser : $staffUser;

        if ($request->hasSession() && $request->session()->has('toast')) {
            Inertia::flash('toast', $request->session()->get('toast'));
        }

        try {
            $clinicSetting = ClinicSetting::current();
        } catch (\Throwable) {
            $clinicSetting = new ClinicSetting;
        }

        $clinicName = trim((string) ($clinicSetting->clinic_name ?? '')) ?: config('app.name');

        return [
            ...parent::share($request),
            'name' => $clinicName,
            'clinic' => [
                'name' => $clinicName,
                'tagline' => $clinicSetting->resolvedTagline(),
                'doctorName' => $clinicSetting->doctor_name,
                'logoUrl' => $clinicSetting->logoUrl(),
                'phone' => $clinicSetting->phone,
            ],
            'auth' => [
                'guard' => $activeGuard,
                'patient' => $patientUser,
                'staff' => $staffUser,
                'user' => $activeUser,
                'isAdmin' => ($staffUser instanceof User) ? $staffUser->isAdmin() : false,
                'roles' => ($staffUser instanceof User) ? $staffUser->getRoleNames()->all() : [],
                'permissions' => ($staffUser instanceof User) ? $staffUser->getAllPermissions()->pluck('name')->all() : [],
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
        ];
    }
}

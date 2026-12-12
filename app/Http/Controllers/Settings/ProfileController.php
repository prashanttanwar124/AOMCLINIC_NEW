<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use App\Services\SmsGatewayService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('admin/settings/Profile', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request, SmsGatewayService $smsGateway): RedirectResponse|JsonResponse
    {
        $validated = $request->validated();

        if (array_key_exists('phone', $validated)) {
            $validated['phone'] = filled($validated['phone'])
                ? $smsGateway->normalizeMobile((string) $validated['phone'])
                : null;
        }

        $request->user()->fill($validated);

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        $toast = ['type' => 'success', 'message' => __('Profile updated.')];

        if ($request->expectsJson()) {
            return response()->json(['toast' => $toast]);
        }

        Inertia::flash('toast', $toast);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        $deleted = DB::transaction(function () use ($user): bool {
            $freshUser = User::query()->lockForUpdate()->find($user->id);

            if ($freshUser === null) {
                return false;
            }

            if ($freshUser->hasRole('admin') && User::role('admin')->lockForUpdate()->count() <= 1) {
                return false;
            }

            $freshUser->delete();

            return true;
        });

        if (! $deleted) {
            $message = 'Cannot delete the last administrator account.';
            $toast = ['type' => 'error', 'message' => $message];

            Inertia::flash('toast', $toast);

            return redirect()->back()
                ->withErrors(['password' => $message])
                ->with('toast', $toast);
        }

        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}

<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Models\BookingSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page.
     */
    public function edit(Request $request): Response
    {
        $user = $request->user();
        $rawPhone = trim((string) ($user?->phone ?? ''));
        $maskedPhone = null;

        if ($rawPhone !== '') {
            $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
            $maskedPhone = strlen($digits) >= 4
                ? '••••••'.substr($digits, -4)
                : $rawPhone;
        }

        return Inertia::render('admin/settings/Security', [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'passwordChangedAt' => $user?->password_changed_at
                ? $user->password_changed_at->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A')
                : null,
            'hasRecoveryPhone' => $rawPhone !== '',
            'maskedRecoveryPhone' => $maskedPhone,
        ]);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse|JsonResponse
    {
        $user = $request->user();
        $changedAt = now();

        $user->forceFill([
            'password' => $request->password,
            'remember_token' => Str::random(60),
            'password_changed_at' => $changedAt,
        ])->save();

        if ($request->hasSession()) {
            $request->session()->put('auth_password_stamp_web', $changedAt->getTimestamp());

            if (config('session.driver') === 'database') {
                DB::connection(config('session.connection'))
                    ->table((string) config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $request->session()->getId())
                    ->delete();
            }
        } elseif (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table((string) config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }

        $toast = ['type' => 'success', 'message' => __('Password updated.')];

        if ($request->expectsJson()) {
            return response()->json(['toast' => $toast]);
        }

        Inertia::flash('toast', $toast);

        return back();
    }
}

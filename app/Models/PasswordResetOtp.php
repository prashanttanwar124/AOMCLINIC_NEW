<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'scope',
    'mobile',
    'target_hash',
    'otp_hash',
    'attempts',
    'expires_at',
    'verified_at',
    'consumed_at',
    'failed_at',
    'ip_address',
])]
class PasswordResetOtp extends Model
{
    public const SCOPE_ADMIN = 'admin';

    public const SCOPE_PATIENT = 'patient';

    public const TTL_MINUTES = 10;

    public const RESEND_COOLDOWN_SECONDS = 60;

    public const MAX_ATTEMPTS = 5;

    /**
     * The model's default values for attributes.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'attempts' => 0,
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'expires_at' => 'datetime',
            'verified_at' => 'datetime',
            'consumed_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /**
     * Scope to active, unconsumed, non-expired OTPs for a given scope and mobile.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeActiveFor(Builder $query, string $scope, string $mobile): Builder
    {
        return $query
            ->where('scope', $scope)
            ->where('mobile', $mobile)
            ->whereNull('consumed_at')
            ->where('expires_at', '>', now());
    }

    /**
     * Determine whether this OTP has expired.
     */
    public function isExpired(): bool
    {
        return $this->expires_at === null || $this->expires_at->isPast();
    }

    /**
     * Determine whether this OTP has exceeded maximum verification attempts.
     */
    public function isLockedOut(): bool
    {
        return $this->attempts >= self::MAX_ATTEMPTS;
    }

    /**
     * Determine whether this OTP has already been consumed.
     */
    public function isConsumed(): bool
    {
        return $this->consumed_at !== null;
    }
}

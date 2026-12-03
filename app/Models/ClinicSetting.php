<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable([
    'clinic_name',
    'tagline',
    'doctor_name',
    'doctor_qualifications',
    'doctor_title',
    'doctor_registration_no',
    'clinic_registration_no',
    'address',
    'phone',
    'email',
    'logo_path',
])]
class ClinicSetting extends Model
{
    public const DEFAULT_TAGLINE = 'Healing Consciously';

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'tagline' => self::DEFAULT_TAGLINE,
    ];

    /**
     * Get the current settings record.
     */
    public static function current(): self
    {
        return static::query()->latest('id')->first() ?? new self;
    }

    /**
     * Get the clinic tagline, falling back to the default tagline when empty.
     */
    public function resolvedTagline(): string
    {
        $tagline = trim((string) ($this->tagline ?? ''));

        return $tagline !== '' ? $tagline : self::DEFAULT_TAGLINE;
    }

    /**
     * Get the root-relative public URL for the clinic logo.
     */
    public function logoUrl(): ?string
    {
        if (! $this->logo_path) {
            return null;
        }

        return '/storage/'.ltrim($this->logo_path, '/');
    }
}

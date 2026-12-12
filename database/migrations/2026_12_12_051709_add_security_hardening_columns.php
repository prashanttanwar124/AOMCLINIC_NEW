<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('password_reset_otps', function (Blueprint $table) {
            if (! Schema::hasColumn('password_reset_otps', 'target_hash')) {
                $table->string('target_hash', 64)->nullable()->after('mobile')->index();
            }

            if (! Schema::hasColumn('password_reset_otps', 'failed_at')) {
                $table->timestamp('failed_at')->nullable()->after('consumed_at');
            }
        });

        Schema::table('patients', function (Blueprint $table) {
            if (! Schema::hasColumn('patients', 'normalized_phone')) {
                $table->string('normalized_phone', 20)->nullable()->after('phone')->index();
            }

            if (! Schema::hasColumn('patients', 'password_changed_at')) {
                $table->timestamp('password_changed_at')->nullable()->after('password');
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'password_changed_at')) {
                $table->timestamp('password_changed_at')->nullable()->after('password');
            }
        });

        // Backfill normalized_phone for existing patients in chunks
        DB::table('patients')
            ->select(['id', 'phone', 'country_calling_code'])
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->orderBy('id')
            ->chunkById(500, function ($rows): void {
                foreach ($rows as $row) {
                    $normalized = self::normalizeDigits((string) $row->phone, (string) ($row->country_calling_code ?: '91'));

                    if ($normalized !== null) {
                        DB::table('patients')
                            ->where('id', $row->id)
                            ->update(['normalized_phone' => $normalized]);
                    }
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('password_reset_otps', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('password_reset_otps', 'target_hash') ? 'target_hash' : null,
                Schema::hasColumn('password_reset_otps', 'failed_at') ? 'failed_at' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('patients', function (Blueprint $table) {
            $columns = array_values(array_filter([
                Schema::hasColumn('patients', 'normalized_phone') ? 'normalized_phone' : null,
                Schema::hasColumn('patients', 'password_changed_at') ? 'password_changed_at' : null,
            ]));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });

        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'password_changed_at')) {
                $table->dropColumn('password_changed_at');
            }
        });
    }

    /**
     * Normalize a raw phone string into canonical lookup digits.
     */
    private static function normalizeDigits(string $phone, string $callingCode = '91'): ?string
    {
        $raw = trim($phone);
        $digits = preg_replace('/\D+/', '', $raw) ?? '';

        if ($digits === '') {
            return null;
        }

        $calling = preg_replace('/\D+/', '', $callingCode) ?: '91';

        if (! str_starts_with($raw, '+') && strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (str_starts_with($raw, '+') && str_starts_with($digits, $calling) && strlen($digits) - strlen($calling) >= 7) {
            $digits = substr($digits, strlen($calling));
        }

        if (strlen($digits) < 7 || strlen($digits) > 20) {
            return null;
        }

        return $digits;
    }
};

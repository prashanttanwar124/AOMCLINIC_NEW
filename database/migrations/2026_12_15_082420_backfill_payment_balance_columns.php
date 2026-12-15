<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Backfill paid_amount, payment_status, and payment_settled_at for existing billing records.
     */
    public function up(): void
    {
        DB::table('appointments')
            ->select(['id', 'amount', 'payment_type', 'medicine_status', 'updated_at'])
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $method = Str::lower(trim((string) ($row->payment_type ?? '')));
                    $amount = round(max(0, (float) ($row->amount ?? 0)), 2);
                    $dispensed = (bool) $row->medicine_status;

                    if (! $dispensed) {
                        if (in_array($method, ['balance', 'unpaid'], true)) {
                            DB::table('appointments')
                                ->where('id', $row->id)
                                ->update([
                                    'paid_amount' => 0,
                                    'payment_status' => 'unpaid',
                                ]);
                        }

                        continue;
                    }

                    if (in_array($method, ['balance', 'unpaid'], true)) {
                        DB::table('appointments')
                            ->where('id', $row->id)
                            ->update([
                                'paid_amount' => 0,
                                'payment_status' => 'unpaid',
                                'payment_settled_at' => null,
                            ]);
                    } elseif ($method === 'not applicable') {
                        DB::table('appointments')
                            ->where('id', $row->id)
                            ->update([
                                'paid_amount' => 0,
                                'payment_status' => 'paid',
                                'payment_settled_at' => $row->updated_at,
                            ]);
                    } else {
                        DB::table('appointments')
                            ->where('id', $row->id)
                            ->update([
                                'paid_amount' => $amount,
                                'payment_status' => 'paid',
                                'payment_settled_at' => $row->updated_at,
                            ]);
                    }
                }
            });

        DB::table('medicine_bookings')
            ->select(['id', 'amount', 'payment_type', 'payment_status', 'fulfilled_at', 'updated_at'])
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $method = Str::lower(trim((string) ($row->payment_type ?? '')));
                    $status = Str::lower(trim((string) ($row->payment_status ?? 'unpaid')));
                    $amount = round(max(0, (float) ($row->amount ?? 0)), 2);
                    $settledAt = $row->fulfilled_at ?? $row->updated_at;

                    if ($method === 'not applicable') {
                        DB::table('medicine_bookings')
                            ->where('id', $row->id)
                            ->update([
                                'paid_amount' => 0,
                                'payment_status' => 'paid',
                                'payment_settled_at' => $settledAt,
                            ]);
                    } elseif ($status === 'paid') {
                        DB::table('medicine_bookings')
                            ->where('id', $row->id)
                            ->update([
                                'paid_amount' => $amount,
                                'payment_settled_at' => $settledAt,
                            ]);
                    } else {
                        DB::table('medicine_bookings')
                            ->where('id', $row->id)
                            ->update([
                                'paid_amount' => 0,
                                'payment_settled_at' => null,
                            ]);
                    }
                }
            });

        DB::table('courier_parcels')
            ->select(['id', 'amount', 'payment_status', 'delivered_date', 'updated_at'])
            ->orderBy('id')
            ->chunkById(200, function ($rows): void {
                foreach ($rows as $row) {
                    $status = Str::lower(trim((string) ($row->payment_status ?? 'unpaid')));
                    $amount = round(max(0, (float) ($row->amount ?? 0)), 2);

                    if ($status === 'paid') {
                        DB::table('courier_parcels')
                            ->where('id', $row->id)
                            ->update([
                                'paid_amount' => $amount,
                                'payment_settled_at' => $row->delivered_date ?? $row->updated_at,
                            ]);
                    } else {
                        DB::table('courier_parcels')
                            ->where('id', $row->id)
                            ->update([
                                'paid_amount' => 0,
                                'payment_settled_at' => null,
                            ]);
                    }
                }
            });
    }

    /**
     * Reverse the data backfill (no-op; columns are dropped by the DDL migration).
     */
    public function down(): void
    {
        //
    }
};

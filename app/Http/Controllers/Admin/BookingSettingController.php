<?php

namespace App\Http\Controllers\Admin;

use App\Events\QueueUpdated;
use App\Http\Controllers\Controller;
use App\Models\BookingSetting;
use App\Models\ClinicClosureHistory;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class BookingSettingController extends Controller
{
    /**
     * Display the booking settings page.
     */
    public function index(): Response
    {
        $settings = BookingSetting::current();
        $today = BookingSetting::clinicToday()->toDateString();

        $this->backfillMissingClosureHistory($settings, $today);

        $closureHistory = ClinicClosureHistory::query()
            ->with(['creator:id,name', 'updater:id,name'])
            ->orderByDesc('closure_date')
            ->orderByDesc('id')
            ->limit(250)
            ->get()
            ->map(function (ClinicClosureHistory $entry) use ($today): array {
                $dateStr = $entry->closure_date?->toDateString() ?? '';
                $slots = $this->normalizeSlots($entry->slots ?? []);

                $effectiveStatus = match (true) {
                    $entry->status === ClinicClosureHistory::STATUS_CANCELLED => 'cancelled',
                    $dateStr !== '' && $dateStr < $today => 'completed',
                    $dateStr === $today && $entry->status === ClinicClosureHistory::STATUS_ACTIVE => 'active_today',
                    $entry->status === ClinicClosureHistory::STATUS_COMPLETED => 'completed',
                    default => 'upcoming',
                };

                return [
                    'id' => $entry->id,
                    'closure_date' => $dateStr,
                    'date_label' => $entry->closure_date?->format('d M Y') ?? $dateStr,
                    'day_name' => $entry->closure_date?->format('l') ?? '',
                    'year' => $entry->closure_date ? (int) $entry->closure_date->format('Y') : null,
                    'slots' => $slots,
                    'is_full_day' => in_array('Morning', $slots, true) && in_array('Evening', $slots, true),
                    'closure_type' => $entry->closure_type,
                    'status' => $entry->status,
                    'effective_status' => $effectiveStatus,
                    'reason' => $entry->reason,
                    'recorded_by' => $entry->updater?->name ?? $entry->creator?->name,
                    'recorded_at_label' => $entry->created_at
                        ? $entry->created_at->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A')
                        : null,
                    'cancelled_at_label' => $entry->cancelled_at
                        ? $entry->cancelled_at->timezone(BookingSetting::CLINIC_TIMEZONE)->format('d M Y, g:i A')
                        : null,
                ];
            })
            ->values();

        $normalizedClosures = collect($settings->clinic_closures ?? [])
            ->map(fn (mixed $closure): array => [
                'date' => substr(trim((string) Arr::get($closure, 'date', '')), 0, 10),
                'slot' => $this->normalizeSlots(Arr::get($closure, 'slot', [])),
                'reason' => filled(Arr::get($closure, 'reason'))
                    ? trim((string) Arr::get($closure, 'reason'))
                    : null,
            ])
            ->filter(fn (array $closure): bool => $closure['date'] !== '')
            ->sortBy('date')
            ->values()
            ->all();

        return Inertia::render('admin/BookingSettings', [
            'today' => $today,
            'settings' => [
                'morning_slot_capacity' => $settings->morning_slot_capacity,
                'evening_slot_capacity' => $settings->evening_slot_capacity,
                'booking_enabled' => $settings->booking_enabled,
                'booking_open_days' => $settings->booking_open_days,
                'morning_opening_time' => $settings->morning_opening_time ? substr($settings->morning_opening_time, 0, 5) : null,
                'morning_closing_time' => $settings->morning_closing_time ? substr($settings->morning_closing_time, 0, 5) : null,
                'evening_opening_time' => $settings->evening_opening_time ? substr($settings->evening_opening_time, 0, 5) : null,
                'evening_closing_time' => $settings->evening_closing_time ? substr($settings->evening_closing_time, 0, 5) : null,
                'clinic_closures' => $normalizedClosures,
                'closed_days' => $settings->closed_days ?? [],
                'notice_enabled' => $settings->notice_enabled,
                'notice_text' => $settings->notice_text,
            ],
            'closureHistory' => $closureHistory,
        ]);
    }

    /**
     * Update the booking settings and record clinic closure history.
     */
    public function update(Request $request): RedirectResponse
    {
        $data = $request->all();
        foreach (['morning_opening_time', 'morning_closing_time', 'evening_opening_time', 'evening_closing_time'] as $field) {
            if (isset($data[$field]) && (trim((string) $data[$field]) === '' || $data[$field] === '')) {
                $data[$field] = null;
            }
        }

        $validated = validator($data, [
            'morning_slot_capacity' => ['required', 'integer', 'min:0'],
            'evening_slot_capacity' => ['required', 'integer', 'min:0'],
            'booking_enabled' => ['required', 'boolean'],
            'booking_open_days' => ['required', 'integer', 'min:1', 'max:30'],
            'morning_opening_time' => ['nullable', 'date_format:H:i'],
            'morning_closing_time' => ['nullable', 'date_format:H:i'],
            'evening_opening_time' => ['nullable', 'date_format:H:i'],
            'evening_closing_time' => ['nullable', 'date_format:H:i'],
            'clinic_closures' => ['nullable', 'array'],
            'clinic_closures.*.date' => ['required', 'date_format:Y-m-d'],
            'clinic_closures.*.slot' => ['required', 'array', 'min:1'],
            'clinic_closures.*.slot.*' => ['required', 'string', 'in:Morning,Evening,morning,evening'],
            'clinic_closures.*.reason' => ['nullable', 'string', 'max:255'],
            'closed_days' => ['nullable', 'array'],
            'closed_days.*' => ['required', 'integer', 'min:0', 'max:6'],
            'notice_enabled' => ['required', 'boolean'],
            'notice_text' => ['nullable', 'string'],
        ])->validate();

        $settings = BookingSetting::current();
        $wasBookingEnabled = (bool) $settings->booking_enabled;

        $normalizedClosures = collect($validated['clinic_closures'] ?? [])
            ->map(function (array $closure): array {
                $item = [
                    'date' => $closure['date'],
                    'slot' => $this->normalizeSlots($closure['slot'] ?? []),
                ];

                if (filled($closure['reason'] ?? null)) {
                    $item['reason'] = trim((string) $closure['reason']);
                }

                return $item;
            })
            ->sortBy('date')
            ->values()
            ->all();

        $settings->fill([
            ...$validated,
            'clinic_closures' => $normalizedClosures,
            'closed_days' => array_values(array_map('intval', $validated['closed_days'] ?? [])),
        ]);
        $settings->save();

        $this->syncClosureHistory(
            normalizedClosures: $normalizedClosures,
            wasBookingEnabled: $wasBookingEnabled,
            isBookingEnabled: (bool) $settings->booking_enabled,
            noticeText: $settings->notice_text,
            userId: $request->user()?->id,
        );

        try {
            broadcast(new QueueUpdated('All'))->toOthers();
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'Booking settings updated successfully.',
        ]);
    }

    /**
     * Delete a saved entry from clinic closure history.
     */
    public function destroyClosureHistory(ClinicClosureHistory $clinicClosureHistory): RedirectResponse
    {
        $clinicClosureHistory->delete();

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'Closure history entry removed.',
        ]);
    }

    /**
     * Sync active, completed, cancelled, and paused closures into persistent history.
     *
     * @param  list<array{date: string, slot: list<string>, reason?: string}>  $normalizedClosures
     */
    private function syncClosureHistory(
        array $normalizedClosures,
        bool $wasBookingEnabled,
        bool $isBookingEnabled,
        ?string $noticeText,
        ?int $userId,
    ): void {
        $today = BookingSetting::clinicToday()->toDateString();
        $activeDates = [];

        foreach ($normalizedClosures as $closure) {
            $dateStr = $closure['date'];
            $slots = $closure['slot'];
            $reason = $closure['reason'] ?? null;
            $activeDates[] = $dateStr;

            $existing = ClinicClosureHistory::query()
                ->where('closure_type', ClinicClosureHistory::TYPE_SCHEDULED_DATE)
                ->whereDate('closure_date', $dateStr)
                ->latest('id')
                ->first();

            $targetStatus = $dateStr < $today
                ? ClinicClosureHistory::STATUS_COMPLETED
                : ClinicClosureHistory::STATUS_ACTIVE;

            if ($existing) {
                $existing->update([
                    'slots' => $slots,
                    'reason' => $reason ?? $existing->reason,
                    'status' => $targetStatus,
                    'cancelled_at' => null,
                    'updated_by' => $userId,
                ]);
            } else {
                ClinicClosureHistory::query()->create([
                    'closure_date' => $dateStr,
                    'slots' => $slots,
                    'closure_type' => ClinicClosureHistory::TYPE_SCHEDULED_DATE,
                    'status' => $targetStatus,
                    'reason' => $reason,
                    'created_by' => $userId,
                    'updated_by' => $userId,
                ]);
            }
        }

        // Preserve any previously active scheduled closures that were removed from active rules
        $removedActive = ClinicClosureHistory::query()
            ->where('closure_type', ClinicClosureHistory::TYPE_SCHEDULED_DATE)
            ->where('status', ClinicClosureHistory::STATUS_ACTIVE)
            ->get()
            ->reject(fn (ClinicClosureHistory $entry): bool => in_array($entry->closure_date?->toDateString(), $activeDates, true));

        foreach ($removedActive as $entry) {
            $entryDate = $entry->closure_date?->toDateString() ?? '';

            if ($entryDate !== '' && $entryDate < $today) {
                $entry->update([
                    'status' => ClinicClosureHistory::STATUS_COMPLETED,
                    'updated_by' => $userId,
                ]);
            } else {
                $entry->update([
                    'status' => ClinicClosureHistory::STATUS_CANCELLED,
                    'cancelled_at' => now(),
                    'updated_by' => $userId,
                ]);
            }
        }

        // Log global online booking pause/resume transitions
        if ($wasBookingEnabled && ! $isBookingEnabled) {
            $pauseReason = filled($noticeText)
                ? Str::limit(trim((string) $noticeText), 255)
                : 'Online booking paused globally';

            ClinicClosureHistory::query()->create([
                'closure_date' => $today,
                'slots' => ['Morning', 'Evening'],
                'closure_type' => ClinicClosureHistory::TYPE_BOOKING_PAUSED,
                'status' => ClinicClosureHistory::STATUS_ACTIVE,
                'reason' => $pauseReason,
                'created_by' => $userId,
                'updated_by' => $userId,
            ]);
        } elseif (! $wasBookingEnabled && $isBookingEnabled) {
            ClinicClosureHistory::query()
                ->where('closure_type', ClinicClosureHistory::TYPE_BOOKING_PAUSED)
                ->where('status', ClinicClosureHistory::STATUS_ACTIVE)
                ->update([
                    'status' => ClinicClosureHistory::STATUS_COMPLETED,
                    'updated_by' => $userId,
                ]);
        }
    }

    /**
     * Ensure any pre-existing closure dates in booking_settings are backfilled into history.
     */
    private function backfillMissingClosureHistory(BookingSetting $settings, string $today): void
    {
        $closures = $settings->clinic_closures ?? [];
        if ($closures === []) {
            return;
        }

        $existingDates = ClinicClosureHistory::query()
            ->where('closure_type', ClinicClosureHistory::TYPE_SCHEDULED_DATE)
            ->pluck('closure_date')
            ->map(fn ($date): string => $date instanceof CarbonInterface ? $date->toDateString() : substr((string) $date, 0, 10))
            ->all();

        foreach ($closures as $closure) {
            $dateStr = substr(trim((string) Arr::get($closure, 'date', '')), 0, 10);
            if ($dateStr === '' || in_array($dateStr, $existingDates, true)) {
                continue;
            }

            $slots = $this->normalizeSlots(Arr::get($closure, 'slot', []));
            if ($slots === []) {
                continue;
            }

            ClinicClosureHistory::query()->create([
                'closure_date' => $dateStr,
                'slots' => $slots,
                'closure_type' => ClinicClosureHistory::TYPE_SCHEDULED_DATE,
                'status' => $dateStr < $today
                    ? ClinicClosureHistory::STATUS_COMPLETED
                    : ClinicClosureHistory::STATUS_ACTIVE,
                'reason' => filled(Arr::get($closure, 'reason'))
                    ? trim((string) Arr::get($closure, 'reason'))
                    : null,
            ]);

            $existingDates[] = $dateStr;
        }
    }

    /**
     * Normalize slot names to canonical Title Case (Morning / Evening).
     *
     * @return list<string>
     */
    private function normalizeSlots(mixed $slots): array
    {
        return collect(is_array($slots) ? $slots : [])
            ->map(fn (mixed $slot): string => match (Str::lower(trim((string) $slot))) {
                'm', 'morning' => 'Morning',
                'e', 'evening' => 'Evening',
                default => Str::title(trim((string) $slot)),
            })
            ->filter(fn (string $slot): bool => $slot !== '')
            ->unique()
            ->values()
            ->all();
    }
}

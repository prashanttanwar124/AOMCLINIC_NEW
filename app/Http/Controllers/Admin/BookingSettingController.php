<?php

namespace App\Http\Controllers\Admin;

use App\Events\LiveDisplayPinUpdated;
use App\Events\QueueUpdated;
use App\Http\Controllers\Controller;
use App\Models\BookingSetting;
use App\Models\ClinicClosureHistory;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;
use Inertia\Inertia;
use Inertia\Response;

class BookingSettingController extends Controller
{
    /**
     * Display the booking settings page.
     */
    public function index(Request $request): Response
    {
        $user = $request->user();
        $isAdmin = $user instanceof User && $user->isAdmin();
        $settings = $isAdmin
            ? BookingSetting::ensureTodayDeletePin()
            : BookingSetting::current();
        $today = BookingSetting::clinicToday()->toDateString();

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
            'completedDeletePin' => $isAdmin ? [
                'pin' => $settings->completed_appointment_delete_pin,
                'walkInPin' => BookingSetting::deriveWalkInPinFromDeletePin($settings->completed_appointment_delete_pin),
                'generatedDate' => $settings->completed_appointment_delete_pin_date?->toDateString(),
                'generatedDateLabel' => $settings->completed_appointment_delete_pin_date?->format('d M Y'),
            ] : null,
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

        $validator = validator($data, [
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
        ]);

        $validator->after(function (Validator $validator) use ($data): void {
            $morningOpen = $data['morning_opening_time'] ?? null;
            $morningClose = $data['morning_closing_time'] ?? null;
            if (
                is_string($morningOpen)
                && is_string($morningClose)
                && ! $validator->errors()->has('morning_opening_time')
                && ! $validator->errors()->has('morning_closing_time')
                && $morningClose <= $morningOpen
            ) {
                $validator->errors()->add('morning_closing_time', 'The morning closing time must be after the morning opening time.');
            }

            $eveningOpen = $data['evening_opening_time'] ?? null;
            $eveningClose = $data['evening_closing_time'] ?? null;
            if (
                is_string($eveningOpen)
                && is_string($eveningClose)
                && ! $validator->errors()->has('evening_opening_time')
                && ! $validator->errors()->has('evening_closing_time')
                && $eveningClose <= $eveningOpen
            ) {
                $validator->errors()->add('evening_closing_time', 'The evening closing time must be after the evening opening time.');
            }
        });

        $validated = $validator->validate();

        $normalizedClosures = collect($validated['clinic_closures'] ?? [])
            ->groupBy('date')
            ->map(function ($group, string $date): array {
                $mergedSlots = $this->normalizeSlots(
                    $group->flatMap(fn (array $closure): array => (array) ($closure['slot'] ?? []))->all()
                );

                usort($mergedSlots, fn (string $a, string $b): int => ($a === 'Morning' ? 0 : 1) <=> ($b === 'Morning' ? 0 : 1));

                $reason = $group
                    ->map(fn (array $closure): ?string => filled($closure['reason'] ?? null) ? trim((string) $closure['reason']) : null)
                    ->filter()
                    ->last();

                $item = [
                    'date' => $date,
                    'slot' => $mergedSlots,
                ];

                if ($reason !== null) {
                    $item['reason'] = $reason;
                }

                return $item;
            })
            ->sortBy('date')
            ->values()
            ->all();

        DB::transaction(function () use ($validated, $normalizedClosures, $request): void {
            $settings = BookingSetting::query()->latest('id')->lockForUpdate()->first() ?? new BookingSetting;
            $wasBookingEnabled = (bool) $settings->booking_enabled;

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
        });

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
     * Manually regenerate the daily 4-digit PIN for deleting completed appointments (Admin only).
     */
    public function regenerateDeletePin(Request $request): RedirectResponse
    {
        abort_unless($request->user() instanceof User && $request->user()->isAdmin(), 403);

        $settings = BookingSetting::rotateDeletePin();
        $walkInPin = BookingSetting::deriveWalkInPinFromDeletePin($settings->completed_appointment_delete_pin);
        $pinDate = $settings->completed_appointment_delete_pin_date?->toDateString()
            ?? BookingSetting::clinicToday()->toDateString();

        try {
            broadcast(new LiveDisplayPinUpdated($walkInPin, $pinDate));
        } catch (\Throwable $e) {
            report($e);
        }

        return redirect()->back()->with('toast', [
            'type' => 'success',
            'message' => 'A new 4-digit PIN has been generated and synced to the waiting-room TV QR code.',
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
                    'reason' => $reason,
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

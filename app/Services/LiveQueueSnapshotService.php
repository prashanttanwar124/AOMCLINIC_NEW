<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\BookingSetting;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class LiveQueueSnapshotService
{
    /**
     * Short TTL for today's shared anonymous queue snapshot cache (seconds).
     */
    private const CACHE_TTL_SECONDS = 15;

    /**
     * Maximum safe JSON payload size for Reverb WebSocket broadcasts (under 10 KB default limit).
     */
    private const MAX_BROADCAST_BYTES = 8500;

    /**
     * Invalidate today's cached public live queue snapshot.
     */
    public function forgetToday(?CarbonInterface $today = null): void
    {
        $date = $today ?? BookingSetting::clinicToday();
        Cache::forget($this->cacheKey($date));
    }

    /**
     * Return today's anonymous public live queue snapshot (zero patient PHI),
     * reading from short-lived cache unless `$fresh` is requested.
     *
     * @return array{
     *     today: string,
     *     todayFormatted: string,
     *     currentSession: string,
     *     morningTimings: ?string,
     *     eveningTimings: ?string,
     *     isMorningClosed: bool,
     *     isEveningClosed: bool,
     *     isMorningRunning: bool,
     *     isEveningRunning: bool,
     *     noticeEnabled: bool,
     *     noticeText: ?string,
     *     morningRunningToken: ?string,
     *     eveningRunningToken: ?string,
     *     morningQueue: list<array{token: string, sequence: int, status: string}>,
     *     eveningQueue: list<array{token: string, sequence: int, status: string}>
     * }
     */
    public function getPublicSnapshot(bool $fresh = false): array
    {
        $today = BookingSetting::clinicToday();
        $cacheKey = $this->cacheKey($today);

        if ($fresh) {
            $snapshot = $this->computePublicSnapshot($today);
            Cache::put($cacheKey, $snapshot, self::CACHE_TTL_SECONDS);

            return $snapshot;
        }

        /** @var array<string, mixed> */
        return Cache::remember(
            $cacheKey,
            self::CACHE_TTL_SECONDS,
            fn (): array => $this->computePublicSnapshot($today),
        );
    }

    /**
     * Build a compact anonymous queue snapshot payload (zero PHI) suitable for both
     * Reverb WebSocket broadcasts and lightweight Smart TV JSON snapshot polling.
     *
     * @return array{
     *     today: string,
     *     todayFormatted: string,
     *     currentSession: string,
     *     morningTimings: ?string,
     *     eveningTimings: ?string,
     *     isMorningClosed: bool,
     *     isEveningClosed: bool,
     *     isMorningRunning: bool,
     *     isEveningRunning: bool,
     *     noticeEnabled: bool,
     *     noticeText: ?string,
     *     morningRunningToken: ?string,
     *     eveningRunningToken: ?string,
     *     m: list<array{0: string, 1: int, 2: string}>,
     *     e: list<array{0: string, 1: int, 2: string}>
     * }
     */
    public function getCompactPublicSnapshot(bool $fresh = false): array
    {
        $snapshot = $this->getPublicSnapshot(fresh: $fresh);

        $encodeQueue = static function (array $items): array {
            return array_map(
                static fn (array $item): array => [
                    (string) $item['token'],
                    (int) $item['sequence'],
                    match ($item['status']) {
                        'running' => 'r',
                        'on_hold' => 'h',
                        'complete' => 'c',
                        default => 'p',
                    },
                ],
                $items,
            );
        };

        return [
            'today' => $snapshot['today'],
            'todayFormatted' => $snapshot['todayFormatted'],
            'currentSession' => $snapshot['currentSession'],
            'morningTimings' => $snapshot['morningTimings'],
            'eveningTimings' => $snapshot['eveningTimings'],
            'isMorningClosed' => $snapshot['isMorningClosed'],
            'isEveningClosed' => $snapshot['isEveningClosed'],
            'isMorningRunning' => $snapshot['isMorningRunning'],
            'isEveningRunning' => $snapshot['isEveningRunning'],
            'noticeEnabled' => $snapshot['noticeEnabled'],
            'noticeText' => $snapshot['noticeText'],
            'morningRunningToken' => $snapshot['morningRunningToken'],
            'eveningRunningToken' => $snapshot['eveningRunningToken'],
            'm' => $encodeQueue($snapshot['morningQueue']),
            'e' => $encodeQueue($snapshot['eveningQueue']),
        ];
    }

    /**
     * Build an ultra-compact anonymous WebSocket payload for Reverb `QueueUpdated`.
     * Returns null if serialized payload exceeds Reverb's safe size budget so clients fall back to staggered HTTP sync.
     *
     * @return array<string, mixed>|null
     */
    public function buildBroadcastSnapshot(): ?array
    {
        $compact = $this->getCompactPublicSnapshot(fresh: true);

        $encoded = json_encode($compact);

        if ($encoded === false || strlen($encoded) > self::MAX_BROADCAST_BYTES) {
            return null;
        }

        return $compact;
    }

    /**
     * Compute today's lean, zero-PHI public live queue snapshot from indexed columns only.
     *
     * @return array{
     *     today: string,
     *     todayFormatted: string,
     *     currentSession: string,
     *     morningTimings: ?string,
     *     eveningTimings: ?string,
     *     isMorningClosed: bool,
     *     isEveningClosed: bool,
     *     isMorningRunning: bool,
     *     isEveningRunning: bool,
     *     noticeEnabled: bool,
     *     noticeText: ?string,
     *     morningRunningToken: ?string,
     *     eveningRunningToken: ?string,
     *     morningQueue: list<array{token: string, sequence: int, status: string}>,
     *     eveningQueue: list<array{token: string, sequence: int, status: string}>
     * }
     */
    private function computePublicSnapshot(CarbonInterface $today): array
    {
        $appointments = Appointment::query()
            ->select([
                'id',
                'appointment_number',
                'appointment_order',
                'slot',
                'status',
                'on_hold',
            ])
            ->onDate($today)
            ->orderBy('appointment_order')
            ->orderBy('id')
            ->get();

        $currentAppointmentIds = $this->resolveCurrentAppointmentIds($appointments);

        $morningRunningApt = $appointments->first(
            fn (Appointment $apt): bool => $apt->id === ($currentAppointmentIds['Morning'] ?? null)
        );
        $eveningRunningApt = $appointments->first(
            fn (Appointment $apt): bool => $apt->id === ($currentAppointmentIds['Evening'] ?? null)
        );

        $morningQueue = $appointments
            ->filter(fn (Appointment $apt): bool => Appointment::sessionLabelForSlot($apt->slot) === 'Morning')
            ->map(fn (Appointment $apt): array => [
                'token' => (string) $apt->appointment_number,
                'sequence' => (int) $apt->appointment_order,
                'status' => $this->resolveQueueStatus($apt, $currentAppointmentIds),
            ])
            ->values()
            ->all();

        $eveningQueue = $appointments
            ->filter(fn (Appointment $apt): bool => Appointment::sessionLabelForSlot($apt->slot) === 'Evening')
            ->map(fn (Appointment $apt): array => [
                'token' => (string) $apt->appointment_number,
                'sequence' => (int) $apt->appointment_order,
                'status' => $this->resolveQueueStatus($apt, $currentAppointmentIds),
            ])
            ->values()
            ->all();

        $settings = BookingSetting::current();
        $now = BookingSetting::clinicNow();
        $currentTime = $now->toTimeString();

        $morningOpen = $settings->morning_opening_time;
        $morningClose = $settings->morning_closing_time;
        $eveningOpen = $settings->evening_opening_time;
        $eveningClose = $settings->evening_closing_time;

        $morningTimings = ($morningOpen && $morningClose)
            ? Carbon::parse($morningOpen)->format('g:i A').' - '.Carbon::parse($morningClose)->format('g:i A')
            : null;

        $eveningTimings = ($eveningOpen && $eveningClose)
            ? Carbon::parse($eveningOpen)->format('g:i A').' - '.Carbon::parse($eveningClose)->format('g:i A')
            : null;

        $isMorningClosed = $settings->isClosedOn($today, 'Morning');
        $isEveningClosed = $settings->isClosedOn($today, 'Evening');

        $isMorningRunning = ! $isMorningClosed
            && $morningOpen !== null
            && $morningClose !== null
            && $currentTime >= $morningOpen
            && $currentTime <= $morningClose;

        $isEveningRunning = ! $isEveningClosed
            && $eveningOpen !== null
            && $eveningClose !== null
            && $currentTime >= $eveningOpen
            && $currentTime <= $eveningClose;

        return [
            'today' => $today->toDateString(),
            'todayFormatted' => $today->format('l, d M Y'),
            'currentSession' => $settings->activeSessionForTime($now),
            'morningTimings' => $morningTimings,
            'eveningTimings' => $eveningTimings,
            'isMorningClosed' => $isMorningClosed,
            'isEveningClosed' => $isEveningClosed,
            'isMorningRunning' => $isMorningRunning,
            'isEveningRunning' => $isEveningRunning,
            'noticeEnabled' => (bool) $settings->notice_enabled,
            'noticeText' => $settings->notice_text,
            'morningRunningToken' => $morningRunningApt ? (string) $morningRunningApt->appointment_number : null,
            'eveningRunningToken' => $eveningRunningApt ? (string) $eveningRunningApt->appointment_number : null,
            'morningQueue' => $morningQueue,
            'eveningQueue' => $eveningQueue,
        ];
    }

    /**
     * Resolve the running appointment ID per session.
     *
     * @param  Collection<int, Appointment>  $appointments
     * @return array{Morning: ?int, Evening: ?int}
     */
    private function resolveCurrentAppointmentIds(Collection $appointments): array
    {
        return [
            'Morning' => $appointments
                ->filter(fn (Appointment $apt): bool => Appointment::sessionLabelForSlot($apt->slot) === 'Morning')
                ->first(fn (Appointment $apt): bool => ! $apt->on_hold && Str::lower((string) $apt->status) !== 'complete')
                ?->id,
            'Evening' => $appointments
                ->filter(fn (Appointment $apt): bool => Appointment::sessionLabelForSlot($apt->slot) === 'Evening')
                ->first(fn (Appointment $apt): bool => ! $apt->on_hold && Str::lower((string) $apt->status) !== 'complete')
                ?->id,
        ];
    }

    /**
     * Determine queue status for an appointment row.
     *
     * @param  array{Morning: ?int, Evening: ?int}  $currentAppointmentIds
     */
    private function resolveQueueStatus(Appointment $appointment, array $currentAppointmentIds): string
    {
        $session = Appointment::sessionLabelForSlot($appointment->slot);

        return match (true) {
            Str::lower((string) $appointment->status) === 'complete' => 'complete',
            (bool) $appointment->on_hold => 'on_hold',
            $appointment->id === ($currentAppointmentIds[$session] ?? null) => 'running',
            default => 'pending',
        };
    }

    private function cacheKey(CarbonInterface $date): string
    {
        return 'live_queue:public_snapshot:'.$date->toDateString();
    }
}

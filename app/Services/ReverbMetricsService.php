<?php

namespace App\Services;

use App\Models\BookingSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class ReverbMetricsService
{
    /**
     * Fetch live Echo WebSocket connection and active channel metrics from Laravel Reverb.
     *
     * @return array{
     *     status: 'online'|'offline'|'disabled',
     *     driver: string,
     *     connections: int,
     *     activeChannels: int,
     *     totalSubscriptions: int,
     *     channels: list<array{name: string, label: string, subscribers: int, isGroup: bool}>,
     *     checkedAt: string,
     *     message: string|null
     * }
     */
    public function snapshot(): array
    {
        $driver = (string) config('broadcasting.default', 'null');
        $checkedAt = BookingSetting::clinicNow()->format('g:i:s A');

        if ($driver !== 'reverb') {
            return [
                'status' => 'disabled',
                'driver' => $driver,
                'connections' => 0,
                'activeChannels' => 0,
                'totalSubscriptions' => 0,
                'channels' => [],
                'checkedAt' => $checkedAt,
                'message' => "Broadcasting driver is set to \"{$driver}\" (Reverb is not active).",
            ];
        }

        $config = (array) config('broadcasting.connections.reverb', []);
        $appId = trim((string) ($config['app_id'] ?? ''));
        $appKey = trim((string) ($config['key'] ?? ''));
        $appSecret = trim((string) ($config['secret'] ?? ''));

        if ($appId === '' || $appKey === '' || $appSecret === '') {
            return [
                'status' => 'disabled',
                'driver' => $driver,
                'connections' => 0,
                'activeChannels' => 0,
                'totalSubscriptions' => 0,
                'channels' => [],
                'checkedAt' => $checkedAt,
                'message' => 'Reverb credentials (APP_ID / KEY / SECRET) are not configured.',
            ];
        }

        $options = (array) ($config['options'] ?? []);
        $scheme = (string) ($options['scheme'] ?? 'http');
        $host = (string) ($options['host'] ?? '127.0.0.1');
        $port = (int) ($options['port'] ?? 8080);
        $pathPrefix = trim((string) config('reverb.servers.reverb.path', ''), '/');
        $baseUrl = "{$scheme}://{$host}:{$port}".($pathPrefix !== '' ? "/{$pathPrefix}" : '');

        try {
            $connectionsPayload = $this->signedGet(
                baseUrl: $baseUrl,
                path: "/apps/{$appId}/connections",
                appKey: $appKey,
                appSecret: $appSecret,
            );

            $channelsPayload = $this->signedGet(
                baseUrl: $baseUrl,
                path: "/apps/{$appId}/channels",
                appKey: $appKey,
                appSecret: $appSecret,
                extraParams: ['info' => 'subscription_count'],
            );
        } catch (\Throwable) {
            return [
                'status' => 'offline',
                'driver' => $driver,
                'connections' => 0,
                'activeChannels' => 0,
                'totalSubscriptions' => 0,
                'channels' => [],
                'checkedAt' => $checkedAt,
                'message' => "Reverb server ({$host}:{$port}) is not reachable right now.",
            ];
        }

        $connections = max(0, (int) ($connectionsPayload['connections'] ?? 0));
        $rawChannels = is_array($channelsPayload['channels'] ?? null)
            ? $channelsPayload['channels']
            : [];

        $channels = $this->formatChannels($rawChannels);
        $totalSubscriptions = (int) collect($rawChannels)->sum(
            fn (mixed $meta): int => is_array($meta)
                ? max(0, (int) ($meta['subscription_count'] ?? $meta['user_count'] ?? 0))
                : 0
        );

        return [
            'status' => 'online',
            'driver' => $driver,
            'connections' => $connections,
            'activeChannels' => count($rawChannels),
            'totalSubscriptions' => $totalSubscriptions,
            'channels' => $channels,
            'checkedAt' => $checkedAt,
            'message' => null,
        ];
    }

    /**
     * Execute a Pusher/Reverb HMAC-SHA256 signed GET request.
     *
     * @param  array<string, string>  $extraParams
     * @return array<string, mixed>
     */
    private function signedGet(
        string $baseUrl,
        string $path,
        string $appKey,
        string $appSecret,
        array $extraParams = [],
    ): array {
        $params = array_merge($extraParams, [
            'auth_key' => $appKey,
            'auth_timestamp' => (string) time(),
            'auth_version' => '1.0',
        ]);

        ksort($params);

        $queryToSign = collect($params)
            ->map(fn (string $value, string $key): string => "{$key}={$value}")
            ->implode('&');

        $signature = hash_hmac('sha256', "GET\n{$path}\n{$queryToSign}", $appSecret);
        $params['auth_signature'] = $signature;

        $response = Http::connectTimeout(0.8)
            ->timeout(1.5)
            ->acceptJson()
            ->get($baseUrl.$path, $params);

        if (! $response->successful()) {
            throw new \RuntimeException("Reverb API returned HTTP {$response->status()}.");
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    /**
     * Format raw Reverb channel map into a concise, sorted display list.
     *
     * @param  array<string, mixed>  $rawChannels
     * @return list<array{name: string, label: string, subscribers: int, isGroup: bool}>
     */
    private function formatChannels(array $rawChannels): array
    {
        $items = [];
        $patientPortalChannels = 0;
        $patientPortalSubscribers = 0;

        foreach ($rawChannels as $channelName => $meta) {
            $name = (string) $channelName;
            $subscribers = is_array($meta)
                ? max(0, (int) ($meta['subscription_count'] ?? $meta['user_count'] ?? 0))
                : 0;

            if (Str::startsWith($name, 'private-patient.')) {
                $patientPortalChannels++;
                $patientPortalSubscribers += $subscribers;

                continue;
            }

            $items[] = [
                'name' => $name,
                'label' => $this->friendlyChannelLabel($name),
                'subscribers' => $subscribers,
                'isGroup' => false,
            ];
        }

        if ($patientPortalChannels > 0) {
            $items[] = [
                'name' => "private-patient.* ({$patientPortalChannels} channels)",
                'label' => 'Patient Care Channels',
                'subscribers' => $patientPortalSubscribers,
                'isGroup' => true,
            ];
        }

        usort($items, fn (array $a, array $b): int => $b['subscribers'] <=> $a['subscribers'] ?: strcmp($a['name'], $b['name']));

        return array_slice($items, 0, 10);
    }

    /**
     * Map raw Reverb channel names to friendly clinic labels.
     */
    private function friendlyChannelLabel(string $name): string
    {
        return match ($name) {
            'live-status-viewers' => 'Live Status Viewers',
            'live-queue' => 'Live Queue & Tokens',
            'private-admin.intercom', 'private-clinic-intercom' => 'Clinic Intercom',
            'private-admin.live-display' => 'Live TV Displays',
            'private-admin.medicine-bookings', 'medicine-bookings', 'private-medicine-bookings' => 'Medicine Bookings',
            default => Str::of($name)
                ->replaceFirst('private-', '')
                ->replaceFirst('presence-', '')
                ->replace(['.', '-', '_'], ' ')
                ->headline()
                ->toString(),
        };
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Events\IntercomMessageAcknowledged;
use App\Events\IntercomMessageSent;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\StoreIntercomMessageRequest;
use App\Models\BookingSetting;
use App\Models\IntercomMessage;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IntercomMessageController extends Controller
{
    /**
     * List today's shift intercom messages and optionally older messages.
     */
    public function index(Request $request): JsonResponse
    {
        $user = $request->user();

        if (! ($user instanceof User) || ! $user->can('access admin panel')) {
            abort(403);
        }

        $messages = IntercomMessage::query()
            ->todayShift()
            ->orderBy('created_at')
            ->orderBy('id')
            ->get()
            ->map(fn (IntercomMessage $message): array => $message->toPayload())
            ->values()
            ->all();

        $hasOlder = IntercomMessage::query()->beforeTodayShift()->exists();
        $includeOlder = $request->boolean('include_older');
        $olderLimit = min(max($request->integer('older_limit', 50), 1), 100);

        $olderMessages = [];

        if ($includeOlder) {
            $olderMessages = IntercomMessage::query()
                ->beforeTodayShift()
                ->orderByDesc('created_at')
                ->orderByDesc('id')
                ->limit($olderLimit)
                ->get()
                ->reverse()
                ->values()
                ->map(fn (IntercomMessage $message): array => $message->toPayload())
                ->all();
        }

        return response()->json([
            'messages' => $messages,
            'olderMessages' => $olderMessages,
            'hasOlder' => $hasOlder,
            'todayDate' => BookingSetting::clinicToday()->toDateString(),
        ]);
    }

    /**
     * Store and broadcast a new clinic intercom message.
     */
    public function store(StoreIntercomMessageRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $message = IntercomMessage::query()->create([
            'sender_id' => $user->id,
            'sender_name' => $user->name,
            'sender_role' => IntercomMessage::resolvePrimaryRoleForUser($user),
            'target_role' => $validated['target_role'] ?? IntercomMessage::TARGET_ALL,
            'kind' => $validated['kind'] ?? IntercomMessage::KIND_CUSTOM,
            'body' => $validated['body'],
        ]);

        $payload = $message->toPayload();

        broadcast(new IntercomMessageSent($payload))->toOthers();

        return response()->json([
            'message' => $payload,
        ], 201);
    }

    /**
     * Mark an intercom message as acknowledged ("Coming / Done") and broadcast.
     */
    public function acknowledge(Request $request, IntercomMessage $intercomMessage): JsonResponse
    {
        $user = $request->user();

        if (! ($user instanceof User) || ! $user->can('access admin panel')) {
            abort(403);
        }

        $updated = IntercomMessage::query()
            ->whereKey($intercomMessage->getKey())
            ->whereNull('acknowledged_at')
            ->update([
                'acknowledged_at' => now(),
                'acknowledged_by_id' => $user->id,
                'acknowledged_by_name' => $user->name,
                'acknowledged_by_role' => IntercomMessage::resolvePrimaryRoleForUser($user),
            ]);

        $intercomMessage->refresh();
        $payload = $intercomMessage->toPayload();

        if ($updated === 1) {
            broadcast(new IntercomMessageAcknowledged($payload))->toOthers();
        }

        return response()->json([
            'message' => $payload,
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Notifications;

use App\Contracts\AppointmentNotificationServiceInterface;
use App\Http\Controllers\Controller;
use App\Http\Requests\Notifications\DestroyPushSubscriptionRequest;
use App\Http\Requests\Notifications\StorePushSubscriptionRequest;
use App\Models\PushSubscription;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Str;

class PatientNotificationController extends Controller
{
    public function __construct(
        private readonly AppointmentNotificationServiceInterface $notificationService,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        return response()->json(
            $this->notificationService->formatForUser($user),
        );
    }

    public function markAsRead(Request $request, string $notification): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var DatabaseNotification $record */
        $record = $user->notifications()
            ->whereKey($notification)
            ->firstOrFail();

        if ($record->read_at === null) {
            $record->markAsRead();
            $record->refresh();
        }

        return response()->json([
            'id' => (string) $record->id,
            'readAt' => $record->read_at?->toIso8601String(),
            'unreadCount' => (int) $user->unreadNotifications()->count(),
        ]);
    }

    public function markAllAsRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $user->unreadNotifications()->update(['read_at' => now()]);

        return response()->json([
            'unreadCount' => 0,
        ]);
    }

    public function storePushSubscription(StorePushSubscriptionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();
        $endpoint = trim((string) $validated['endpoint']);
        $endpointHash = PushSubscription::hashEndpoint($endpoint);

        /** @var array<string, string> $keys */
        $keys = $validated['keys'];

        PushSubscription::query()->updateOrCreate(
            ['endpoint_hash' => $endpointHash],
            [
                'user_id' => $user->id,
                'endpoint' => $endpoint,
                'public_key' => trim((string) $keys['p256dh']),
                'auth_token' => trim((string) $keys['auth']),
                'content_encoding' => (string) ($validated['content_encoding'] ?? 'aes128gcm'),
                'user_agent' => $request->userAgent() !== null
                    ? Str::limit($request->userAgent(), 255, '')
                    : null,
                'last_used_at' => now(),
            ],
        );

        return response()->json([
            'subscribed' => true,
        ]);
    }

    public function destroyPushSubscription(DestroyPushSubscriptionRequest $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $endpoint = trim((string) $request->validated('endpoint'));

        PushSubscription::query()
            ->where('user_id', $user->id)
            ->where('endpoint_hash', PushSubscription::hashEndpoint($endpoint))
            ->delete();

        return response()->json([
            'subscribed' => false,
        ]);
    }
}

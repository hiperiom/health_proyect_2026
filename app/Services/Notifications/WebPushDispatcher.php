<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Contracts\WebPushDispatcherInterface;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\WebPushEndpointValidator;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\Subscription;
use Minishlink\WebPush\WebPush;

class WebPushDispatcher implements WebPushDispatcherInterface
{
    public function sendToUser(User $user, array $payload): int
    {
        $publicKey = trim((string) config('services.webpush.vapid_public_key', ''));
        $privateKey = trim((string) config('services.webpush.vapid_private_key', ''));
        $subject = $this->resolveValidSubject(trim((string) config('services.webpush.vapid_subject', '')));

        if ($publicKey === '' || $privateKey === '') {
            return 0;
        }

        $subscriptions = $user->pushSubscriptions()->get();

        if ($subscriptions->isEmpty()) {
            return 0;
        }

        try {
            $webPush = $this->makeWebPushClient($subject, $publicKey, $privateKey);
            $encodedPayload = json_encode($payload, JSON_THROW_ON_ERROR);
            $queued = 0;

            foreach ($subscriptions as $record) {
                if (! WebPushEndpointValidator::isAllowed((string) $record->endpoint)) {
                    Log::warning('notifications.webpush_endpoint_blocked', [
                        'user_id' => $user->id,
                        'endpoint_hash' => $record->endpoint_hash,
                    ]);

                    continue;
                }

                $subscription = Subscription::create([
                    'endpoint' => $record->endpoint,
                    'publicKey' => $record->public_key,
                    'authToken' => $record->auth_token,
                    'contentEncoding' => $record->content_encoding ?: 'aes128gcm',
                ]);

                $webPush->queueNotification($subscription, $encodedPayload);
                $queued += 1;
            }

            if ($queued === 0) {
                return 0;
            }

            $delivered = 0;

            foreach ($webPush->flush() as $report) {
                $endpoint = $report->getEndpoint();
                $endpointHash = PushSubscription::hashEndpoint($endpoint);

                if ($report->isSuccess()) {
                    $delivered += 1;
                    PushSubscription::query()
                        ->where('user_id', $user->id)
                        ->where('endpoint_hash', $endpointHash)
                        ->update(['last_used_at' => now()]);

                    continue;
                }

                if ($report->isSubscriptionExpired()) {
                    PushSubscription::query()
                        ->where('endpoint_hash', $endpointHash)
                        ->delete();

                    continue;
                }

                Log::warning('notifications.webpush_delivery_failed', [
                    'user_id' => $user->id,
                    'endpoint_hash' => $endpointHash,
                    'reason' => $report->getReason(),
                ]);
            }

            return $delivered;
        } catch (\Throwable $exception) {
            Log::warning('notifications.webpush_dispatch_error', [
                'user_id' => $user->id,
                'message' => $exception->getMessage(),
            ]);

            return 0;
        }
    }

    protected function resolveValidSubject(string $rawSubject): string
    {
        $lower = strtolower($rawSubject);

        if (str_starts_with($lower, 'mailto:') || str_starts_with($lower, 'https://')) {
            return $rawSubject;
        }

        $appUrl = trim((string) config('app.url', ''));

        if (str_starts_with(strtolower($appUrl), 'https://')) {
            return $appUrl;
        }

        return 'mailto:soporte@medicaraguaney.local';
    }

    protected function makeWebPushClient(string $subject, string $publicKey, string $privateKey): WebPush
    {
        return new WebPush(
            auth: [
                'VAPID' => [
                    'subject' => $subject,
                    'publicKey' => $publicKey,
                    'privateKey' => $privateKey,
                ],
            ],
            defaultOptions: [
                'TTL' => 3600,
            ],
            client: new GuzzleClient([
                'timeout' => 5,
                'connect_timeout' => 3,
                'allow_redirects' => false,
            ]),
        );
    }
}

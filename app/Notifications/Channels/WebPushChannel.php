<?php

declare(strict_types=1);

namespace App\Notifications\Channels;

use App\Contracts\WebPushDispatcherInterface;
use App\Models\User;
use Illuminate\Notifications\Notification;

class WebPushChannel
{
    public function __construct(
        private readonly WebPushDispatcherInterface $dispatcher,
    ) {}

    public function send(object $notifiable, Notification $notification): void
    {
        if (! $notifiable instanceof User) {
            return;
        }

        if (! method_exists($notification, 'toWebPush')) {
            return;
        }

        /** @var array<string, mixed> $payload */
        $payload = $notification->toWebPush($notifiable);

        if ($payload === []) {
            return;
        }

        $this->dispatcher->sendToUser($notifiable, $payload);
    }
}

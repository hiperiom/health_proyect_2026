<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Models\User;

interface WebPushDispatcherInterface
{
    /**
     * Send a Web Push payload to all active subscriptions belonging to the user.
     *
     * Returns the number of deliveries accepted by push endpoints.
     *
     * @param  array<string, mixed>  $payload
     */
    public function sendToUser(User $user, array $payload): int;
}

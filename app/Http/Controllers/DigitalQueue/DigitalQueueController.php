<?php

declare(strict_types=1);

namespace App\Http\Controllers\DigitalQueue;

use App\Contracts\AssistanceDashboardServiceInterface;
use App\Contracts\DigitalQueueServiceInterface;
use App\Http\Controllers\Controller;
use App\Models\AppointmentBooking;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DigitalQueueController extends Controller
{
    public function __construct(
        protected DigitalQueueServiceInterface $digitalQueue,
        protected AssistanceDashboardServiceInterface $assistanceDashboard,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewDigitalQueue');

        /** @var User $user */
        $user = $request->user();

        return Inertia::render(
            'digital_queue/Index',
            $this->digitalQueue->getBoardState($user),
        );
    }

    public function state(Request $request): JsonResponse
    {
        Gate::authorize('viewDigitalQueue');

        /** @var User $user */
        $user = $request->user();

        return response()->json(
            $this->digitalQueue->getBoardState($user),
        );
    }

    public function call(Request $request, AppointmentBooking $booking): JsonResponse
    {
        Gate::authorize('viewDigitalQueue');
        Gate::authorize('viewAssistanceDashboard');

        /** @var User $user */
        $user = $request->user();
        $this->assistanceDashboard->callPatient($booking, $user);

        return response()->json(
            $this->digitalQueue->getBoardState($user),
        );
    }

    public function stream(Request $request): StreamedResponse
    {
        Gate::authorize('viewDigitalQueue');

        /** @var User $user */
        $user = $request->user();
        $channel = $this->digitalQueue->resolveStreamChannel($user);

        // Release PHP session lock immediately so parallel requests never stall behind SSE.
        if ($request->hasSession()) {
            $request->session()->save();
        }

        return response()->stream(function () use ($request, $user, $channel): void {
            $emit = static function (string $eventName, array $data): void {
                echo "event: {$eventName}\n";
                echo 'data: '.json_encode($data, JSON_UNESCAPED_UNICODE)."\n\n";

                if (ob_get_level() > 0) {
                    @ob_flush();
                }
                flush();
            };

            echo "retry: 2000\n\n";
            $emit('snapshot', $this->digitalQueue->getBoardState($user));

            if ($request->boolean('once') || app()->runningUnitTests()) {
                return;
            }

            if (! class_exists(\Redis::class)) {
                $emit('heartbeat', ['serverTimestamp' => now()->toIso8601String()]);

                return;
            }

            $redis = new \Redis;
            $startedAt = time();
            $maxDurationSeconds = 15;

            try {
                $host = (string) config('database.redis.default.host', '127.0.0.1');
                $port = (int) config('database.redis.default.port', 6379);
                $password = config('database.redis.default.password');
                $prefix = (string) config('database.redis.options.prefix', '');

                $redis->connect($host, $port, 3.0);

                if (is_string($password) && $password !== '') {
                    $redis->auth($password);
                }

                if ($prefix !== '') {
                    $redis->setOption(\Redis::OPT_PREFIX, $prefix);
                }

                $redis->setOption(\Redis::OPT_READ_TIMEOUT, (string) $maxDurationSeconds);

                $redis->subscribe([$channel], function ($client, string $receivedChannel, string $message) use ($emit, $user, $startedAt, $maxDurationSeconds): void {
                    if (connection_aborted() !== 0) {
                        $client->unsubscribe([$receivedChannel]);

                        return;
                    }

                    $emit('queue-updated', $this->digitalQueue->getBoardState($user));

                    if ((time() - $startedAt) >= $maxDurationSeconds) {
                        $client->unsubscribe([$receivedChannel]);
                    }
                });
            } catch (\Throwable) {
                $emit('heartbeat', ['serverTimestamp' => now()->toIso8601String()]);
            } finally {
                try {
                    $redis->close();
                } catch (\Throwable) {
                    // Already closed
                }
            }
        }, 200, [
            'Content-Type' => 'text/event-stream; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Connection' => 'keep-alive',
            'X-Accel-Buffering' => 'no',
        ]);
    }
}

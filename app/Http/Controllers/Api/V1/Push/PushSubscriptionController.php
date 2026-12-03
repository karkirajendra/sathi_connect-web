<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Push;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Push\StorePushSubscriptionRequest;
use App\Models\Push\PushSubscription;
use App\Services\Push\PushNotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Turn browser push on/off for the current browser; list the member's devices; send a test. */
final class PushSubscriptionController extends Controller
{
    public function __construct(private readonly PushNotificationService $push) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => [
            'enabled' => $this->push->enabled(),
            'public_key' => $this->push->enabled() ? (string) config('services.webpush.public_key') : null,
            'devices' => PushSubscription::query()->where('user_id', $request->user()->id)->latest('updated_at')->get()
                ->map(static fn (PushSubscription $s): array => [
                    'id' => $s->id,
                    'label' => $s->device_label ?? 'Browser',
                    'created_at' => $s->created_at?->toIso8601ZuluString(),
                    'last_used_at' => $s->last_used_at?->toIso8601ZuluString(),
                ])->all(),
        ]]);
    }

    public function store(StorePushSubscriptionRequest $request): JsonResponse
    {
        $this->ensureEnabled();
        $subscription = $this->push->subscribe($request->user(), $request->subscription(), $request->userAgent());

        return response()->json(['data' => ['id' => $subscription->id, 'label' => $subscription->device_label ?? 'Browser']], 201);
    }

    public function destroy(Request $request): JsonResponse
    {
        $validated = $request->validate(['endpoint' => ['required', 'string', 'max:2048']]);

        return response()->json(['data' => ['removed' => $this->push->unsubscribe($request->user(), $validated['endpoint'])]]);
    }

    public function destroyDevice(Request $request, int $device): JsonResponse
    {
        $removed = PushSubscription::query()->where('user_id', $request->user()->id)->whereKey($device)->delete();
        abort_if($removed === 0, 404);

        return response()->json(['data' => ['removed' => true]]);
    }

    public function test(Request $request): JsonResponse
    {
        $this->ensureEnabled();
        $sent = $this->push->deliverTest($request->user());

        return response()->json(['data' => ['sent' => $sent]]);
    }

    private function ensureEnabled(): void
    {
        if (! $this->push->enabled()) {
            throw new ApiException('Browser notifications are not available right now.', 'PUSH_NOT_CONFIGURED', Response::HTTP_SERVICE_UNAVAILABLE);
        }
    }
}

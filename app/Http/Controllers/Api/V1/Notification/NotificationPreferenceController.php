<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Notification;

use App\Http\Controllers\Controller;
use App\Services\Notification\NotificationPreferences;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The member's own notification settings: channel per category and quiet hours. */
final class NotificationPreferenceController extends Controller
{
    public function __construct(private readonly NotificationPreferences $preferences) {}

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->present($this->preferences->for((int) $request->user()->id))]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'channels' => ['required', 'array'],
            'channels.*' => ['required', Rule::in(NotificationPreferences::CHANNELS)],
            'quiet_start' => ['nullable', 'date_format:H:i', 'required_with:quiet_end'],
            'quiet_end' => ['nullable', 'date_format:H:i', 'required_with:quiet_start'],
            'weekly_digest' => ['sometimes', 'boolean'],
        ]);
        $unknown = array_diff(array_keys($data['channels']), array_keys(NotificationPreferences::CATEGORIES));
        abort_if($unknown !== [], 422, 'Unknown notification category.');

        $saved = $this->preferences->save((int) $request->user()->id, $data['channels'], $data['quiet_start'] ?? null, $data['quiet_end'] ?? null, isset($data['weekly_digest']) ? (bool) $data['weekly_digest'] : null);

        return response()->json(['data' => $this->present($saved)]);
    }

    /** @param array<string, mixed> $prefs @return array<string, mixed> */
    private function present(array $prefs): array
    {
        return $prefs + [
            'categories' => array_map(
                static fn (string $key, array $meta): array => ['key' => $key] + $meta,
                array_keys(NotificationPreferences::CATEGORIES),
                NotificationPreferences::CATEGORIES,
            ),
            'timezone' => (string) config('app.display_timezone', 'Asia/Kathmandu'),
        ];
    }
}

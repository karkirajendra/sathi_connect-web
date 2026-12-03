<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Activity;

use App\Http\Controllers\Controller;
use App\Models\Activity\Activity;
use App\Models\Activity\ActivityPhoto;
use App\Models\User\User;
use App\Services\Activity\PhotoService;
use App\Services\User\ProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PhotoController extends Controller
{
    public function __construct(private readonly PhotoService $photos) {}

    public function index(Request $request, Activity $activity): JsonResponse
    {
        $me = $request->user();

        return response()->json(['data' => $this->photos->list($me, $activity)
            ->map(fn (ActivityPhoto $p): array => $this->present($p, $me, $activity))->all()]);
    }

    public function store(Request $request, Activity $activity): JsonResponse
    {
        $data = $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=200,min_height=200,max_width=8000,max_height=8000'],
            'caption' => ['nullable', 'string', 'max:140'],
        ]);
        $photo = $this->photos->upload($request->user(), $activity, $data['photo'], isset($data['caption']) ? trim($data['caption']) : null);

        return response()->json(['data' => $this->present($photo->load('user'), $request->user(), $activity)], 201);
    }

    public function show(Request $request, Activity $activity, ActivityPhoto $photo, string $size): StreamedResponse
    {
        abort_unless((int) $photo->activity_id === (int) $activity->id, 404);

        return $this->photos->stream($request->user(), $photo, $size === 'thumb');
    }

    public function destroy(Request $request, Activity $activity, ActivityPhoto $photo): JsonResponse
    {
        abort_unless((int) $photo->activity_id === (int) $activity->id, 404);
        $this->photos->delete($request->user(), $photo);

        return response()->json(['data' => ['removed' => true]]);
    }

    /** @return array<string, mixed> */
    private function present(ActivityPhoto $p, User $me, Activity $activity): array
    {
        $base = "/api/v1/user/activities/{$activity->id}/photos/{$p->id}";

        return [
            'id' => $p->id,
            'caption' => $p->caption,
            'width' => $p->width,
            'height' => $p->height,
            'thumb_url' => $base.'/thumb',
            'url' => $base.'/full',
            'by' => ['id' => $p->user_id, 'display_name' => trim(($p->user?->first_name ?? '').' '.mb_substr((string) $p->user?->last_name, 0, 1).'.'), 'avatar_url' => ProfileService::avatarUrl($p->user?->image)],
            'can_delete' => (int) $p->user_id === (int) $me->id || $activity->isHostedBy($me),
            'created_at' => $p->created_at?->toIso8601ZuluString(),
        ];
    }
}

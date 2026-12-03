<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Activity;

use App\Http\Controllers\Controller;
use App\Models\Activity\Activity;
use App\Models\Activity\Poll;
use App\Services\Activity\PollService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PollController extends Controller
{
    public function __construct(private readonly PollService $polls) {}

    public function index(Request $request, Activity $activity): JsonResponse
    {
        return response()->json(['data' => $this->polls->list($request->user(), $activity)]);
    }

    public function store(Request $request, Activity $activity): JsonResponse
    {
        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:150'],
            'multiple' => ['sometimes', 'boolean'],
            'options' => ['required', 'array', 'min:2', 'max:6'],
            'options.*.label' => ['required', 'string', 'min:1', 'max:80', 'distinct'],
            'options.*.starts_at' => ['nullable', 'date', 'after:now', 'before:+1 year'],
        ]);
        $this->polls->create($request->user(), $activity, trim($data['question']), $data['options'], (bool) ($data['multiple'] ?? true));

        return response()->json(['data' => $this->polls->list($request->user(), $activity)], 201);
    }

    public function vote(Request $request, Activity $activity, Poll $poll): JsonResponse
    {
        abort_unless((int) $poll->activity_id === (int) $activity->id, 404);
        $data = $request->validate(['option_ids' => ['present', 'array', 'max:6'], 'option_ids.*' => ['integer']]);
        $this->polls->vote($request->user(), $poll, $data['option_ids']);

        return response()->json(['data' => $this->polls->list($request->user(), $activity)]);
    }

    public function close(Request $request, Activity $activity, Poll $poll): JsonResponse
    {
        abort_unless((int) $poll->activity_id === (int) $activity->id, 404);
        $this->polls->close($request->user(), $poll);

        return response()->json(['data' => $this->polls->list($request->user(), $activity)]);
    }
}

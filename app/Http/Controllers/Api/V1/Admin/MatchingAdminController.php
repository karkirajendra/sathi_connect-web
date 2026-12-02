<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\Matching\MatchingMode;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\MatchingSettingRequest;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Models\Matching\MatchingSetting;
use App\Services\Matching\MatchingConfigService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class MatchingAdminController extends Controller
{
    public function __construct(private readonly MatchingConfigService $configs) {}

    public function index(Request $request): JsonResponse
    {
        $mode = $request->validate(['mode' => ['nullable', 'in:friend,local,trip,ride']])['mode'] ?? null;

        return response()->json(['data' => MatchingSetting::query()->when($mode, fn ($q, $m) => $q->where('mode', $m))
            ->orderBy('mode')->orderByDesc('version')->get()->map(fn ($s) => V::matching($s))->values()]);
    }

    public function show(MatchingSetting $setting): JsonResponse
    {
        return response()->json(['data' => V::matching($setting)]);
    }

    public function store(MatchingSettingRequest $request): JsonResponse
    {
        $setting = $this->configs->createVersion(MatchingMode::from($request->validated('mode')),
            array_map('floatval', $request->validated('weights')), $request->validated('thresholds') ?? [], $request->user());

        return response()->json(['data' => V::matching($setting)], 201);
    }

    public function activate(Request $request, MatchingSetting $setting): JsonResponse
    {
        return response()->json(['data' => V::matching($this->configs->activate($setting, $request->user()))]);
    }
}

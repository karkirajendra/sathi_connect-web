<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\UpdateSiteSettingRequest;
use App\Models\Cms\SiteSetting;
use App\Services\Cms\SiteSettingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Admin site settings (`settings.manage`). */
final class SiteSettingAdminController extends Controller
{
    public function __construct(private readonly SiteSettingService $settings) {}

    public function show(): JsonResponse
    {
        return response()->json(['data' => SiteSettingService::forAdmin($this->settings->current())]);
    }

    public function update(UpdateSiteSettingRequest $request): JsonResponse
    {
        return response()->json(['data' => SiteSettingService::forAdmin($this->settings->update($request->user(), $request->changes()))]);
    }

    public function uploadImage(Request $request, string $slot): JsonResponse
    {
        $request->validate(['image' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048']]);
        abort_unless(array_key_exists($slot, SiteSetting::IMAGES), 404);

        return response()->json(['data' => SiteSettingService::forAdmin($this->settings->replaceImage($request->user(), $slot, $request->file('image')))]);
    }

    public function removeImage(Request $request, string $slot): JsonResponse
    {
        validator(['slot' => $slot], ['slot' => [Rule::in(array_keys(SiteSetting::IMAGES))]])->validate();

        return response()->json(['data' => SiteSettingService::forAdmin($this->settings->removeImage($request->user(), $slot))]);
    }
}

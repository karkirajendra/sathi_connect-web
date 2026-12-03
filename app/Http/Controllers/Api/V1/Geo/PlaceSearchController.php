<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Geo;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Services\Cms\SiteSettingService;
use App\Services\Geo\PlaceSearchService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET …/geo/places?q= — map search box (members and staff). Members can use
 * it only while place search is switched on in site settings; staff always
 * can, because they position catalog meeting points.
 */
final class PlaceSearchController extends Controller
{
    public function __construct(
        private readonly PlaceSearchService $places,
        private readonly SiteSettingService $settings,
    ) {}

    public function member(Request $request): JsonResponse
    {
        if (($this->settings->publicView()['map']['place_search_enabled'] ?? true) !== true) {
            throw ApiException::forbidden('Place search is switched off.', 'PLACE_SEARCH_DISABLED');
        }

        return $this->respond($request);
    }

    public function staff(Request $request): JsonResponse
    {
        return $this->respond($request);
    }

    private function respond(Request $request): JsonResponse
    {
        $q = $request->validate(['q' => ['required', 'string', 'min:2', 'max:100']])['q'];
        $center = $this->settings->publicView()['map']['center'] ?? null;
        $result = $this->places->search($q, is_array($center) && count($center) === 2 ? [(float) $center[0], (float) $center[1]] : null);

        return response()->json(['data' => $result['items'], 'meta' => ['available' => $result['available']]])
            ->header('Cache-Control', 'private, max-age=300');
    }
}

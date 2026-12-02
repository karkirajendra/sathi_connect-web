<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Http\Requests\Public\LocationSearchRequest;
use App\Http\Resources\Catalog\CategoryResource;
use App\Http\Resources\Catalog\InterestResource;
use App\Http\Resources\Catalog\LocationResource;
use App\Services\Catalog\CatalogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** /api/v1/public — no authentication (blueprint §14.1). */
final class CatalogController extends Controller
{
    public function __construct(private readonly CatalogService $catalog) {}

    public function categories(): AnonymousResourceCollection
    {
        return CategoryResource::collection($this->catalog->activeCategories());
    }

    public function interests(): AnonymousResourceCollection
    {
        return InterestResource::collection($this->catalog->activeInterests());
    }

    public function locations(LocationSearchRequest $request): AnonymousResourceCollection
    {
        return LocationResource::collection($this->catalog->searchLocations($request->toDto()));
    }

    public function platform(): JsonResponse
    {
        return response()->json(['data' => $this->catalog->platformSummary()]);
    }
}

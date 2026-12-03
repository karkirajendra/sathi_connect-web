<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CatalogRequest;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Services\Admin\CatalogAdminService;
use App\Support\Http\Pagination;
use App\Support\Http\Sorting;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** /catalog/{categories|interests|locations} — no DELETE: archive/restore only. */
final class CatalogAdminController extends Controller
{
    public function __construct(private readonly CatalogAdminService $catalogs) {}

    public function index(Request $request, string $catalog): JsonResponse
    {
        $f = $request->validate(['q' => ['nullable', 'string', 'max:80'], 'active' => ['nullable', 'boolean'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX]] + Sorting::rules(CatalogAdminService::SORTS));

        return response()->json(V::page($this->catalogs->list($this->model($catalog), $f['q'] ?? null,
            isset($f['active']) ? (bool) $f['active'] : null, Pagination::perPage($request), $f), fn ($row) => V::catalog($row)));
    }

    public function store(CatalogRequest $request, string $catalog): JsonResponse
    {
        return response()->json(['data' => V::catalog($this->catalogs->create($request->user(), $this->model($catalog), $request->validated()))], 201);
    }

    public function update(CatalogRequest $request, string $catalog, int $id): JsonResponse
    {
        return response()->json(['data' => V::catalog($this->catalogs->update($request->user(), $this->find($catalog, $id), $request->validated()))]);
    }

    public function archive(Request $request, string $catalog, int $id): JsonResponse
    {
        return response()->json(['data' => V::catalog($this->catalogs->setActive($request->user(), $this->find($catalog, $id), false))]);
    }

    public function restore(Request $request, string $catalog, int $id): JsonResponse
    {
        return response()->json(['data' => V::catalog($this->catalogs->setActive($request->user(), $this->find($catalog, $id), true))]);
    }

    /** @return class-string<Model> */
    private function model(string $catalog): string
    {
        return CatalogAdminService::catalogs()[$catalog] ?? abort(404);
    }

    private function find(string $catalog, int $id): Model
    {
        return $this->model($catalog)::query()->findOrFail($id);
    }
}

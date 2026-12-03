<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\CmsContentRequest;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Http\Resources\Cms\CmsContentView;
use App\Models\Cms\CmsContent;
use App\Services\Cms\CmsContentService;
use App\Support\Cms\CmsModule;
use App\Support\Http\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Generic CMS CRUD (`cms.manage`): /admin/cms/{module} for every CmsModule case. */
final class CmsContentAdminController extends Controller
{
    public function __construct(private readonly CmsContentService $content) {}

    public function index(Request $request, string $module): JsonResponse
    {
        $m = CmsModule::from($module);
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:80'],
            'sort' => ['nullable', Rule::in($m->sorts())],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ] + $m->filters());

        $page = $this->content->paginate($m, $filters, Pagination::perPage($request));

        return response()->json(V::page($page, fn (CmsContent $c) => CmsContentView::admin($m, $c)));
    }

    public function show(string $module, int $id): JsonResponse
    {
        $m = CmsModule::from($module);

        return response()->json(['data' => CmsContentView::admin($m, $this->content->find($m, $id))]);
    }

    public function store(CmsContentRequest $request): JsonResponse
    {
        $data = $request->toData();

        return response()->json(['data' => CmsContentView::admin($data->module, $this->content->create($request->user(), $data))], 201);
    }

    /** Full replacement; sent as POST with multipart so an image can be attached. */
    public function update(CmsContentRequest $request, string $module, int $id): JsonResponse
    {
        $data = $request->toData();

        return response()->json(['data' => CmsContentView::admin($data->module, $this->content->update($request->user(), $id, $data))]);
    }

    public function destroy(Request $request, string $module, int $id): JsonResponse
    {
        $this->content->delete($request->user(), CmsModule::from($module), $id);

        return response()->json(null, 204);
    }
}

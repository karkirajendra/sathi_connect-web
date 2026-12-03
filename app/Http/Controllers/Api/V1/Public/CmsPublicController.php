<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Public;

use App\Enums\Cms\CategoryScope;
use App\Enums\Cms\PostType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\SubmitEnquiryRequest;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Http\Resources\Cms\CmsContentView;
use App\Models\Cms\Notice;
use App\Models\Cms\Post;
use App\Services\Cms\CmsPublicService;
use App\Services\Cms\EnquiryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Public website content (/api/v1/public/cms). Audience is decided server-side from the session. */
final class CmsPublicController extends Controller
{
    public function __construct(private readonly CmsPublicService $cms) {}

    public function home(): JsonResponse
    {
        return response()->json(['data' => $this->cms->home()]);
    }

    public function page(string $slug): JsonResponse
    {
        return response()->json(['data' => $this->cms->page($slug)]);
    }

    public function posts(Request $request, string $type): JsonResponse
    {
        $filters = $request->validate([
            'category' => ['nullable', 'string', 'max:120'],
            'q' => ['nullable', 'string', 'max:80'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:24'],
        ]);
        $page = $this->cms->posts(PostType::from($type), $filters['category'] ?? null, $filters['q'] ?? null, (int) ($filters['per_page'] ?? 9));

        return response()->json(V::page($page, fn (Post $p) => CmsContentView::postSummary($p)));
    }

    public function post(string $type, string $slug): JsonResponse
    {
        return response()->json(['data' => $this->cms->post(PostType::from($type), $slug)]);
    }

    public function blogCategories(): JsonResponse
    {
        return response()->json(['data' => $this->cms->categories(CategoryScope::Blog)]);
    }

    public function gallery(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => ['nullable', 'integer', 'min:1', 'max:500'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:48']]);

        return response()->json($this->cms->gallery((int) ($data['page'] ?? 1), (int) ($data['per_page'] ?? 24)));
    }

    public function faqs(): JsonResponse
    {
        return response()->json(['data' => $this->cms->faqs()]);
    }

    public function notices(Request $request): JsonResponse
    {
        $request->validate(['per_page' => ['nullable', 'integer', 'min:1', 'max:24']]);
        $page = $this->cms->notices($request->user() !== null, (int) $request->integer('per_page', 10));

        return response()->json(V::page($page, fn (Notice $n) => CmsContentView::notice($n, false)));
    }

    public function notice(Request $request, string $slug): JsonResponse
    {
        return response()->json(['data' => $this->cms->notice($request->user() !== null, $slug)]);
    }

    public function popups(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->cms->popups($request->user() !== null)]);
    }

    public function enquire(SubmitEnquiryRequest $request, EnquiryService $enquiries): JsonResponse
    {
        $enquiries->submit($request->payload(), $request->user());

        return response()->json(['data' => ['received' => true]], 201);
    }
}

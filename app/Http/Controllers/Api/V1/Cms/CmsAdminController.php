<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Cms;

use App\Enums\Cms\EnquiryStatus;
use App\Enums\Cms\MenuLocation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Cms\UpdateMenuRequest;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Models\Cms\Enquiry;
use App\Models\Cms\Media;
use App\Models\Cms\Menu;
use App\Services\Cms\EnquiryService;
use App\Services\Cms\MediaLibraryService;
use App\Services\Cms\MenuService;
use App\Support\Http\Pagination;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Menus, media library and contact enquiries (`cms.manage`). */
final class CmsAdminController extends Controller
{
    public function __construct(
        private readonly MenuService $menus,
        private readonly MediaLibraryService $media,
        private readonly EnquiryService $enquiries,
    ) {}

    public function menus(): JsonResponse
    {
        return response()->json(['data' => array_map(fn (Menu $m) => MenuService::present($m), $this->menus->all())]);
    }

    public function updateMenu(UpdateMenuRequest $request, string $location): JsonResponse
    {
        $menu = $this->menus->update($request->user(), MenuLocation::from($location), $request->validated());

        return response()->json(['data' => MenuService::present($menu)]);
    }

    public function media(Request $request): JsonResponse
    {
        $filters = $request->validate($this->listRules(MediaLibraryService::SORTS));

        return response()->json(V::page($this->media->paginate($filters, Pagination::perPage($request)), fn (Media $m) => MediaLibraryService::present($m)));
    }

    public function uploadMedia(Request $request): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:8192', 'dimensions:max_width=10000,max_height=10000'],
            'title' => ['nullable', 'string', 'max:160'],
            'alt_text' => ['nullable', 'string', 'max:200'],
        ]);

        return response()->json(['data' => MediaLibraryService::present($this->media->upload($request->user(), $request->file('file'), $request->input('title'), $request->input('alt_text')))], 201);
    }

    public function updateMedia(Request $request, int $media): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:160'],
            'alt_text' => ['nullable', 'string', 'max:200'],
            'in_gallery' => ['sometimes', 'boolean'],
            'gallery_position' => ['sometimes', 'integer', 'min:0', 'max:9999'],
        ]);

        return response()->json(['data' => MediaLibraryService::present($this->media->update(
            $request->user(), $media, $data['title'], $data['alt_text'] ?? null,
            isset($data['in_gallery']) ? (bool) $data['in_gallery'] : null,
            isset($data['gallery_position']) ? (int) $data['gallery_position'] : null,
        ))]);
    }

    public function deleteMedia(Request $request, int $media): JsonResponse
    {
        $this->media->delete($request->user(), $media);

        return response()->json(null, 204);
    }

    public function enquiries(Request $request): JsonResponse
    {
        $filters = $request->validate($this->listRules(EnquiryService::SORTS) + ['status' => ['nullable', Rule::enum(EnquiryStatus::class)]]);
        $page = $this->enquiries->paginate($filters, Pagination::perPage($request));

        return response()->json(V::page($page, fn (Enquiry $e) => EnquiryService::present($e)) + ['unread' => $this->enquiries->unreadCount()]);
    }

    public function enquiry(Request $request, int $enquiry): JsonResponse
    {
        return response()->json(['data' => EnquiryService::present($this->enquiries->open($request->user(), $enquiry), true)]);
    }

    public function replyEnquiry(Request $request, int $enquiry): JsonResponse
    {
        $data = $request->validate(['message' => ['required', 'string', 'min:5', 'max:5000']]);

        return response()->json(['data' => EnquiryService::present($this->enquiries->reply($request->user(), $enquiry, trim($data['message'])), true)]);
    }

    public function enquiryStatus(Request $request, int $enquiry): JsonResponse
    {
        $data = $request->validate(['status' => ['required', Rule::enum(EnquiryStatus::class)->only([EnquiryStatus::Read, EnquiryStatus::Archived])]]);

        return response()->json(['data' => EnquiryService::present($this->enquiries->setStatus($request->user(), $enquiry, EnquiryStatus::from($data['status'])), true)]);
    }

    public function deleteEnquiry(Request $request, int $enquiry): JsonResponse
    {
        $this->enquiries->delete($request->user(), $enquiry);

        return response()->json(null, 204);
    }

    /**
     * @param  list<string>  $sorts
     * @return array<string, mixed>
     */
    private function listRules(array $sorts): array
    {
        return [
            'q' => ['nullable', 'string', 'max:80'],
            'sort' => ['nullable', Rule::in($sorts)],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.Pagination::MAX],
        ];
    }
}

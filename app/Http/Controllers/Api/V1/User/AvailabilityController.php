<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\ReplaceAvailabilityRequest;
use App\Http\Resources\User\AvailabilityResource;
use App\Services\User\AvailabilityService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class AvailabilityController extends Controller
{
    public function __construct(private readonly AvailabilityService $availability) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return AvailabilityResource::collection($this->availability->upcoming($request->user()));
    }

    public function replace(ReplaceAvailabilityRequest $request): AnonymousResourceCollection
    {
        return AvailabilityResource::collection($this->availability->replace($request->user(), $request->toDto()));
    }
}

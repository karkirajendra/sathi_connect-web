<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\User;

use App\Http\Controllers\Controller;
use App\Services\Auth\ImpersonationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** "Exit staff view" from the banner. */
final class ImpersonationController extends Controller
{
    public function exit(Request $request, ImpersonationService $impersonation): JsonResponse
    {
        $impersonation->end($request->user(), 'exit');

        return response()->json(['data' => ['ended' => true]]);
    }
}

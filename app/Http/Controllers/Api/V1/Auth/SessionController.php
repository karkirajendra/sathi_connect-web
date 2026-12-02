<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\IdentityResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class SessionController extends Controller
{
    /** GET auth/me — own identity (+ effective permissions for admins). */
    public function me(Request $request): JsonResource
    {
        return IdentityResource::for($request->user());
    }
}

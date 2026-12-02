<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `admin.permission:a,b`: the authenticated ADMIN must hold every listed
 * permission. A public user can never satisfy it (identity class check).
 */
final class EnsureAdminPermission
{
    public function handle(Request $request, Closure $next, string ...$permissions): Response
    {
        $admin = $request->user();

        if (! $admin instanceof AdminUser) {
            throw ApiException::forbidden();
        }

        foreach ($permissions as $permission) {
            if (! $admin->hasPermission($permission)) {
                throw ApiException::forbidden();
            }
        }

        return $next($request);
    }
}

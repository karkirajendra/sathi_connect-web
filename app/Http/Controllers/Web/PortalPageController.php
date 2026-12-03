<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Renders a public/user-portal Inertia page shell. Pages load their data from
 * the JSON API (`/api/v1/public`, `/api/v1/user`), so every authorization,
 * validation and visibility rule stays in one place: the API services.
 *
 * The route supplies `component` via ->defaults(); numeric route parameters
 * (already constrained with whereNumber) are passed through as integer props.
 */
final class PortalPageController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $route = $request->route();
        $props = [];

        foreach ($route->parameters() as $name => $value) {
            if ($name !== 'component' && is_numeric($value)) {
                $props[$name] = (int) $value;
            }
        }

        return Inertia::render((string) $route->defaults['component'], $props);
    }
}

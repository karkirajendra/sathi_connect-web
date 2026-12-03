<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Response;

/**
 * Serves the admin SPA shell (sathi_connect-admin/dist, symlinked at
 * public/admin-spa) for UI paths on the ADMIN host only, so the SPA and
 * /api/v1/admin share one origin and authenticate with the session cookie.
 * The shell holds no data; every API call is authorised server-side.
 */
final class AdminSpaController extends Controller
{
    public function __invoke(): Response
    {
        $index = public_path('admin-spa/index.html');

        if (! is_file($index)) {
            return response('The admin interface has not been built yet. Run `npm run build` in sathi_connect-admin.', 503)
                ->header('Content-Type', 'text/plain; charset=UTF-8');
        }

        return response((string) file_get_contents($index), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store, private',
            'Content-Security-Policy' => "default-src 'self'; img-src 'self' data: ".$this->tileSources()."; style-src 'self' 'unsafe-inline'; font-src 'self' data:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'",
        ]);
    }

    /** Allowlisted map tile hosts (config sathi.maps.tile_hosts) for the location map picker. */
    private function tileSources(): string
    {
        return implode(' ', array_map(static fn (string $h): string => 'https://'.preg_replace('/[^a-z0-9.\-]/i', '', $h), (array) config('sathi.maps.tile_hosts')));
    }
}

<?php

declare(strict_types=1);

/*
 * SathiConnect security/runtime settings (blueprint §12, §12.4).
 * Initial values are configurable starting points, not tuned limits.
 */
return [
    'portals' => [
        'user' => [
            'url' => env('APP_URL', 'http://sathiconnect.local'),
            'session_cookie' => env('USER_SESSION_COOKIE', 'sathiconnect_session'),
            'idle_timeout_minutes' => 120,
            'absolute_timeout_minutes' => null,
        ],
        'admin' => [
            'url' => env('ADMIN_URL', 'http://portal.sathiconnect.local'),
            'session_cookie' => env('ADMIN_SESSION_COOKIE', 'sathiconnect_admin_session'),
            'idle_timeout_minutes' => 20,
            'absolute_timeout_minutes' => 480,
        ],
    ],

    'auth' => [
        // "Recent" password / MFA confirmation window for sensitive operations.
        'reauth_seconds' => 900,
        'pending_mfa_ttl_seconds' => 300,
        'pending_mfa_max_attempts' => 5,
        'mfa_enrollment_ttl_seconds' => 600,
        'mfa_window' => 1, // ±1 TOTP period of clock skew
        'recovery_code_count' => 8,
        'password_min_length' => 12,
        'last_seen_write_interval_seconds' => 300,
        'email_verification_ttl_minutes' => 60,
    ],

    'rate_limits' => [
        'login_per_minute' => 5,
        'mfa_per_minute' => 5,
        'register_per_hour' => 10,
        'password_reset_per_15_minutes' => 3,
        'verification_per_15_minutes' => 3,
        'sensitive_per_minute' => 10,
        'discovery_per_minute' => 60,
        'requests_per_minute' => 10,
        'messages_per_minute' => 30,
    ],

    /*
     * Maps (OpenStreetMap + Leaflet). Admins may change the tile URL in site
     * settings, but only to a host listed here; the same hosts are allowed in
     * the admin SPA's CSP img-src. Use a tile provider whose usage policy
     * fits your traffic (OSM's public tiles are for light use only).
     */
    'maps' => [
        'tile_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('MAP_TILE_HOSTS', 'tile.openstreetmap.org'))))),
    ],
];

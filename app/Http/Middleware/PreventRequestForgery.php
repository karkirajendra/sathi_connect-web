<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Illuminate\Foundation\Http\Middleware\PreventRequestForgery as BasePreventRequestForgery;

/**
 * Laravel 13 request-forgery protection: a state-changing request passes when
 * the CSRF token matches OR the browser reports `Sec-Fetch-Site: same-origin`.
 *
 * `allowSameSite` stays OFF: portal.sathiconnect.local and
 * admin.sathiconnect.local are the same *site* but different *origins*, so a
 * page on one portal must not be able to forge requests to the other.
 *
 * Tests may opt IN to enforcement (`sathi.testing.enforce_csrf`) to prove
 * forged requests fail; the framework otherwise skips this during tests.
 */
final class PreventRequestForgery extends BasePreventRequestForgery
{
    protected function runningUnitTests()
    {
        return parent::runningUnitTests() && ! config('sathi.testing.enforce_csrf', false);
    }
}

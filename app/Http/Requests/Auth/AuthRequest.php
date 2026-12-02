<?php

declare(strict_types=1);

namespace App\Http\Requests\Auth;

use App\Enums\Auth\Portal;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for auth requests: access is decided by route middleware and services
 * (pending/authenticated state), so authorize() is true. Emails are trimmed
 * and lower-cased BEFORE validation so uniqueness checks match persistence.
 */
abstract class AuthRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['email', 'username'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => mb_strtolower(trim($this->input($field)))]);
            }
        }
    }

    protected function portal(): Portal
    {
        return Portal::fromRequest($this);
    }

    /** Table of the identity this portal authenticates (users / admin_users). */
    protected function identityTable(): string
    {
        return (new ($this->portal()->model()))->getTable();
    }
}

<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Expected business/state failure with a stable machine code, rendered as
 * {"message","code","errors"?} (blueprint §13). Messages must be safe to show.
 */
class ApiException extends RuntimeException
{
    /** @param array<string, list<string>> $errors */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = Response::HTTP_UNPROCESSABLE_ENTITY,
        public readonly array $errors = [],
    ) {
        parent::__construct($message);
    }

    /**
     * Non-API pages (e-mail link routes) get a plain response with the right
     * status instead of a generic 500. API responses are rendered by
     * App\Support\Http\ApiExceptionRenderer.
     */
    public function render(Request $request): ?Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            return null;
        }

        return response($this->getMessage(), $this->status, ['Content-Type' => 'text/plain; charset=UTF-8']);
    }

    /** Generic credential failure: never reveals whether the account exists. */
    public static function authFailed(): self
    {
        return new self('These credentials do not match our records.', 'AUTH_FAILED', Response::HTTP_UNPROCESSABLE_ENTITY, [
            'email' => ['These credentials do not match our records.'],
        ]);
    }

    public static function unauthenticated(string $code = 'UNAUTHENTICATED', string $message = 'Unauthenticated.'): self
    {
        return new self($message, $code, Response::HTTP_UNAUTHORIZED);
    }

    public static function forbidden(string $message = 'This action is unauthorized.', string $code = 'FORBIDDEN'): self
    {
        return new self($message, $code, Response::HTTP_FORBIDDEN);
    }

    public static function conflict(string $message, string $code = 'CONFLICT'): self
    {
        return new self($message, $code, Response::HTTP_CONFLICT);
    }

    /** @param array<string, list<string>> $errors */
    public static function invalid(string $field, string $message, string $code = 'VALIDATION_ERROR'): self
    {
        return new self($message, $code, Response::HTTP_UNPROCESSABLE_ENTITY, [$field => [$message]]);
    }

    public static function reauthRequired(string $what): self
    {
        return new self("Recent {$what} confirmation is required.", 'REAUTH_REQUIRED', Response::HTTP_FORBIDDEN);
    }
}

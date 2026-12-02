<?php

declare(strict_types=1);

namespace App\Support\Http;

use App\Exceptions\ApiException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Uniform JSON error envelope for /api/* (blueprint §13):
 * {"message", "code", "errors"?, "request_id"?}. 5xx responses never leak
 * exception details, whatever APP_DEBUG says.
 */
final class ApiExceptionRenderer
{
    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        [$status, $code, $message, $errors] = match (true) {
            $e instanceof ApiException => [$e->status, $e->errorCode, $e->getMessage(), $e->errors],
            $e instanceof ValidationException => [422, 'VALIDATION_ERROR', 'Validation failed.', $e->errors()],
            $e instanceof AuthenticationException => [401, 'UNAUTHENTICATED', 'Unauthenticated.', []],
            $e instanceof AuthorizationException, $e instanceof AccessDeniedHttpException => [403, 'FORBIDDEN', 'This action is unauthorized.', []],
            $e instanceof ModelNotFoundException, $e instanceof NotFoundHttpException => [404, 'NOT_FOUND', 'Resource not found.', []],
            $e instanceof TokenMismatchException, $e->getPrevious() instanceof TokenMismatchException,
            $e instanceof HttpExceptionInterface && $e->getStatusCode() === 419 => [419, 'CSRF_TOKEN_MISMATCH', 'Session expired. Refresh and try again.', []],
            $e instanceof ThrottleRequestsException => [429, 'TOO_MANY_REQUESTS', 'Too many attempts. Try again later.', []],
            $e instanceof HttpExceptionInterface && $e->getStatusCode() < 500 => [$e->getStatusCode(), 'HTTP_'.$e->getStatusCode(), $e->getMessage() ?: 'Request failed.', []],
            default => [500, 'SERVER_ERROR', 'Something went wrong.', []],
        };

        $body = ['message' => $message, 'code' => $code];
        if ($errors !== []) {
            $body['errors'] = $errors;
        }
        if ($status >= 500 && $request->attributes->has(RequestId::ATTRIBUTE)) {
            $body['request_id'] = $request->attributes->get(RequestId::ATTRIBUTE);
        }

        $headers = $e instanceof HttpExceptionInterface ? $e->getHeaders() : [];

        return new JsonResponse($body, $status, $headers);
    }
}

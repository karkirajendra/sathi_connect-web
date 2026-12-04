<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Models\User\User;
use App\Services\Admin\MemberAccountService;
use App\Services\User\AccountClosureService;
use App\Support\Auth\PasswordRules;
use App\Support\Validation\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Staff add, edit and close member accounts (permission `users.manage`).
 * Same field rules as self sign-up; every call needs a reason and is audited.
 */
final class MemberAccountController extends Controller
{
    public function store(Request $request, MemberAccountService $accounts): JsonResponse
    {
        $data = $request->validate($this->rules(null) + [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'generate' => ['required', 'boolean'],
            'password' => $request->boolean('generate') ? ['prohibited'] : PasswordRules::new(),
        ]);

        [$user, $generated] = $accounts->create(
            $request->user(), $this->fields($data), $data['generate'] ? null : $data['password'], trim($data['reason']),
        );

        return response()->json(['data' => V::user($user) + ['emailed_to' => $user->email, 'generated' => $generated]], 201);
    }

    public function update(Request $request, User $user, MemberAccountService $accounts): JsonResponse
    {
        $data = $request->validate($this->rules($user) + ['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $user = $accounts->update($request->user(), $user, $this->fields($data), trim($data['reason']));

        return response()->json(['data' => V::user($user)]);
    }

    public function destroy(Request $request, User $user, AccountClosureService $closure): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:3', 'max:500']]);
        $closure->closeByStaff($request->user(), $user, trim($data['reason']));

        return response()->json(['data' => V::user($user->refresh())]);
    }

    /** @return array<string, mixed> */
    private function rules(?User $user): array
    {
        return [
            'first_name' => ['required', 'string', 'max:80'],
            'middle_name' => ['nullable', 'string', 'max:80'],
            'last_name' => ['required', 'string', 'max:80'],
            'username' => ['required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9_.]+$/', Rule::unique('users', 'username')->ignore($user?->id)],
            'email' => ['required', 'string', 'email:rfc', 'max:254', Rule::unique('users', 'email')->ignore($user?->id)],
            'mobile' => PhoneNumber::rules(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{first_name: string, middle_name: ?string, last_name: string, username: string, email: string, mobile: string}
     */
    private function fields(array $data): array
    {
        return [
            'first_name' => trim((string) $data['first_name']),
            'middle_name' => filled($data['middle_name'] ?? null) ? trim((string) $data['middle_name']) : null,
            'last_name' => trim((string) $data['last_name']),
            'username' => (string) $data['username'],
            'email' => mb_strtolower(trim((string) $data['email'])),
            'mobile' => (string) PhoneNumber::normalize((string) $data['mobile']),
        ];
    }
}

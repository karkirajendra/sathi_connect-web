<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\User\AvatarRequest;
use App\Http\Resources\Admin\AdminViewResources as V;
use App\Support\Media\AvatarProcessor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Own staff profile: safe identity fields only — never status, roles or credentials. */
final class ProfileController extends Controller
{
    private const string DIR = 'admin-avatars';

    public function __construct(private readonly AvatarProcessor $avatars) {}

    public function show(Request $request): JsonResponse
    {
        return $this->present($request);
    }

    public function update(Request $request): JsonResponse
    {
        $admin = $request->user();
        $request->merge(array_filter(['username' => is_string($request->input('username')) ? mb_strtolower(trim($request->input('username'))) : null]));
        $fields = $request->validate([
            'first_name' => ['sometimes', 'required', 'string', 'max:80'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'last_name' => ['sometimes', 'required', 'string', 'max:80'],
            'username' => ['sometimes', 'required', 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9_.]+$/', Rule::unique('admin_users', 'username')->ignore($admin->id)],
            'mobile' => ['sometimes', 'nullable', 'string', 'max:32'],
        ]);
        $admin->forceFill($fields)->save();

        return $this->present($request);
    }

    public function storeAvatar(AvatarRequest $request): JsonResponse
    {
        $admin = $request->user();
        $old = $admin->image;
        $admin->forceFill(['image' => $this->avatars->store($request->avatar(), self::DIR)])->save();
        $this->avatars->delete($old, self::DIR);

        return $this->present($request);
    }

    public function destroyAvatar(Request $request): JsonResponse
    {
        $admin = $request->user();
        $old = $admin->image;
        $admin->forceFill(['image' => null])->save();
        $this->avatars->delete($old, self::DIR);

        return $this->present($request);
    }

    private function present(Request $request): JsonResponse
    {
        $admin = $request->user()->refresh()->load('roles');

        return response()->json(['data' => V::staff($admin) + ['avatar_url' => AvatarProcessor::url($admin->image), 'permissions' => $admin->permissionNames()]]);
    }
}

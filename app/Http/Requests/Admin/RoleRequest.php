<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RoleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $req = $this->isMethod('post') ? 'required' : 'sometimes';

        return [
            'name' => [$req, 'string', 'min:3', 'max:80', 'regex:/^[a-z0-9_]+$/', Rule::unique('admin_roles', 'name')->ignore($this->route('role')?->id)],
            'description' => ['sometimes', 'nullable', 'string', 'max:255'],
            'permission_ids' => [$req, 'array'],
            'permission_ids.*' => ['integer', 'distinct'],
        ];
    }
}

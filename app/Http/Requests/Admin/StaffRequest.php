<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Provision (POST, with roles) or edit safe staff fields (PATCH). No credentials, status or roles on PATCH. */
final class StaffRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        foreach (['email', 'username'] as $f) {
            if (is_string($this->input($f))) {
                $this->merge([$f => mb_strtolower(trim($this->input($f)))]);
            }
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $creating = $this->isMethod('post');
        $req = $creating ? 'required' : 'sometimes';
        $ignore = $creating ? null : $this->route('admin')?->id;

        return array_filter([
            'email' => $creating ? ['required', 'email:rfc', 'max:254', Rule::unique('admin_users', 'email')] : null,
            'first_name' => [$req, 'string', 'max:80'],
            'middle_name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'last_name' => [$req, 'string', 'max:80'],
            'username' => [$req, 'string', 'min:3', 'max:50', 'regex:/^[a-z0-9_.]+$/', Rule::unique('admin_users', 'username')->ignore($ignore)],
            'mobile' => ['sometimes', 'nullable', 'string', 'max:32'],
            'role_ids' => $creating ? ['required', 'array', 'min:1'] : null,
            'role_ids.*' => $creating ? ['integer', 'distinct'] : null,
        ]);
    }

    /** @return array<string, mixed> */
    public function fields(): array
    {
        return collect($this->validated())->except('role_ids')->all();
    }
}

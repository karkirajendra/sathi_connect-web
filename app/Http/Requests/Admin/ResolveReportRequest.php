<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** `reason` is internal (audit); `outcome` is the safe summary shown to the reporter. */
final class ResolveReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'outcome' => ['required', 'string', 'min:3', 'max:300'],
        ];
    }
}

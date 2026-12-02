<?php

declare(strict_types=1);

namespace App\Http\Resources\Safety;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** Reporter's own view: status and a safe outcome only — no staff notes or assignee. @mixin \App\Models\Safety\Report */
final class OwnReportResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'target_type' => $this->reported_user_id ? 'user' : ($this->activity_id ? 'activity' : 'message'),
            'reason_code' => $this->reason_code->value,
            'status' => $this->status->value,
            'outcome' => $this->resolution_outcome,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
            'resolved_at' => $this->resolved_at?->toIso8601ZuluString(),
        ];
    }
}

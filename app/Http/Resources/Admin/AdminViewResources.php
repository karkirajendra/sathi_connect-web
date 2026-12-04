<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Models\AdminUser\AdminUser;
use App\Models\Audit\AuditLog;
use App\Models\Matching\MatchingSetting;
use App\Models\Rbac\Role;
use App\Models\Safety\ModerationAction;
use App\Models\Safety\Report;
use App\Models\Safety\Review;
use App\Models\User\User;
use App\Services\User\ProfileService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;

/**
 * Explicit allowlists for admin responses (no Eloquent model is ever
 * returned raw). Credentials, MFA material, tokens and message bodies are
 * absent by construction; message context appears only in audited evidence.
 */
final class AdminViewResources
{
    /** @return array<string, mixed> */
    public static function user(User $u, bool $detail = false): array
    {
        $base = [
            'id' => $u->id, 'username' => $u->username, 'full_name' => $u->full_name, 'email' => $u->email,
            'email_verified' => $u->hasVerifiedEmail(), 'is_active' => (bool) $u->is_active, 'closed' => $u->trashed(),
            'identity_verified_at' => $u->identity_verified_at?->toIso8601ZuluString(),
            'is_mfa_enabled' => (bool) $u->is_mfa_enabled, 'last_login_at' => $u->last_login_at?->toIso8601ZuluString(),
            'created_at' => $u->created_at?->toIso8601ZuluString(),
        ];
        if (! $detail) {
            return $base;
        }

        return $base + [
            'mobile' => $u->mobile,
            'identity_pending' => $u->identity_verified_at === null && $u->identityVerifications()->where('status', 'pending')->exists(),
            'area' => $u->profile?->location?->name,
            'adult_confirmed' => $u->profile?->adult_confirmed_at !== null,
            'discovery_enabled' => (bool) $u->profile?->discovery_enabled,
            'counts' => [
                'hosted_activities' => $u->hostedActivities()->count(),
                'memberships' => $u->activityMemberships()->where('role', 'participant')->count(),
                'reports_against' => Report::query()->where('reported_user_id', $u->id)->count(),
                'reports_filed' => $u->reportsFiled()->count(),
            ],
            'moderation_history' => ModerationAction::query()->where('target_user_id', $u->id)->orderByDesc('id')->limit(20)->get()
                ->map(fn (ModerationAction $m) => self::moderationAction($m))->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function report(Report $r, bool $detail = false): array
    {
        return array_filter([
            'id' => $r->id,
            'target' => ['type' => $r->reported_user_id ? 'user' : ($r->activity_id ? 'activity' : 'message'),
                'id' => $r->reported_user_id ?? $r->activity_id ?? $r->message_id],
            'reason_code' => $r->reason_code->value,
            'details' => $r->details,
            'status' => $r->status->value,
            'reporter' => $r->relationLoaded('reporter') && $r->reporter ? ['id' => $r->reporter->id, 'username' => $r->reporter->username] : null,
            'reported_user' => $r->relationLoaded('reportedUser') && $r->reportedUser ? ['id' => $r->reportedUser->id, 'username' => $r->reportedUser->username] : null,
            'assigned_admin' => $r->relationLoaded('assignedAdmin') && $r->assignedAdmin ? ['id' => $r->assignedAdmin->id, 'username' => $r->assignedAdmin->username] : null,
            'outcome' => $r->resolution_outcome,
            'created_at' => $r->created_at?->toIso8601ZuluString(),
            'resolved_at' => $r->resolved_at?->toIso8601ZuluString(),
            'moderation_actions' => $detail && $r->relationLoaded('moderationActions')
                ? $r->moderationActions->map(fn ($m) => self::moderationAction($m))->all() : null,
        ], static fn ($v) => $v !== null);
    }

    /** @return array<string, mixed> */
    public static function review(Review $r): array
    {
        return [
            'id' => $r->id, 'activity_id' => $r->activity_id, 'reviewer_user_id' => $r->reviewer_user_id,
            'reviewee_user_id' => $r->reviewee_user_id, 'rating' => $r->rating, 'comment' => $r->comment,
            'status' => $r->status->value, 'moderated_by_admin_user_id' => $r->moderated_by_admin_user_id,
            'created_at' => $r->created_at?->toIso8601ZuluString(),
            // Names for the staff list (only when the list eager-loaded them).
            'reviewer' => $r->relationLoaded('reviewer') ? self::person($r->reviewer) : null,
            'reviewee' => $r->relationLoaded('reviewee') ? self::person($r->reviewee) : null,
            'activity_title' => $r->relationLoaded('activity') ? $r->activity?->title : null,
        ];
    }

    /** @return array{id: int, username: string, name: string, avatar_url: ?string}|null */
    private static function person(?User $u): ?array
    {
        return $u ? ['id' => $u->id, 'username' => $u->username, 'name' => trim($u->first_name.' '.$u->last_name),
            'avatar_url' => ProfileService::avatarUrl($u->image)] : null;
    }

    /** @return array<string, mixed> */
    public static function moderationAction(ModerationAction $m): array
    {
        return [
            'id' => $m->id, 'action' => $m->action->value, 'reason' => $m->reason,
            'admin' => ['id' => $m->admin_user_id, 'username' => $m->relationLoaded('admin') ? $m->admin?->username : null],
            'target' => ['type' => $m->target_user_id ? 'user' : ($m->target_activity_id ? 'activity' : 'review'),
                'id' => $m->target_user_id ?? $m->target_activity_id ?? $m->target_review_id],
            'report_id' => $m->report_id, 'previous_state' => $m->previous_state, 'new_state' => $m->new_state,
            'occurred_at' => $m->occurred_at->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function staff(AdminUser $a): array
    {
        return [
            'id' => $a->id, 'username' => $a->username, 'full_name' => $a->full_name, 'first_name' => $a->first_name,
            'middle_name' => $a->middle_name, 'last_name' => $a->last_name, 'email' => $a->email, 'mobile' => $a->mobile,
            'email_verified' => $a->hasVerifiedEmail(), 'is_active' => (bool) $a->is_active,
            'is_mfa_enabled' => (bool) $a->is_mfa_enabled, 'roles' => $a->roles->map(fn (Role $r) => ['id' => $r->id, 'name' => $r->name])->values()->all(),
            'last_login_at' => $a->last_login_at?->toIso8601ZuluString(), 'created_at' => $a->created_at?->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function role(Role $r): array
    {
        return [
            'id' => $r->id, 'name' => $r->name, 'description' => $r->description, 'is_system' => (bool) $r->is_system,
            'is_active' => (bool) $r->is_active, 'protected' => $r->name === Role::SUPER_ADMIN,
            'permissions' => $r->permissions->map(fn ($p) => ['id' => $p->id, 'name' => $p->name, 'module' => $p->module])->values()->all(),
            'admin_count' => $r->adminUsers()->count(),
        ];
    }

    /** @return array<string, mixed> */
    public static function audit(AuditLog $l): array
    {
        return [
            'id' => $l->id, 'action' => $l->action,
            'actor' => $l->actor_admin_user_id ? ['type' => 'admin', 'id' => $l->actor_admin_user_id]
                : ($l->actor_user_id ? ['type' => 'user', 'id' => $l->actor_user_id] : ['type' => 'system', 'id' => null]),
            'subject' => $l->subject_type ? ['type' => $l->subject_type, 'id' => $l->subject_id] : null,
            'safe_changes' => $l->safe_changes, 'request_id' => $l->request_id, 'ip_address' => $l->ip_address,
            'occurred_at' => $l->occurred_at->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function matching(MatchingSetting $s): array
    {
        return [
            'id' => $s->id, 'mode' => $s->mode->value, 'version' => $s->version, 'weights' => $s->weights,
            'thresholds' => $s->thresholds, 'is_active' => (bool) $s->is_active,
            'activated_at' => $s->activated_at?->toIso8601ZuluString(), 'created_by_admin_user_id' => $s->created_by_admin_user_id,
            'created_at' => $s->created_at?->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    public static function catalog(Model $row): array
    {
        return array_filter([
            'id' => $row->getKey(), 'name' => $row->name, 'slug' => $row->slug,
            'kind' => $row->kind?->value ?? null, 'district' => $row->district ?? null,
            'latitude' => isset($row->latitude) ? (float) $row->latitude : null,
            'longitude' => isset($row->longitude) ? (float) $row->longitude : null,
            'is_active' => (bool) $row->is_active, 'updated_at' => $row->updated_at?->toIso8601ZuluString(),
        ], static fn ($v) => $v !== null);
    }

    /**
     * @param  LengthAwarePaginator  $page
     * @return array<string, mixed>
     */
    public static function page($page, callable $map): array
    {
        return [
            'data' => collect($page->items())->map($map)->values()->all(),
            'meta' => ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage()],
            'links' => ['next' => $page->nextPageUrl(), 'prev' => $page->previousPageUrl()],
        ];
    }
}

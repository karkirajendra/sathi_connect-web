<?php

declare(strict_types=1);

namespace App\Services\User;

use App\Enums\Activity\ActivityStatus;
use App\Enums\Activity\JoinRequestStatus;
use App\Enums\Activity\MemberRole;
use App\Enums\Activity\MemberStatus;
use App\Enums\Social\ConnectionStatus;
use App\Models\Activity\Activity;
use App\Models\Activity\JoinRequest;
use App\Models\Social\Connection;
use App\Models\User\User;
use Illuminate\Support\Facades\DB;

/** Own dashboard: real aggregates only (no fabricated statistics). */
final class DashboardService
{
    /** @return array<string, mixed> */
    public function summary(User $user): array
    {
        $memberOf = fn (MemberRole $role) => Activity::query()
            ->where('status', ActivityStatus::Published->value)->where('starts_at', '>', now())
            ->whereHas('members', fn ($m) => $m->where('user_id', $user->id)->where('role', $role->value)->where('status', MemberStatus::Active->value));

        $upcoming = Activity::query()
            ->where('status', ActivityStatus::Published->value)->where('starts_at', '>', now())
            ->whereHas('members', fn ($m) => $m->where('user_id', $user->id)->where('status', MemberStatus::Active->value))
            ->with(['category', 'meetingLocation'])
            ->orderBy('starts_at')->limit(5)->get();

        return [
            'counts' => [
                'hosting_upcoming' => $memberOf(MemberRole::Host)->count(),
                'joined_upcoming' => $memberOf(MemberRole::Participant)->count(),
                'incoming_join_requests' => JoinRequest::query()->where('status', JoinRequestStatus::Pending->value)
                    ->whereHas('activity', fn ($a) => $a->where('host_user_id', $user->id)->where('status', ActivityStatus::Published->value))->count(),
                'outgoing_join_requests' => JoinRequest::query()->where('requester_user_id', $user->id)->where('status', JoinRequestStatus::Pending->value)->count(),
                'incoming_connection_requests' => Connection::query()->involving((int) $user->id)
                    ->where('status', ConnectionStatus::Pending->value)->where('requested_by_user_id', '<>', $user->id)->count(),
                'unread_notifications' => $user->unreadNotifications()->count(),
                'unread_messages' => $this->unreadMessages($user),
            ],
            'upcoming' => $upcoming->map(fn (Activity $a): array => [
                'id' => $a->id,
                'title' => $a->title,
                'category' => $a->category->slug,
                'starts_at' => $a->starts_at->toIso8601ZuluString(),
                'meeting_location' => $a->meetingLocation->name,
                'role' => (int) $a->host_user_id === (int) $user->id ? 'host' : 'participant',
            ])->all(),
            'checklist' => $this->checklist($user),
        ];
    }

    /**
     * Getting-started steps for the dashboard card (each a cheap existence check).
     *
     * @return array<string, bool|string>
     */
    private function checklist(User $user): array
    {
        $profile = $user->profile()->first(['bio', 'location_id', 'discovery_enabled']);

        return [
            'photo' => $user->image !== null && $user->image !== '',
            'about' => $profile !== null && trim((string) $profile->bio) !== '' && $profile->location_id !== null,
            'interests' => $user->interests()->exists(),
            'identity' => $user->identity_verified_at !== null
                ? 'verified'
                : ($user->identityVerifications()->where('status', 'pending')->exists() ? 'pending' : 'missing'),
            'first_plan' => $user->activityMemberships()->exists(),
            'discoverable' => (bool) $profile?->discovery_enabled,
        ];
    }

    /** Messages from others in current memberships, after the read pointer and within the access window. */
    private function unreadMessages(User $user): int
    {
        return (int) DB::table('conversation_members as cm')
            ->join('messages as m', 'm.conversation_id', '=', 'cm.conversation_id')
            ->where('cm.user_id', $user->id)->whereNull('cm.left_at')
            ->whereNull('m.deleted_at')
            ->where('m.sender_user_id', '<>', $user->id)
            ->whereColumn('m.created_at', '>=', 'cm.joined_at')
            ->where(fn ($q) => $q->whereNull('cm.last_read_message_id')->orWhereColumn('m.id', '>', 'cm.last_read_message_id'))
            ->whereNotExists(fn ($q) => $q->from('blocks')->where('blocks.blocker_user_id', $user->id)->whereColumn('blocks.blocked_user_id', 'm.sender_user_id'))
            ->count();
    }
}

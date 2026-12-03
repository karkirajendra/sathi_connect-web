<?php

declare(strict_types=1);

namespace App\Services\Activity;

use App\Enums\Activity\ActivityStatus;
use App\Exceptions\ApiException;
use App\Models\Activity\Activity;
use App\Models\Activity\Poll;
use App\Models\Activity\PollOption;
use App\Models\Activity\PollVote;
use App\Models\User\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Plan polls ("Which day works?"). Any member may ask; members vote (one or
 * several options); the asker or host closes it. Date options carry a start
 * time so the host can move the plan to the winning date in one tap.
 */
final class PollService
{
    public const int MAX_OPEN = 5;

    public function __construct(private readonly ActiveMembers $members) {}

    /** @param list<array{label: string, starts_at?: string|null}> $options */
    public function create(User $user, Activity $activity, string $question, array $options, bool $multiple): Poll
    {
        $this->members->assert($user, $activity);
        if ($activity->status !== ActivityStatus::Published) {
            throw ApiException::conflict('Polls are for published plans.', 'ACTIVITY_NOT_PUBLISHED');
        }
        if (Poll::query()->where('activity_id', $activity->id)->whereNull('closed_at')->count() >= self::MAX_OPEN) {
            throw ApiException::conflict('Close an open poll before starting another.', 'POLL_LIMIT');
        }

        $poll = DB::transaction(function () use ($user, $activity, $question, $options, $multiple): Poll {
            $poll = Poll::query()->create(['activity_id' => $activity->id, 'created_by_user_id' => $user->id, 'question' => $question, 'multiple' => $multiple]);
            foreach (array_values($options) as $i => $o) {
                PollOption::query()->create([
                    'poll_id' => $poll->id,
                    'label' => $o['label'],
                    'starts_at' => isset($o['starts_at']) ? CarbonImmutable::parse($o['starts_at'])->utc() : null,
                    'position' => $i,
                ]);
            }

            return $poll;
        });
        $this->members->notifyOthers($user, $activity, 'poll_created', $question);

        return $poll;
    }

    /** @param list<int> $optionIds empty = withdraw my vote */
    public function vote(User $user, Poll $poll, array $optionIds): void
    {
        $activity = Activity::query()->findOrFail($poll->activity_id);
        $this->members->assert($user, $activity);
        if ($poll->closed_at !== null) {
            throw ApiException::conflict('This poll is closed.', 'POLL_CLOSED');
        }
        $optionIds = array_values(array_unique(array_map('intval', $optionIds)));
        if (! $poll->multiple && count($optionIds) > 1) {
            throw ApiException::invalid('option_ids', 'Pick one option.');
        }
        $valid = PollOption::query()->where('poll_id', $poll->id)->whereIn('id', $optionIds)->count();
        if ($valid !== count($optionIds)) {
            throw ApiException::invalid('option_ids', 'Pick options from this poll.');
        }

        DB::transaction(function () use ($user, $poll, $optionIds): void {
            PollVote::query()->where('poll_id', $poll->id)->where('user_id', $user->id)->delete();
            foreach ($optionIds as $id) {
                PollVote::query()->create(['poll_id' => $poll->id, 'option_id' => $id, 'user_id' => $user->id]);
            }
        });
    }

    public function close(User $user, Poll $poll): void
    {
        $activity = Activity::query()->findOrFail($poll->activity_id);
        $this->members->assert($user, $activity);
        if ((int) $poll->created_by_user_id !== (int) $user->id && ! $activity->isHostedBy($user)) {
            throw ApiException::forbidden('Only the person who asked or the host can close this poll.', 'NOT_POLL_OWNER');
        }
        $poll->forceFill(['closed_at' => $poll->closed_at ?? now()])->save();
    }

    /** @return list<array<string, mixed>> */
    public function list(User $user, Activity $activity): array
    {
        $this->members->assert($user, $activity);
        $polls = Poll::query()->where('activity_id', $activity->id)->with(['options', 'votes.user'])->orderByDesc('id')->limit(20)->get();
        $name = static fn (?User $u): string => $u ? trim($u->first_name.' '.mb_substr((string) $u->last_name, 0, 1).'.') : 'Someone';

        return $polls->map(function (Poll $poll) use ($user, $activity, $name): array {
            $byOption = $poll->votes->groupBy('option_id');

            return [
                'id' => $poll->id,
                'question' => $poll->question,
                'multiple' => $poll->multiple,
                'closed' => $poll->closed_at !== null,
                'can_close' => (int) $poll->created_by_user_id === (int) $user->id || $activity->isHostedBy($user),
                'voters' => $poll->votes->pluck('user_id')->unique()->count(),
                'created_at' => $poll->created_at?->toIso8601ZuluString(),
                'options' => $poll->options->map(fn (PollOption $o): array => [
                    'id' => $o->id,
                    'label' => $o->label,
                    'starts_at' => $o->starts_at?->toIso8601ZuluString(),
                    'votes' => count($byOption->get($o->id) ?? []),
                    'voters' => collect($byOption->get($o->id) ?? [])->map(fn (PollVote $v) => $name($v->user))->values()->all(),
                    'mine' => collect($byOption->get($o->id) ?? [])->contains(fn (PollVote $v) => (int) $v->user_id === (int) $user->id),
                ])->all(),
            ];
        })->all();
    }
}

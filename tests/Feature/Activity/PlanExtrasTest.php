<?php

declare(strict_types=1);

namespace Tests\Feature\Activity;

use App\Models\Activity\Activity;
use App\Models\Activity\ActivityPhoto;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Location;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Polls, photos after a plan, and repeating plans. */
final class PlanExtrasTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->seed(CatalogSeeder::class);
        $this->host = $this->member('host@example.test');
    }

    private function plan(): int
    {
        $this->loginAs($this->host);
        $id = $this->postJson($this->userUrl('api/v1/user/activities'), [
            'category_id' => ActivityCategory::query()->where('slug', 'hiking')->value('id'),
            'title' => 'Shivapuri sunrise hike',
            'description' => 'Fictional test hike from the public temple gate.',
            'meeting_location_id' => Location::query()->where('slug', 'budhanilkantha-temple')->value('id'),
            'starts_at' => $this->ktm(3, 6),
            'ends_at' => $this->ktm(3, 12),
            'capacity' => 4,
        ])->assertCreated()->json('data.id');
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/publish"))->assertOk();

        return $id;
    }

    private function join(User $user, int $activityId): void
    {
        $this->loginAs($user);
        $req = $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests"))->assertCreated()->json('data.id');
        $this->loginAs($this->host);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activityId}/requests/{$req}/accept"))->assertOk();
    }

    public function test_members_vote_on_dates_and_only_the_asker_or_host_closes(): void
    {
        $id = $this->plan();
        $a = $this->member('a@example.test');
        $b = $this->member('b@example.test');
        $this->join($a, $id);
        $this->join($b, $id);

        $this->loginAs($a);
        $polls = $this->postJson($this->userUrl("api/v1/user/activities/{$id}/polls"), [
            'question' => 'Which Saturday works?',
            'options' => [['label' => 'This Saturday', 'starts_at' => $this->ktm(4, 6)], ['label' => 'Next Saturday', 'starts_at' => $this->ktm(11, 6)]],
        ])->assertCreated()->json('data');
        $this->assertTrue(Notification::sent($b, ActivityNotification::class)->contains(fn ($n) => $n->event === 'poll_created'));
        [$opt1, $opt2] = array_column($polls[0]['options'], 'id');
        $pollId = $polls[0]['id'];

        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/polls/{$pollId}/vote"), ['option_ids' => [$opt1, $opt2]])->assertOk();
        $this->loginAs($b);
        $after = $this->postJson($this->userUrl("api/v1/user/activities/{$id}/polls/{$pollId}/vote"), ['option_ids' => [$opt2]])->assertOk()->json('data.0');
        $this->assertSame([1, 2], array_column($after['options'], 'votes'));
        $this->assertSame(2, $after['voters']);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/polls/{$pollId}/vote"), ['option_ids' => [999999]])->assertJsonValidationErrors('option_ids');
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/polls/{$pollId}/close"))->assertForbidden();

        $this->loginAs($this->host);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/polls/{$pollId}/close"))->assertOk()->assertJsonPath('data.0.closed', true);
        $this->loginAs($b);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/polls/{$pollId}/vote"), ['option_ids' => [$opt1]])->assertStatus(409);

        $this->loginAs($this->member('outsider@example.test'));
        $this->getJson($this->userUrl("api/v1/user/activities/{$id}/polls"))->assertNotFound();
    }

    public function test_photos_after_the_plan_are_reencoded_private_and_member_only(): void
    {
        Storage::fake('local');
        $id = $this->plan();
        $a = $this->member('photo@example.test');
        $this->join($a, $id);

        $this->loginAs($a);
        $upload = fn () => $this->post($this->userUrl("api/v1/user/activities/{$id}/photos"), ['photo' => UploadedFile::fake()->image('summit.jpg', 2400, 1600), 'caption' => 'Summit!'], ['Accept' => 'application/json']);
        $upload()->assertStatus(409)->assertJsonPath('code', 'PLAN_NOT_ENDED');

        DB::table('activities')->where('id', $id)->update(['starts_at' => now()->subHours(5), 'ends_at' => now()->subHour()]);
        $photo = $upload()->assertCreated()->assertJsonPath('data.width', 1600)->assertJsonPath('data.height', 1067)->json('data');
        $this->assertTrue(Notification::sent($this->host, ActivityNotification::class)->contains(fn ($n) => $n->event === 'photos_added'));
        $stored = ActivityPhoto::query()->findOrFail($photo['id']);
        Storage::disk('local')->assertExists([$stored->path, $stored->thumb_path]);
        $this->assertStringEndsWith('.webp', $stored->path);
        $this->assertStringNotContainsString('summit', $stored->path);

        $this->get($this->userUrl("api/v1/user/activities/{$id}/photos/{$photo['id']}/thumb"))->assertOk()->assertHeader('Content-Type', 'image/webp');
        $this->post($this->userUrl("api/v1/user/activities/{$id}/photos"), ['photo' => UploadedFile::fake()->create('evil.php', 10, 'text/x-php')], ['Accept' => 'application/json'])
            ->assertJsonValidationErrors('photo');

        $this->loginAs($this->member('nosy@example.test'));
        $this->get($this->userUrl("api/v1/user/activities/{$id}/photos/{$photo['id']}/full"))->assertNotFound();
        $this->getJson($this->userUrl("api/v1/user/activities/{$id}/photos"))->assertNotFound();

        $this->loginAs($this->host); // the host may remove any photo
        $this->deleteJson($this->userUrl("api/v1/user/activities/{$id}/photos/{$photo['id']}"))->assertOk();
        Storage::disk('local')->assertMissing($stored->path);
    }

    public function test_host_repeats_a_plan_and_past_members_hear_about_it(): void
    {
        $id = $this->plan();
        $a = $this->member('regular@example.test');
        $this->join($a, $id);

        $this->loginAs($a);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/repeat"), ['interval_weeks' => 1, 'count' => 2])->assertNotFound();

        $this->loginAs($this->host);
        $this->postJson($this->userUrl("api/v1/user/activities/{$id}/repeat"), ['interval_weeks' => 3, 'count' => 2])->assertJsonValidationErrors('interval_weeks');
        $ids = $this->postJson($this->userUrl("api/v1/user/activities/{$id}/repeat"), ['interval_weeks' => 2, 'count' => 3])->assertCreated()->json('data.created');
        $this->assertCount(3, $ids);

        $original = Activity::query()->findOrFail($id);
        $copies = Activity::query()->whereIn('id', $ids)->orderBy('starts_at')->get();
        foreach ($copies as $i => $copy) {
            $this->assertSame('published', $copy->status->value);
            $this->assertSame($id, (int) $copy->repeat_of_activity_id);
            $this->assertTrue($copy->starts_at->equalTo($original->starts_at->copy()->addWeeks(2 * ($i + 1))));
            $this->assertSame(1, DB::table('activity_members')->where('activity_id', $copy->id)->count()); // host only
        }
        $this->assertSame(1, Notification::sent($a, ActivityNotification::class)->filter(fn ($n) => $n->event === 'repeat_published')->count());
    }
}

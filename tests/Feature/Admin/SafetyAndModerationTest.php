<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Models\Activity\Activity;
use App\Models\Catalog\ActivityCategory;
use App\Models\Chat\Conversation;
use App\Models\Rbac\Role;
use App\Models\Safety\Review;
use App\Models\User\User;
use App\Notifications\Activity\ActivityNotification;
use App\Notifications\Safety\ReportStatusNotification;
use App\Services\Activity\MembershipService;
use App\Services\Social\ConnectionService;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

final class SafetyAndModerationTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        $this->seed(CatalogSeeder::class);
    }

    private function report(array $payload): TestResponse
    {
        return $this->postJson($this->userUrl('api/v1/user/reports'), $payload + ['reason_code' => 'harassment']);
    }

    /** a→b direct message; returns [a, b, messageId]. */
    private function directMessage(): array
    {
        $a = $this->member('a@example.test');
        $b = $this->member('b@example.test');
        $s = app(ConnectionService::class);
        $s->accept($b, $s->request($a, $b->id));
        $this->loginAs($a);
        $conversation = Conversation::query()->latest('id')->firstOrFail();
        $id = $this->postJson($this->userUrl("api/v1/user/conversations/{$conversation->id}/messages"),
            ['client_message_id' => (string) Str::uuid(), 'body' => 'Abusive message'])->json('data.id');

        return [$a, $b, $id];
    }

    private function completedActivityWith(User $host, User ...$participants): Activity
    {
        $activity = Activity::factory()->published()->create([
            'host_user_id' => $host->id, 'capacity' => 10,
            'activity_category_id' => ActivityCategory::query()->where('slug', 'hiking')->value('id'),
        ]);
        $m = app(MembershipService::class);
        foreach ($participants as $p) {
            $m->accept($host, $activity, $m->requestToJoin($p, $activity, null));
        }
        DB::table('activities')->where('id', $activity->id)->update([
            'status' => 'completed', 'completed_at' => now(), 'starts_at' => now()->subDay(), 'ends_at' => now()->subHours(20),
        ]);

        return $activity->fresh();
    }

    // ============================================================ reporting

    public function test_report_targets_must_be_single_and_visible_to_the_reporter(): void
    {
        [$a, $b, $messageId] = $this->directMessage();
        $draft = Activity::factory()->create(['host_user_id' => $a->id]);

        $this->loginAs($b);
        $this->report(['reported_user_id' => $a->id, 'activity_id' => $draft->id])->assertJsonValidationErrors('reported_user_id');
        $this->report([])->assertJsonValidationErrors('reported_user_id');
        $this->report(['reported_user_id' => $b->id])->assertUnprocessable();          // self
        $this->report(['activity_id' => $draft->id])->assertNotFound();               // someone else's draft
        $this->report(['message_id' => $messageId])->assertCreated()->assertJsonPath('data.target_type', 'message'); // recipient

        $this->loginAs($a);
        $this->report(['message_id' => $messageId])->assertNotFound();                // own message
        $this->loginAs($this->member('stranger@example.test'));
        $this->report(['message_id' => $messageId])->assertNotFound();                // never received it
    }

    public function test_reporter_sees_only_own_cases_with_safe_fields(): void
    {
        $reporter = $this->member('reporter@example.test');
        $target = $this->member('target@example.test');
        $this->loginAs($reporter);
        $id = $this->report(['reported_user_id' => $target->id, 'details' => 'Kept messaging after I said no.'])->assertCreated()->json('data.id');

        $own = $this->getJson($this->userUrl("api/v1/user/reports/{$id}"))->assertOk()->json('data');
        $this->assertSame(['id', 'target_type', 'reason_code', 'status', 'outcome', 'created_at', 'resolved_at'], array_keys($own));

        $this->loginAs($target);
        $this->getJson($this->userUrl("api/v1/user/reports/{$id}"))->assertNotFound();
        $this->getJson($this->userUrl('api/v1/user/reports'))->assertJsonCount(0, 'data');
    }

    // ============================================================== reviews

    public function test_reviews_only_between_participants_of_completed_activities(): void
    {
        $host = $this->member('host@example.test');
        $p = $this->member('p@example.test');
        $outsider = $this->member('o@example.test');
        $activity = $this->completedActivityWith($host, $p);

        $this->loginAs($p);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activity->id}/reviews"), ['reviewee_user_id' => $host->id, 'rating' => 5, 'comment' => 'Great pace'])
            ->assertCreated()->assertJsonPath('data.rating', 5);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activity->id}/reviews"), ['reviewee_user_id' => $host->id, 'rating' => 4])
            ->assertConflict()->assertJsonPath('code', 'REVIEW_EXISTS');
        $this->postJson($this->userUrl("api/v1/user/activities/{$activity->id}/reviews"), ['reviewee_user_id' => $p->id, 'rating' => 5])->assertUnprocessable();
        $this->postJson($this->userUrl("api/v1/user/activities/{$activity->id}/reviews"), ['reviewee_user_id' => $host->id, 'rating' => 6])->assertJsonValidationErrors('rating');

        $this->loginAs($outsider);
        $this->postJson($this->userUrl("api/v1/user/activities/{$activity->id}/reviews"), ['reviewee_user_id' => $host->id, 'rating' => 1])
            ->assertForbidden()->assertJsonPath('code', 'NOT_PARTICIPANTS');

        $open = Activity::factory()->published()->create(['host_user_id' => $host->id]);
        $this->postJson($this->userUrl("api/v1/user/activities/{$open->id}/reviews"), ['reviewee_user_id' => $host->id, 'rating' => 5])
            ->assertConflict()->assertJsonPath('code', 'ACTIVITY_NOT_COMPLETED');
    }

    // ===================================================== admin case flow

    public function test_moderator_case_workflow_with_audited_minimal_evidence(): void
    {
        [$a, $b, $messageId] = $this->directMessage();
        $this->loginAs($b);
        $reportId = $this->report(['message_id' => $messageId])->json('data.id');
        [$mod, $secret] = $this->staff('mod@staff.example.test', Role::MODERATOR);

        $this->loginAdmin($mod, $secret);
        $this->getJson($this->adminUrl('api/v1/admin/reports?status=open'))->assertOk()->assertJsonPath('data.0.id', $reportId);
        $this->postJson($this->adminUrl("api/v1/admin/reports/{$reportId}/resolve"), ['reason' => 'x x x', 'outcome' => 'Handled'])
            ->assertConflict(); // must be investigating first
        $this->postJson($this->adminUrl("api/v1/admin/reports/{$reportId}/assign"), ['admin_user_id' => $mod->id])->assertOk();
        $this->postJson($this->adminUrl("api/v1/admin/reports/{$reportId}/start-review"))->assertOk()->assertJsonPath('data.status', 'investigating');

        $evidence = $this->getJson($this->adminUrl("api/v1/admin/reports/{$reportId}/evidence"))->assertOk()->json('data');
        $this->assertSame('message', $evidence['type']);
        $this->assertSame(['Abusive message'], array_column($evidence['messages'], 'body'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'report.evidence.viewed', 'actor_admin_user_id' => $mod->id, 'subject_id' => $reportId]);

        $this->postJson($this->adminUrl("api/v1/admin/reports/{$reportId}/resolve"), ['reason' => 'Clear harassment'])->assertJsonValidationErrors('outcome');
        $this->postJson($this->adminUrl("api/v1/admin/reports/{$reportId}/resolve"), ['reason' => 'Clear harassment', 'outcome' => 'Action was taken.'])
            ->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->postJson($this->adminUrl("api/v1/admin/reports/{$reportId}/dismiss"), ['reason' => 'x x x', 'outcome' => 'x x x'])->assertConflict();
        Notification::assertSentTo($b, ReportStatusNotification::class, fn ($n) => $n->status === 'resolved');

        $this->loginAs($b);
        $this->getJson($this->userUrl("api/v1/user/reports/{$reportId}"))->assertJsonPath('data.outcome', 'Action was taken.')
            ->assertJsonMissingPath('data.assigned_admin');
    }

    public function test_moderators_cannot_see_cases_assigned_to_others_but_managers_can(): void
    {
        $reporter = $this->member('r@example.test');
        $this->loginAs($reporter);
        $reportId = $this->report(['reported_user_id' => $this->member('t@example.test')->id])->json('data.id');
        [$m1, $s1] = $this->staff('m1@staff.example.test', Role::MODERATOR);
        [$m2, $s2] = $this->staff('m2@staff.example.test', Role::MODERATOR);
        [$manager, $s3] = $this->staff('mgr@staff.example.test', Role::ADMIN_MANAGER);

        $this->loginAdmin($m1, $s1);
        $this->postJson($this->adminUrl("api/v1/admin/reports/{$reportId}/assign"), ['admin_user_id' => $m2->id])->assertForbidden();
        $this->postJson($this->adminUrl("api/v1/admin/reports/{$reportId}/assign"), ['admin_user_id' => $m1->id])->assertOk();

        $this->loginAdmin($m2, $s2);
        $this->getJson($this->adminUrl("api/v1/admin/reports/{$reportId}"))->assertNotFound();
        $this->getJson($this->adminUrl("api/v1/admin/reports/{$reportId}/evidence"))->assertNotFound();

        $this->loginAdmin($manager, $s3);
        $this->getJson($this->adminUrl("api/v1/admin/reports/{$reportId}"))->assertOk()->assertJsonPath('data.assigned_admin.id', $m1->id);
    }

    // ====================================================== suspension etc.

    public function test_suspension_revokes_access_cancels_future_hosting_and_is_attributed(): void
    {
        $offender = $this->member('offender@example.test');
        $hosted = Activity::factory()->published()->create(['host_user_id' => $offender->id, 'capacity' => 5,
            'activity_category_id' => ActivityCategory::query()->where('slug', 'morning-walk')->value('id')]);
        $participant = $this->member('p@example.test');
        app(MembershipService::class)->accept($offender, $hosted, app(MembershipService::class)->requestToJoin($participant, $hosted, null));

        $this->loginAs($offender);
        $this->getJson($this->userUrl('api/v1/user/profile'))->assertOk();

        [$mod, $ms] = $this->staff('mod@staff.example.test', Role::MODERATOR);
        $this->loginAdmin($mod, $ms);
        $this->postJson($this->adminUrl("api/v1/admin/users/{$offender->id}/suspend"), ['reason' => 'Harassment'])->assertForbidden(); // lacks users.suspend

        [$manager, $s] = $this->staff('mgr@staff.example.test', Role::ADMIN_MANAGER);
        $this->loginAdmin($manager, $s);
        $this->postJson($this->adminUrl("api/v1/admin/users/{$offender->id}/suspend"), ['reason' => 'Repeated harassment'])
            ->assertOk()->assertJsonPath('data.is_active', false)->assertJsonMissingPath('data.password');
        $this->postJson($this->adminUrl("api/v1/admin/users/{$offender->id}/suspend"), ['reason' => 'again'])->assertConflict();

        $this->assertSame('cancelled', $hosted->fresh()->status->value);
        Notification::assertSentTo($participant, ActivityNotification::class, fn ($n) => $n->event === 'cancelled');
        $this->assertDatabaseHas('moderation_actions', ['action' => 'user_suspended', 'admin_user_id' => $manager->id, 'target_user_id' => $offender->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'moderation.user_suspended', 'actor_admin_user_id' => $manager->id]);

        // The offender can no longer sign in (admin signed out first: one identity per test session).
        $this->postJson($this->adminUrl('api/v1/admin/auth/logout'));
        $this->postJson($this->userUrl('api/v1/user/auth/login'), ['email' => 'offender@example.test', 'password' => 'password'])->assertJsonPath('code', 'AUTH_FAILED');

        $this->loginAdmin($manager, $s);
        $this->postJson($this->adminUrl("api/v1/admin/users/{$offender->id}/restore"), ['reason' => 'Appeal accepted'])->assertOk()->assertJsonPath('data.is_active', true);
        $this->assertSame('cancelled', $hosted->fresh()->status->value, 'restoration does not resurrect cancelled activities');
    }

    public function test_admin_cancels_activity_and_moderates_reviews(): void
    {
        $host = $this->member('host@example.test');
        $p = $this->member('p@example.test');
        $completed = $this->completedActivityWith($host, $p);
        $review = Review::query()->forceCreate(['activity_id' => $completed->id, 'reviewer_user_id' => $p->id, 'reviewee_user_id' => $host->id, 'rating' => 1, 'comment' => 'rude', 'status' => 'visible']);
        $live = Activity::factory()->published()->create(['host_user_id' => $host->id]);

        [$mod, $s] = $this->staff('mod@staff.example.test', Role::MODERATOR);
        $this->loginAdmin($mod, $s);
        $this->postJson($this->adminUrl("api/v1/admin/activities/{$live->id}/cancel"), ['reason' => 'Misleading listing'])
            ->assertOk()->assertJsonPath('data.status', 'cancelled');
        Notification::assertSentTo($host, ActivityNotification::class, fn ($n) => $n->event === 'cancelled_by_moderator');

        $this->getJson($this->adminUrl('api/v1/admin/reviews'))->assertOk()
            ->assertJsonPath('data.0.reviewer.username', $p->username)->assertJsonPath('data.0.reviewee.username', $host->username)
            ->assertJsonPath('data.0.activity_title', $completed->title);
        $this->postJson($this->adminUrl("api/v1/admin/reviews/{$review->id}/hide"), ['reason' => 'Abusive language'])->assertOk()->assertJsonPath('data.status', 'hidden');
        $this->getJson($this->adminUrl('api/v1/admin/moderation-actions'))->assertJsonPath('data.0.action', 'review_hidden')->assertJsonPath('data.1.action', 'activity_cancelled');

        $viewer = $this->member('viewer@example.test');
        $host->profile->forceFill(['discovery_enabled' => true])->save();
        $this->loginAs($viewer);
        $this->getJson($this->userUrl("api/v1/user/people/{$host->id}/reviews"))->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_staff_activity_list_survives_a_host_who_closed_their_account(): void
    {
        $host = $this->member('closed-host@example.test');
        $activity = $this->completedActivityWith($host);
        $host->delete(); // soft delete = closed account

        [$mod, $s] = $this->staff('mod@staff.example.test', Role::MODERATOR);
        $this->loginAdmin($mod, $s);
        $this->getJson($this->adminUrl('api/v1/admin/activities?sort=starts_at&direction=desc'))
            ->assertOk()->assertJsonPath('data.0.id', $activity->id)->assertJsonPath('data.0.host.id', $host->id);
        $this->getJson($this->adminUrl("api/v1/admin/activities/{$activity->id}"))
            ->assertOk()->assertJsonPath('data.host.username', $host->username);
    }

    public function test_public_users_never_reach_admin_endpoints(): void
    {
        $user = $this->member('u@example.test');
        $this->loginAs($user);

        $this->getJson($this->userUrl('api/v1/admin/reports'))->assertNotFound();      // not on the portal host
        $this->getJson($this->adminUrl('api/v1/admin/reports'))->assertUnauthorized(); // no admin session
        $this->getJson($this->adminUrl('api/v1/admin/users'))->assertUnauthorized();
    }
}

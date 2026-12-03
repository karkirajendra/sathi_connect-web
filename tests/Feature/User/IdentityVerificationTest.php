<?php

declare(strict_types=1);

namespace Tests\Feature\User;

use App\Models\Audit\AuditLog;
use App\Models\Catalog\ActivityCategory;
use App\Models\Catalog\Location;
use App\Models\Identity\IdentityVerification;
use App\Models\Identity\IdentityVerificationFile;
use App\Models\Rbac\Role;
use App\Models\User\User;
use App\Notifications\Identity\IdentityDecisionNotification;
use App\Notifications\Identity\IdentitySubmittedNotification;
use App\Support\Media\IdentityDocumentStore;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\InteractsWithPortals;
use Tests\TestCase;

/** Owner decision 2026-12-03: staff-approved identity verification gates participation. */
final class IdentityVerificationTest extends TestCase
{
    use InteractsWithPortals, RefreshDatabase;

    private User $member;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake(IdentityDocumentStore::DISK);
        $this->seed(CatalogSeeder::class);
        $this->member = $this->member('newbie@example.test', 'beginner', ['identity_verified_at' => null, 'first_name' => 'Maya']);
    }

    /** @return array<string, mixed> */
    private function submission(array $overrides = []): array
    {
        return $overrides + [
            'document_type' => 'citizenship',
            'document_number' => '27-01-75-01234',
            'issuing_district' => 'Kathmandu',
            'date_of_birth' => '1998-04-12',
            'father_name' => 'Hari Bahadur Thapa',
            'mother_name' => 'Gita Thapa',
            'grandfather_name' => 'Ram Bahadur Thapa',
            'emergency_contact_name' => 'Gita Thapa',
            'emergency_contact_relation' => 'mother',
            'emergency_contact_phone' => '9851000001',
            'mobile' => '+977 9841000002',
            'consent' => '1',
            'document_front' => UploadedFile::fake()->image('front.jpg', 900, 600),
            'document_back' => UploadedFile::fake()->image('back.jpg', 900, 600),
            'selfie' => UploadedFile::fake()->image('selfie.png', 600, 800),
        ];
    }

    private function submit(array $overrides = []): int
    {
        $this->loginAs($this->member);

        return (int) $this->post($this->userUrl('api/v1/user/identity-verification'), $this->submission($overrides), ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
    }

    /** @return array<string, mixed> */
    private function activityPayload(): array
    {
        return [
            'category_id' => ActivityCategory::query()->where('slug', 'morning-walk')->value('id'),
            'title' => 'Evening walk', 'description' => 'Fictional test walk.',
            'meeting_location_id' => Location::query()->value('id'),
            'starts_at' => $this->ktm(2, 17), 'ends_at' => $this->ktm(2, 18), 'capacity' => 4,
        ];
    }

    public function test_unverified_member_can_browse_but_not_participate(): void
    {
        $this->loginAs($this->member);

        $this->getJson($this->userUrl('api/v1/user/activities'))->assertOk();
        $this->getJson($this->userUrl('api/v1/user/identity-verification'))->assertOk()
            ->assertJsonPath('data.verified', false)->assertJsonPath('data.can_submit', true)->assertJsonPath('data.latest', null);

        $this->postJson($this->userUrl('api/v1/user/activities'), $this->activityPayload())
            ->assertForbidden()->assertJsonPath('code', 'IDENTITY_VERIFICATION_REQUIRED');
        $this->postJson($this->userUrl('api/v1/user/rides'), [])->assertForbidden()->assertJsonPath('code', 'IDENTITY_VERIFICATION_REQUIRED');
        $this->postJson($this->userUrl('api/v1/user/connections'), ['target_user_id' => 1])->assertForbidden()->assertJsonPath('code', 'IDENTITY_VERIFICATION_REQUIRED');

        // Safety tools are never gated.
        $other = $this->member('other@example.test');
        $this->loginAs($this->member);
        $this->postJson($this->userUrl('api/v1/user/blocks'), ['target_user_id' => $other->id])->assertSuccessful();
    }

    public function test_unverified_member_is_kept_out_of_hosting_rides_people_and_messages(): void
    {
        $this->loginAs($this->member);

        // Browsing stays open.
        foreach (['/app/dashboard', '/app/explore', '/app/verification', '/app/notifications', '/app/reports', '/app/settings/profile'] as $path) {
            $this->get($this->userUrl($path))->assertOk();
        }
        // Everything that needs a verified identity sends the member to the verification page.
        foreach (['/app/activities/create', '/app/my-activities', '/app/rides', '/app/rides/create', '/app/my-rides', '/app/find-sathi',
            '/app/people/1', '/app/connections', '/app/requests', '/app/messages'] as $path) {
            $this->get($this->userUrl($path))->assertRedirect('/app/verification?locked=1');
        }
        foreach (['api/v1/user/people', 'api/v1/user/recommendations/people', 'api/v1/user/rides', 'api/v1/user/connections', 'api/v1/user/conversations'] as $path) {
            $this->getJson($this->userUrl($path))->assertForbidden()->assertJsonPath('code', 'IDENTITY_VERIFICATION_REQUIRED');
        }

        $this->member->forceFill(['identity_verified_at' => now()])->save();
        foreach (['/app/activities/create', '/app/rides', '/app/find-sathi', '/app/connections', '/app/messages'] as $path) {
            $this->get($this->userUrl($path))->assertOk();
        }
        $this->getJson($this->userUrl('api/v1/user/people'))->assertOk();
    }

    public function test_unverified_members_are_not_discoverable(): void
    {
        $viewer = $this->member('viewer@example.test');
        $this->member->profile->forceFill(['discovery_enabled' => true])->save();
        $this->loginAs($viewer);

        $ids = array_column($this->getJson($this->userUrl('api/v1/user/people'))->assertOk()->json('data'), 'id');
        $this->assertNotContains($this->member->id, $ids);
        $this->getJson($this->userUrl("api/v1/user/people/{$this->member->id}"))->assertNotFound();
    }

    public function test_submission_encrypts_personal_data_and_files_and_notifies_reviewers(): void
    {
        [$manager] = $this->staff('manager@example.test', Role::ADMIN_MANAGER);
        [$moderator] = $this->staff('mod@example.test', Role::MODERATOR);

        $id = $this->submit();

        $row = DB::table('identity_verifications')->find($id);
        $this->assertStringNotContainsString('27-01-75-01234', (string) $row->document_number, 'document number encrypted at rest');
        $this->assertStringNotContainsString('Hari', (string) $row->father_name, 'family names encrypted at rest');
        $this->assertSame('+9779841000002', $this->member->fresh()->mobile);

        $files = IdentityVerificationFile::query()->where('identity_verification_id', $id)->get();
        $this->assertCount(3, $files);
        foreach ($files as $file) {
            $raw = Storage::disk(IdentityDocumentStore::DISK)->get($file->path);
            $this->assertStringNotContainsString('WEBP', (string) $raw, 'image bytes encrypted on disk');
        }

        Notification::assertSentTo($manager, IdentitySubmittedNotification::class);
        Notification::assertNotSentTo($moderator, IdentitySubmittedNotification::class);

        $this->assertSame(0, AuditLog::query()->where('safe_changes', 'like', '%Hari%')->orWhere('safe_changes', 'like', '%27-01-75%')->count(), 'no personal values in audit');

        // One pending case at a time.
        $this->post($this->userUrl('api/v1/user/identity-verification'), $this->submission(), ['Accept' => 'application/json'])
            ->assertStatus(409)->assertJsonPath('code', 'IDENTITY_PENDING');
    }

    public function test_validation_requires_family_details_adult_age_and_back_of_citizenship(): void
    {
        $this->loginAs($this->member);

        $this->post($this->userUrl('api/v1/user/identity-verification'), $this->submission([
            'father_name' => '', 'date_of_birth' => now()->subYears(17)->toDateString(), 'mobile' => '12345', 'document_back' => null, 'consent' => '0',
        ]), ['Accept' => 'application/json'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['father_name', 'date_of_birth', 'mobile', 'document_back', 'consent']);
    }

    public function test_files_are_served_only_to_owner_and_reviewers_with_audit(): void
    {
        $id = $this->submit();
        $fileId = (int) IdentityVerificationFile::query()->where('identity_verification_id', $id)->value('id');

        $this->get($this->userUrl("api/v1/user/identity-verification/files/{$fileId}"))
            ->assertOk()->assertHeader('Content-Type', 'image/webp')->assertHeader('Cache-Control', 'no-store, private');

        $stranger = $this->member('stranger@example.test');
        $this->loginAs($stranger);
        $this->getJson($this->userUrl("api/v1/user/identity-verification/files/{$fileId}"))->assertNotFound();

        [$moderator, $modSecret] = $this->staff('mod@example.test', Role::MODERATOR);
        $this->loginAdmin($moderator, $modSecret);
        $this->getJson($this->adminUrl("api/v1/admin/identity-verifications/{$id}"))->assertForbidden();

        [$manager, $secret] = $this->staff('manager@example.test', Role::ADMIN_MANAGER);
        $this->loginAdmin($manager, $secret);
        $this->getJson($this->adminUrl("api/v1/admin/identity-verifications/{$id}"))->assertOk()
            ->assertJsonPath('data.details.father_name', 'Hari Bahadur Thapa')
            ->assertJsonPath('data.user.mobile', '+9779841000002')
            ->assertJsonMissingPath('data.files.0.path');
        $this->get($this->adminUrl("api/v1/admin/identity-verifications/{$id}/files/{$fileId}"))->assertOk()->assertHeader('Content-Type', 'image/webp');

        $this->assertSame(1, AuditLog::query()->where('action', 'identity.viewed')->where('actor_admin_user_id', $manager->id)->count());
        $this->assertSame(1, AuditLog::query()->where('action', 'identity.document_viewed')->where('actor_admin_user_id', $manager->id)->count());

        // A file of another case cannot be fetched through this case's URL.
        $this->getJson($this->adminUrl('api/v1/admin/identity-verifications/'.($id + 1)."/files/{$fileId}"))->assertNotFound();
    }

    public function test_reject_then_resubmit_then_approve_unlocks_participation(): void
    {
        [$manager, $secret] = $this->staff('manager@example.test', Role::ADMIN_MANAGER);
        $first = $this->submit();

        $this->loginAdmin($manager, $secret);
        $this->postJson($this->adminUrl("api/v1/admin/identity-verifications/{$first}/reject"), ['reason' => ''])->assertUnprocessable();
        $this->postJson($this->adminUrl("api/v1/admin/identity-verifications/{$first}/reject"), ['reason' => 'Photo of the document is blurry.'])
            ->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->postJson($this->adminUrl("api/v1/admin/identity-verifications/{$first}/approve"))->assertStatus(409)->assertJsonPath('code', 'IDENTITY_ALREADY_DECIDED');
        Notification::assertSentTo($this->member, IdentityDecisionNotification::class, fn ($n) => ! $n->approved && $n->reason === 'Photo of the document is blurry.');
        $this->assertNull($this->member->fresh()->identity_verified_at);

        $second = $this->submit();
        $this->getJson($this->userUrl('api/v1/user/identity-verification'))->assertJsonPath('data.latest.id', $second)->assertJsonPath('data.can_submit', false);

        $this->loginAdmin($manager, $secret);
        $this->getJson($this->adminUrl('api/v1/admin/identity-verifications?status=pending&sort=submitted_at&direction=asc'))
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $second)->assertJsonMissingPath('data.0.details');
        $this->getJson($this->adminUrl('api/v1/admin/identity-verifications?sort=password'))->assertUnprocessable();
        $this->postJson($this->adminUrl("api/v1/admin/identity-verifications/{$second}/approve"))->assertOk()->assertJsonPath('data.status', 'approved');
        $this->getJson($this->adminUrl("api/v1/admin/users/{$this->member->id}/identity-verifications"))->assertOk()->assertJsonCount(2, 'data');

        $this->assertNotNull($this->member->fresh()->identity_verified_at);
        Notification::assertSentTo($this->member, IdentityDecisionNotification::class, fn ($n) => $n->approved);

        $this->loginAs($this->member);
        $this->postJson($this->userUrl('api/v1/user/activities'), $this->activityPayload())->assertCreated();
        $this->post($this->userUrl('api/v1/user/identity-verification'), $this->submission(), ['Accept' => 'application/json'])
            ->assertStatus(409)->assertJsonPath('code', 'IDENTITY_ALREADY_VERIFIED');

        // Verified legal names are locked; other profile fields still editable.
        $this->patchJson($this->userUrl('api/v1/user/profile'), ['first_name' => 'Someone'])->assertStatus(409)->assertJsonPath('code', 'IDENTITY_NAME_LOCKED');
        $this->patchJson($this->userUrl('api/v1/user/profile'), ['first_name' => 'Maya', 'bio' => 'Hello'])->assertOk();
        $this->assertSame(2, IdentityVerification::query()->where('user_id', $this->member->id)->count(), 'history retained');
    }
}

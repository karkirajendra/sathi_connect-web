<?php

declare(strict_types=1);

namespace App\Services\Identity;

use App\DTOs\Identity\IdentitySubmissionData;
use App\Enums\Identity\IdentityFileKind;
use App\Enums\Identity\IdentityStatus;
use App\Exceptions\ApiException;
use App\Models\AdminUser\AdminUser;
use App\Models\Identity\IdentityVerification;
use App\Models\Identity\IdentityVerificationFile;
use App\Models\Rbac\Role;
use App\Models\User\User;
use App\Notifications\Identity\IdentityDecisionNotification;
use App\Notifications\Identity\IdentitySubmittedNotification;
use App\Services\Audit\AuditLogger;
use App\Support\Media\IdentityDocumentStore;
use App\Support\Rbac\AdminPermissions;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Symfony\Component\HttpFoundation\Response;

/**
 * Member identity verification (owner decision 2026-12-03).
 *
 * pending -> approved | rejected. A member has at most one pending case and
 * can resubmit after a rejection; approval sets `users.identity_verified_at`,
 * which gates participation (EnsureIdentityVerified). Documents are retained
 * encrypted. Every staff read of personal data or a document is audited;
 * audit entries never contain the personal values themselves.
 */
final class IdentityVerificationService
{
    public const array SORTS = ['submitted_at', 'reviewed_at', 'id'];

    public function __construct(
        private readonly IdentityDocumentStore $documents,
        private readonly AuditLogger $audit,
    ) {}

    public function latestFor(User $user): ?IdentityVerification
    {
        return IdentityVerification::query()->with('files')->where('user_id', $user->id)->orderByDesc('id')->first();
    }

    public function submit(User $user, IdentitySubmissionData $data): IdentityVerification
    {
        $this->assertCanSubmit($user);

        // Re-encode and encrypt images before opening the transaction; clean up if it fails.
        $stored = [IdentityFileKind::DocumentFront->value => $this->documents->store($data->documentFront, 'document_front')];
        try {
            if ($data->documentBack !== null) {
                $stored[IdentityFileKind::DocumentBack->value] = $this->documents->store($data->documentBack, 'document_back');
            }
            $stored[IdentityFileKind::Selfie->value] = $this->documents->store($data->selfie, 'selfie');

            $verification = DB::transaction(function () use ($user, $data, $stored): IdentityVerification {
                User::query()->whereKey($user->id)->lockForUpdate()->first();
                $this->assertCanSubmit($user->fresh());

                $verification = new IdentityVerification;
                $verification->forceFill([
                    'user_id' => $user->id,
                    'status' => IdentityStatus::Pending,
                    'document_type' => $data->documentType,
                    'document_number' => $data->documentNumber,
                    'issuing_district' => $data->issuingDistrict,
                    'date_of_birth' => $data->dateOfBirth,
                    'father_name' => $data->fatherName,
                    'mother_name' => $data->motherName,
                    'grandfather_name' => $data->grandfatherName,
                    'spouse_name' => $data->spouseName,
                    'emergency_contact_name' => $data->emergencyContactName,
                    'emergency_contact_relation' => $data->emergencyContactRelation,
                    'emergency_contact_phone' => $data->emergencyContactPhone,
                    'submitted_at' => now(),
                ])->save();

                foreach ($stored as $kind => $file) {
                    (new IdentityVerificationFile)->forceFill([
                        'identity_verification_id' => $verification->id,
                        'kind' => $kind,
                        'path' => $file['path'],
                        'mime' => $file['mime'],
                        'size_bytes' => $file['size'],
                    ])->save();
                }

                $user->forceFill(['mobile' => $data->mobile])->save();
                $this->audit->record('identity.submitted', $user, $verification, ['document_type' => $data->documentType->value]);

                Notification::send($this->reviewers(), new IdentitySubmittedNotification($verification->id, (string) $user->username));

                return $verification;
            });
        } catch (\Throwable $e) {
            foreach ($stored as $file) {
                $this->documents->delete($file['path']);
            }
            throw $e;
        }

        return $verification->load('files');
    }

    /** Raw image bytes for the owner's own file. */
    public function ownFile(User $user, int $fileId): IdentityVerificationFile
    {
        return IdentityVerificationFile::query()
            ->whereKey($fileId)
            ->whereHas('verification', fn ($q) => $q->where('user_id', $user->id))
            ->first() ?? throw $this->notFound();
    }

    public function readFile(IdentityVerificationFile $file): string
    {
        return $this->documents->read($file->path);
    }

    /**
     * @param  array{status?: string|null, q?: string|null, sort?: string|null, direction?: string|null}  $filters
     * @return LengthAwarePaginator<int, IdentityVerification>
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $sort = in_array($filters['sort'] ?? null, self::SORTS, true) ? $filters['sort'] : 'submitted_at';
        $direction = ($filters['direction'] ?? null) === 'asc' ? 'asc' : 'desc';
        $like = filled($filters['q'] ?? null) ? addcslashes(mb_strtolower(trim((string) $filters['q'])), '%_\\').'%' : null;

        return IdentityVerification::query()
            ->with(['user', 'reviewer'])
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($like, fn ($q) => $q->whereHas('user', fn ($u) => $u->withTrashed()->where(fn ($w) => $w
                ->where('username', 'like', $like)->orWhere('email', 'like', $like)->orWhere('first_name', 'like', $like)->orWhere('last_name', 'like', $like))))
            ->orderBy($sort, $direction)->orderBy('id', $direction)
            ->paginate($perPage)->withQueryString();
    }

    public function showForStaff(AdminUser $admin, int $id): IdentityVerification
    {
        $verification = IdentityVerification::query()->with(['user.profile', 'reviewer', 'files'])->find($id) ?? throw $this->notFound();
        $this->audit->record('identity.viewed', $admin, $verification);

        return $verification;
    }

    public function staffFile(AdminUser $admin, int $verificationId, int $fileId): IdentityVerificationFile
    {
        $file = IdentityVerificationFile::query()->with('verification')->where('identity_verification_id', $verificationId)->find($fileId) ?? throw $this->notFound();
        $this->audit->record('identity.document_viewed', $admin, $file->verification, ['kind' => $file->kind->value]);

        return $file;
    }

    /** @return list<IdentityVerification> history for a user, newest first (staff user detail). */
    public function historyFor(int $userId): array
    {
        return IdentityVerification::query()->with('reviewer')->where('user_id', $userId)->orderByDesc('id')->get()->all();
    }

    public function approve(AdminUser $admin, int $id): IdentityVerification
    {
        return $this->decide($admin, $id, IdentityStatus::Approved, null);
    }

    public function reject(AdminUser $admin, int $id, string $reason): IdentityVerification
    {
        return $this->decide($admin, $id, IdentityStatus::Rejected, $reason);
    }

    private function decide(AdminUser $admin, int $id, IdentityStatus $outcome, ?string $reason): IdentityVerification
    {
        return DB::transaction(function () use ($admin, $id, $outcome, $reason): IdentityVerification {
            $verification = IdentityVerification::query()->lockForUpdate()->find($id) ?? throw $this->notFound();
            if ($verification->status !== IdentityStatus::Pending) {
                throw ApiException::conflict('This verification has already been decided.', 'IDENTITY_ALREADY_DECIDED');
            }

            $verification->forceFill([
                'status' => $outcome,
                'reviewed_by_admin_user_id' => $admin->id,
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ])->save();

            $user = User::withTrashed()->lockForUpdate()->findOrFail($verification->user_id);
            if ($outcome === IdentityStatus::Approved) {
                $user->forceFill(['identity_verified_at' => now()])->save();
            }

            $this->audit->record('identity.'.$outcome->value, $admin, $verification, ['user_id' => $user->id]);
            $user->notify(new IdentityDecisionNotification($outcome === IdentityStatus::Approved, $reason));

            return $verification->load(['user.profile', 'reviewer', 'files']);
        });
    }

    private function assertCanSubmit(User $user): void
    {
        if ($user->identity_verified_at !== null) {
            throw ApiException::conflict('Your identity is already verified.', 'IDENTITY_ALREADY_VERIFIED');
        }
        if (IdentityVerification::query()->where('user_id', $user->id)->where('status', IdentityStatus::Pending)->exists()) {
            throw ApiException::conflict('Your documents are already waiting for review.', 'IDENTITY_PENDING');
        }
    }

    /** Active staff who may review: explicit `identity.review` holders plus super-admins. */
    private function reviewers(): Collection
    {
        return AdminUser::query()
            ->where('is_active', true)
            ->whereHas('roles', fn ($r) => $r->where('is_active', true)->where(fn ($w) => $w
                ->where('name', Role::SUPER_ADMIN)
                ->orWhereHas('permissions', fn ($p) => $p->where('name', AdminPermissions::IDENTITY_REVIEW))))
            ->get();
    }

    private function notFound(): ApiException
    {
        return new ApiException('Resource not found.', 'NOT_FOUND', Response::HTTP_NOT_FOUND);
    }
}

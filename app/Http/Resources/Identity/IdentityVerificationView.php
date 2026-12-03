<?php

declare(strict_types=1);

namespace App\Http\Resources\Identity;

use App\Models\Identity\IdentityVerification;
use App\Models\Identity\IdentityVerificationFile;
use App\Services\User\ProfileService;

/**
 * Explicit shapes for identity data. Personal fields are emitted only here:
 * to the owner (their own case) or to staff holding `identity.review`.
 * File paths are never exposed; images stream through authorized endpoints.
 */
final class IdentityVerificationView
{
    /** @return array<string, mixed> */
    public static function forOwner(IdentityVerification $v): array
    {
        return self::base($v) + [
            'details' => self::details($v),
            'files' => array_map(static fn (IdentityVerificationFile $f): array => [
                'id' => $f->id, 'kind' => $f->kind->value, 'url' => '/api/v1/user/identity-verification/files/'.$f->id,
            ], $v->files->all()),
        ];
    }

    /** @return array<string, mixed> */
    public static function forStaffList(IdentityVerification $v): array
    {
        return self::base($v) + [
            'user' => self::user($v),
            'reviewer' => $v->reviewer ? ['id' => $v->reviewer->id, 'name' => trim($v->reviewer->first_name.' '.$v->reviewer->last_name)] : null,
        ];
    }

    /** @return array<string, mixed> */
    public static function forStaff(IdentityVerification $v): array
    {
        return self::forStaffList($v) + [
            'details' => self::details($v),
            'files' => array_map(static fn (IdentityVerificationFile $f): array => [
                'id' => $f->id, 'kind' => $f->kind->value, 'size_bytes' => $f->size_bytes,
                'url' => '/api/v1/admin/identity-verifications/'.$v->id.'/files/'.$f->id,
            ], $v->files->all()),
        ];
    }

    /** @return array<string, mixed> */
    private static function base(IdentityVerification $v): array
    {
        return [
            'id' => $v->id,
            'status' => $v->status->value,
            'document_type' => $v->document_type->value,
            'submitted_at' => $v->submitted_at?->toIso8601ZuluString(),
            'reviewed_at' => $v->reviewed_at?->toIso8601ZuluString(),
            'rejection_reason' => $v->rejection_reason,
        ];
    }

    /** @return array<string, mixed> */
    private static function details(IdentityVerification $v): array
    {
        return [
            'document_number' => $v->document_number,
            'issuing_district' => $v->issuing_district,
            'date_of_birth' => $v->date_of_birth,
            'father_name' => $v->father_name,
            'mother_name' => $v->mother_name,
            'grandfather_name' => $v->grandfather_name,
            'spouse_name' => $v->spouse_name,
            'emergency_contact_name' => $v->emergency_contact_name,
            'emergency_contact_relation' => $v->emergency_contact_relation,
            'emergency_contact_phone' => $v->emergency_contact_phone,
        ];
    }

    /** @return array<string, mixed>|null */
    private static function user(IdentityVerification $v): ?array
    {
        $u = $v->user;

        return $u ? [
            'id' => $u->id,
            'username' => $u->username,
            'name' => trim($u->first_name.' '.($u->middle_name ? $u->middle_name.' ' : '').$u->last_name),
            'email' => $u->email,
            'mobile' => $u->mobile,
            'avatar_url' => ProfileService::avatarUrl($u->image),
            'is_active' => (bool) $u->is_active,
            'identity_verified_at' => $u->identity_verified_at?->toIso8601ZuluString(),
            'registered_at' => $u->created_at?->toIso8601ZuluString(),
        ] : null;
    }
}

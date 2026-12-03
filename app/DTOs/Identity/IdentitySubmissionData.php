<?php

declare(strict_types=1);

namespace App\DTOs\Identity;

use App\Enums\Identity\IdentityDocumentType;
use App\Support\Validation\PhoneNumber;
use Illuminate\Http\UploadedFile;

/** Validated identity submission. Personal values are #[SensitiveParameter] so they never appear in traces. */
final readonly class IdentitySubmissionData
{
    public function __construct(
        public IdentityDocumentType $documentType,
        #[\SensitiveParameter] public string $documentNumber,
        #[\SensitiveParameter] public ?string $issuingDistrict,
        #[\SensitiveParameter] public string $dateOfBirth,
        #[\SensitiveParameter] public string $fatherName,
        #[\SensitiveParameter] public string $motherName,
        #[\SensitiveParameter] public string $grandfatherName,
        #[\SensitiveParameter] public ?string $spouseName,
        #[\SensitiveParameter] public string $emergencyContactName,
        public string $emergencyContactRelation,
        #[\SensitiveParameter] public string $emergencyContactPhone,
        #[\SensitiveParameter] public string $mobile,
        public UploadedFile $documentFront,
        public ?UploadedFile $documentBack,
        public UploadedFile $selfie,
    ) {}

    /**
     * @param  array<string, mixed>  $d
     * @param  array<string, UploadedFile|null>  $files
     */
    public static function fromArray(array $d, array $files): self
    {
        $text = static fn (string $k): ?string => filled($d[$k] ?? null) ? trim((string) $d[$k]) : null;

        return new self(
            documentType: IdentityDocumentType::from((string) $d['document_type']),
            documentNumber: (string) $text('document_number'),
            issuingDistrict: $text('issuing_district'),
            dateOfBirth: (string) $text('date_of_birth'),
            fatherName: (string) $text('father_name'),
            motherName: (string) $text('mother_name'),
            grandfatherName: (string) $text('grandfather_name'),
            spouseName: $text('spouse_name'),
            emergencyContactName: (string) $text('emergency_contact_name'),
            emergencyContactRelation: (string) $text('emergency_contact_relation'),
            emergencyContactPhone: (string) PhoneNumber::normalize($text('emergency_contact_phone')),
            mobile: (string) PhoneNumber::normalize($text('mobile')),
            documentFront: $files['document_front'],
            documentBack: $files['document_back'] ?? null,
            selfie: $files['selfie'],
        );
    }
}

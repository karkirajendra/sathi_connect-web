<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Identity verification (owner decision 2026-12-03, deviates from blueprint
 * §1.2 which excluded document uploads — see docs/identity-verification.md).
 *
 * - `users.identity_verified_at` is the fast gate for participation.
 * - Each submission is one `identity_verifications` row; history is kept.
 *   Personal fields (document number, date of birth, family names, emergency
 *   contact) are encrypted by the model (`encrypted` casts) and stored as text.
 * - Document images live on the private, never-served `identity` disk,
 *   encrypted at rest; only metadata is stored here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->timestamp('identity_verified_at')->nullable()->after('email_verified_at');
            $table->index('identity_verified_at');
        });

        Schema::create('identity_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->string('document_type', 30);
            $table->text('document_number');
            $table->text('issuing_district')->nullable();
            $table->text('date_of_birth');
            $table->text('father_name');
            $table->text('mother_name');
            $table->text('grandfather_name');
            $table->text('spouse_name')->nullable();
            $table->text('emergency_contact_name');
            $table->string('emergency_contact_relation', 40);
            $table->text('emergency_contact_phone');
            $table->timestamp('submitted_at');
            $table->foreignId('reviewed_by_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 500)->nullable();
            $table->timestamps();

            $table->index(['status', 'submitted_at']);
            $table->index(['user_id', 'id']);
        });

        SchemaConstraints::check('identity_verifications', 'identity_verifications_status_chk', SchemaConstraints::in('status', ['pending', 'approved', 'rejected']));
        SchemaConstraints::check('identity_verifications', 'identity_verifications_doc_type_chk', SchemaConstraints::in('document_type', ['citizenship', 'national_id', 'passport', 'driving_licence']));
        SchemaConstraints::check('identity_verifications', 'identity_verifications_review_chk',
            "(`status` = 'pending' AND `reviewed_at` IS NULL) OR (`status` <> 'pending' AND `reviewed_at` IS NOT NULL AND `reviewed_by_admin_user_id` IS NOT NULL)");
        SchemaConstraints::check('identity_verifications', 'identity_verifications_reason_chk',
            "`status` <> 'rejected' OR `rejection_reason` IS NOT NULL");

        Schema::create('identity_verification_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('identity_verification_id')->constrained('identity_verifications')->cascadeOnDelete();
            $table->string('kind', 30);
            $table->string('path', 255);
            $table->string('mime', 40);
            $table->unsignedInteger('size_bytes');
            $table->timestamps();

            $table->unique(['identity_verification_id', 'kind']);
        });

        SchemaConstraints::check('identity_verification_files', 'identity_verification_files_kind_chk', SchemaConstraints::in('kind', ['document_front', 'document_back', 'selfie']));
    }

    public function down(): void
    {
        Schema::dropIfExists('identity_verification_files');
        Schema::dropIfExists('identity_verifications');
        Schema::table('users', function (Blueprint $table): void {
            $table->dropIndex(['identity_verified_at']);
            $table->dropColumn('identity_verified_at');
        });
    }
};

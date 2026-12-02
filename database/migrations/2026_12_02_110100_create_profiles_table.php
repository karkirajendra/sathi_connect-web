<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1B — one profile per public user. Discovery is opt-in
 * (`discovery_enabled=false`). The location is a public catalog area, never a
 * home address. Budget is integer minor units (paisa).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained('users')->restrictOnDelete();
            $table->string('bio', 500)->nullable();
            $table->foreignId('location_id')->nullable()->constrained('locations')->restrictOnDelete();
            $table->string('timezone', 64)->default('Asia/Kathmandu');
            $table->timestamp('adult_confirmed_at')->nullable();
            $table->string('experience_level', 20)->nullable();
            $table->boolean('discovery_enabled')->default(false);
            $table->boolean('show_area')->default(false);
            $table->decimal('preferred_radius_km', 5, 2)->default(3);
            $table->unsignedBigInteger('budget_max_minor')->nullable();
            $table->char('currency', 3)->default('NPR');
            $table->timestamps();

            $table->index(['location_id', 'discovery_enabled']);
            $table->index('discovery_enabled');
        });

        SchemaConstraints::check('profiles', 'profiles_radius_chk', '`preferred_radius_km` > 0 AND `preferred_radius_km` <= 50');
        SchemaConstraints::check('profiles', 'profiles_experience_chk', SchemaConstraints::in('experience_level', ['beginner', 'intermediate', 'advanced'], nullable: true));
    }

    public function down(): void
    {
        Schema::dropIfExists('profiles');
    }
};

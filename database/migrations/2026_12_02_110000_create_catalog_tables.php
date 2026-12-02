<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Batch 1B — administrator-maintained catalogs: public meeting locations,
 * interests and activity categories. Catalog rows are archived via
 * `is_active`, never hard-deleted while referenced (RESTRICT FKs downstream).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('locations', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 150)->unique();
            $table->string('district', 100);
            $table->decimal('latitude', 9, 6);
            $table->decimal('longitude', 9, 6);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->foreignId('updated_by_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['is_active', 'district']);
        });

        SchemaConstraints::check('locations', 'locations_latitude_chk', '`latitude` BETWEEN -90 AND 90');
        SchemaConstraints::check('locations', 'locations_longitude_chk', '`longitude` BETWEEN -180 AND 180');

        Schema::create('interests', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->foreignId('updated_by_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestamps();

            $table->index('is_active');
        });

        Schema::create('activity_categories', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 100)->unique();
            // Immutable once used (service rule); drives local/trip/ride workflows.
            $table->string('kind', 20);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->foreignId('updated_by_admin_user_id')->nullable()->constrained('admin_users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['kind', 'is_active']);
        });

        SchemaConstraints::check('activity_categories', 'activity_categories_kind_chk', SchemaConstraints::in('kind', ['local', 'trip', 'ride']));
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_categories');
        Schema::dropIfExists('interests');
        Schema::dropIfExists('locations');
    }
};

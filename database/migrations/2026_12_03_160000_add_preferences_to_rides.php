<?php

declare(strict_types=1);

use App\Support\Database\SchemaConstraints;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ride options members expect from carpool apps: instant booking, vehicle
 * details (model, colour, last digits of the plate — shown only to the driver
 * and confirmed passengers), smoking / pets / luggage / quiet-ride
 * preferences. Additive with safe defaults; existing rides keep working.
 * Also indexes stops by (location, time) for the proximity search.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rides', function (Blueprint $table): void {
            $table->boolean('instant_booking')->default(false)->after('passenger_seats');
            $table->string('vehicle_model', 60)->nullable()->after('vehicle_type');
            $table->string('vehicle_colour', 30)->nullable()->after('vehicle_model');
            $table->string('plate_suffix', 4)->nullable()->after('vehicle_colour');
            $table->boolean('smoking_allowed')->default(false)->after('instant_booking');
            $table->boolean('pets_allowed')->default(false)->after('smoking_allowed');
            $table->string('luggage', 10)->default('small')->after('pets_allowed');
            $table->boolean('quiet_ride')->default(false)->after('luggage');
        });

        SchemaConstraints::check('rides', 'rides_luggage_chk', SchemaConstraints::in('luggage', ['none', 'small', 'medium', 'large']));
        SchemaConstraints::check('rides', 'rides_plate_suffix_chk', "`plate_suffix` IS NULL OR `plate_suffix` REGEXP '^[0-9]{2,4}$'");

        Schema::table('ride_stops', function (Blueprint $table): void {
            $table->index(['location_id', 'estimated_at'], 'ride_stops_location_time_idx');
        });
    }

    public function down(): void
    {
        Schema::table('ride_stops', function (Blueprint $table): void {
            $table->dropIndex('ride_stops_location_time_idx');
        });
        SchemaConstraints::drop('rides', 'rides_plate_suffix_chk');
        SchemaConstraints::drop('rides', 'rides_luggage_chk');
        Schema::table('rides', function (Blueprint $table): void {
            $table->dropColumn(['instant_booking', 'vehicle_model', 'vehicle_colour', 'plate_suffix', 'smoking_allowed', 'pets_allowed', 'luggage', 'quiet_ride']);
        });
    }
};

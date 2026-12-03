<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Share my trip" links for a trusted contact. Only the SHA-256 of the token is
 * stored; one link per member per ride (sharing again replaces it). Links
 * stop working 6 hours after the planned arrival, or when revoked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('trip_shares', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('ride_id')->constrained('rides')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->unique(['ride_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_shares');
    }
};

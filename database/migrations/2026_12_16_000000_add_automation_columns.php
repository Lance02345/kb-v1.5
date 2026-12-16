<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('updates_opted_out_at')->nullable();
        });

        Schema::table('listings', function (Blueprint $table) {
            $table->string('review_reason', 500)->nullable();
            $table->timestamp('availability_asked_at')->nullable();
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->unsignedInteger('views_last_report')->nullable();
        });

        Schema::table('favourites', function (Blueprint $table) {
            $table->decimal('last_seen_price', 14, 2)->nullable();
        });

        Schema::create('vehicle_photo_hashes', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('vehicle_id')->index();
            $table->char('hash', 40)->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicle_photo_hashes');
        Schema::table('favourites', fn (Blueprint $table) => $table->dropColumn('last_seen_price'));
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn('views_last_report'));
        Schema::table('listings', fn (Blueprint $table) => $table->dropColumn(['review_reason', 'availability_asked_at']));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('updates_opted_out_at'));
    }
};

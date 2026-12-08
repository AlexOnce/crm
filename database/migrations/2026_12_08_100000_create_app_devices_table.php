<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('app_devices', function (Blueprint $table) {
            $table->id();
            $table->string('extension', 30)->unique();
            $table->string('ci', 30)->nullable()->index();
            $table->string('ci_normalized', 30)->nullable()->index();
            $table->string('display_name', 150)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email', 150)->nullable();
            $table->text('fcm_token')->nullable();
            $table->string('platform', 20)->default('android');
            $table->string('app_version', 40)->nullable();
            $table->string('device_model', 100)->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('app_devices');
    }
};

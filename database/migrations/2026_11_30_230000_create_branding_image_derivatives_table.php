<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('branding_image_derivatives', function (Blueprint $table): void {
            $table->id();
            $table->string('slot', 32);
            $table->string('version', 16);
            $table->string('profile', 24);
            $table->string('source_path');
            $table->char('source_sha256', 64);
            $table->unsignedInteger('source_bytes');
            $table->string('status', 40);
            $table->string('derivative_path')->nullable();
            $table->char('derivative_sha256', 64)->nullable();
            $table->unsignedInteger('derivative_bytes')->nullable();
            $table->unsignedInteger('width')->nullable();
            $table->unsignedInteger('height')->nullable();
            $table->timestamp('updated_at');
            $table->unique(['slot', 'version', 'profile'], 'branding_slot_version_profile_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('branding_image_derivatives');
    }
};

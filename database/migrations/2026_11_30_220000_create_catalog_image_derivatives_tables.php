<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_image_derivatives', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('category_id')->constrained('categories')->cascadeOnDelete();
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
            $table->unique(['category_id', 'version', 'profile'], 'cid_image_version_profile_unique');
        });

        Schema::create('brand_image_derivatives', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('brand_id')->constrained('brands')->cascadeOnDelete();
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
            $table->unique(['brand_id', 'version', 'profile'], 'bid_image_version_profile_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brand_image_derivatives');
        Schema::dropIfExists('category_image_derivatives');
    }
};

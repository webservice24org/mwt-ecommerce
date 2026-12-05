<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_backfill_runs', function (Blueprint $table): void {
            $table->char('id', 64)->primary();
            $table->boolean('window_complete');
            $table->unsignedInteger('scanned_owners');
            $table->timestamp('created_at');
        });
        Schema::create('image_backfill_items', function (Blueprint $table): void {
            $table->id();
            $table->char('run_id', 64);
            $table->foreign('run_id')->references('id')->on('image_backfill_runs')->cascadeOnDelete();
            $table->char('work_key', 64);
            $table->string('module', 32);
            $table->string('owner_identity', 32);
            $table->unsignedBigInteger('parent_id')->nullable();
            $table->unsignedSmallInteger('estimated_profiles');
            $table->char('token', 32)->nullable();
            $table->string('state', 16);
            $table->timestamp('updated_at');
            $table->unique(['run_id', 'work_key'], 'image_backfill_run_work_unique');
            $table->index(['run_id', 'state', 'work_key'], 'image_backfill_run_state_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_backfill_items');
        Schema::dropIfExists('image_backfill_runs');
    }
};

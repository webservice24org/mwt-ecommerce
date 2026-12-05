<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('image_derivative_work', function (Blueprint $table): void {
            $table->char('work_key', 64)->primary();
            $table->char('token', 32);
            $table->string('state', 16);
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('image_derivative_work');
    }
};

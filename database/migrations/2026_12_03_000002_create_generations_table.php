<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generations', function (Blueprint $table) {
            $table->uuid('id')->primary();

            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->uuid('retry_of')->nullable();
            $table->unsignedSmallInteger('attempt')->default(1);

            $table->string('provider_id')->nullable()->unique();

            $table->text('prompt');
            $table->string('size', 9);
            $table->string('quality', 8);
            $table->jsonb('reference_images')->default('[]');

            $table->string('status', 12)->default('waiting');

            $table->jsonb('usage')->nullable();
            $table->jsonb('rates')->nullable();

            $table->decimal('quote_min_cost_usd', 20, 9)->default(0);
            $table->decimal('quote_cost_usd', 20, 9)->default(0);
            $table->decimal('quote_max_cost_usd', 20, 9)->default(0);
            $table->decimal('quote_min_price_usd', 20, 9)->default(0);
            $table->decimal('quote_price_usd', 20, 9)->default(0);
            $table->decimal('quote_max_price_usd', 20, 9)->default(0);

            $table->decimal('held_usd', 20, 9)->default(0);
            $table->decimal('provider_cost_usd', 20, 9)->nullable();
            $table->decimal('price_usd', 20, 9)->nullable();

            $table->text('image_url')->nullable();
            $table->timestampTz('image_url_expires_at')->nullable();

            $table->string('error_code', 64)->nullable();
            $table->text('error_message')->nullable();

            $table->timestampTz('submit_reserved_at')->nullable();
            $table->unsignedSmallInteger('submit_attempts')->default(0);

            $table->timestampTz('submitted_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('charged_at')->nullable();

            $table->timestampsTz();

            $table->index(['user_id', 'created_at']);
            $table->index(['status', 'submitted_at']);
            $table->index(['status', 'submit_reserved_at']);
        });

        // Added after the primary key exists; Postgres rejects a self
        // reference created in the same statement.
        Schema::table('generations', function (Blueprint $table) {
            $table->foreign('retry_of')->references('id')->on('generations')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generations');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('credit_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);
            $table->decimal('amount_usd', 20, 9);
            $table->decimal('balance_after_usd', 20, 9);
            $table->foreignUuid('generation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestampTz('created_at');

            $table->index(['user_id', 'id']);

            // One hold, one release and one charge per generation. Postgres
            // treats NULLs as distinct, so non-generation rows are unaffected.
            $table->unique(['generation_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_transactions');
    }
};

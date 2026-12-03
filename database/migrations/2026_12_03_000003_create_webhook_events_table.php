<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider_event_id')->unique();
            $table->string('type', 40);
            $table->foreignUuid('generation_id')->nullable()->constrained()->nullOnDelete();
            $table->string('provider_generation_id')->nullable()->index();
            $table->jsonb('payload');
            $table->unsignedSmallInteger('delivery_attempt')->nullable();
            $table->string('apply_result', 16)->nullable();
            $table->timestampTz('received_at');
            $table->timestampTz('applied_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_events');
    }
};

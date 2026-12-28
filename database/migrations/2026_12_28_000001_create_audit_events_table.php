<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_events', function (Blueprint $table): void {
            $table->id();
            $table->string('module', 40);
            $table->string('action', 40);
            $table->string('actor_type', 16)->nullable();
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('actor_name')->nullable();
            $table->unsignedBigInteger('subject_id');
            $table->string('subject_label');
            $table->json('details')->nullable();
            $table->dateTime('occurred_at');
            $table->boolean('historical')->default(false);
            $table->index(['occurred_at', 'id']);
            $table->index(['module', 'action', 'occurred_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_events');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clients', function (Blueprint $table): void {
            $table->uuid('whatsapp_consent_id')->nullable();
            $table->timestamp('whatsapp_opted_in_at')->nullable();
        });

        Schema::create('client_whatsapp_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->uuid('consent_id');
            $table->string('type', 32);
            $table->unsignedBigInteger('subject_id');
            $table->date('appointment_date')->nullable();
            $table->unsignedInteger('turn_number')->nullable();
            $table->string('status', 16)->default('pending');
            $table->string('provider_message_id')->nullable();
            $table->unsignedInteger('provider_error_code')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->timestamps();
            $table->index(['status', 'next_attempt_at', 'id']);
            $table->index(['client_id', 'subject_id', 'type', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_whatsapp_messages');

        Schema::table('clients', function (Blueprint $table): void {
            $table->dropColumn(['whatsapp_consent_id', 'whatsapp_opted_in_at']);
        });
    }
};

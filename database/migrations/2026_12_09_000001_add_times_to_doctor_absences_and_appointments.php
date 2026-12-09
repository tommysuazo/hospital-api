<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('doctor_unavailabilities', function (Blueprint $table): void {
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
        });

        Schema::table('appointments', function (Blueprint $table): void {
            $table->time('appointment_time')->nullable();
            $table->index(['doctor_id', 'appointment_date', 'appointment_time'], 'appointments_doctor_date_time_index');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table): void {
            $table->dropIndex('appointments_doctor_date_time_index');
            $table->dropColumn('appointment_time');
        });

        Schema::table('doctor_unavailabilities', function (Blueprint $table): void {
            $table->dropColumn(['start_time', 'end_time']);
        });
    }
};

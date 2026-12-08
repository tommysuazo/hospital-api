<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('roles', function (Blueprint $table): void {
            $table->string('label')->nullable();
        });

        Schema::table('permissions', function (Blueprint $table): void {
            $table->string('label')->nullable();
            $table->string('module')->nullable();
            $table->text('description')->nullable();
        });

        DB::table('permissions')->insertOrIgnore([
            'name' => 'permissions.create',
            'guard_name' => 'web',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('permissions', function (Blueprint $table): void {
            $table->dropColumn(['label', 'module', 'description']);
        });

        Schema::table('roles', function (Blueprint $table): void {
            $table->dropColumn('label');
        });
    }
};

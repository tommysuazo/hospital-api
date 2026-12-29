<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('profile_photo')->nullable());

        DB::table('users')->whereExists(
            DB::table('doctors')->whereColumn('doctors.user_id', 'users.id')->whereNotNull('doctors.picture')
        )->update([
            'profile_photo' => DB::raw('(select doctors.picture from doctors where doctors.user_id = users.id)'),
        ]);

        Schema::table('doctors', fn (Blueprint $table) => $table->dropColumn('picture'));
    }

    public function down(): void
    {
        Schema::table('doctors', fn (Blueprint $table) => $table->string('picture')->nullable());

        DB::table('doctors')->whereNotNull('user_id')->update([
            'picture' => DB::raw('(select users.profile_photo from users where users.id = doctors.user_id)'),
        ]);

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('profile_photo'));
    }
};

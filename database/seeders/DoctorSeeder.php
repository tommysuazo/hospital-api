<?php

namespace Database\Seeders;

use App\Models\Doctor;
use App\Models\MedicalArea;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;

class DoctorSeeder extends Seeder
{
    public function run(): void
    {
        $count = max(0, (int) config('seeding.doctor_count', 40));
        $existing = Doctor::query()
            ->where('is_active', true)
            ->whereHas('user', fn ($query) => $query->where('is_active', true))
            ->count();
        $remaining = $count - $existing;

        if ($remaining <= 0) {
            return;
        }

        if (! MedicalArea::query()->where('is_active', true)->exists()) {
            $this->call(MedicalAreaSeeder::class);
        }

        if (! Role::query()->where('name', 'doctor')->where('guard_name', 'web')->exists()) {
            $this->call(RoleAndPermissionSeeder::class);
        }

        DB::transaction(function () use ($remaining): void {
            $usedEmails = User::withTrashed()->where('email', 'like', 'doctor%@example.test')->pluck('email')->flip();

            for ($number = 1; $remaining > 0; $number++) {
                $email = "doctor{$number}@example.test";

                if ($usedEmails->has($email)) {
                    continue;
                }

                $doctor = Doctor::factory()->withDirectoryRelations()->create([
                    'user_id' => User::factory()->state(['email' => $email]),
                ]);
                $doctor->user->syncRoles(['doctor']);
                $remaining--;
            }
        });
    }
}

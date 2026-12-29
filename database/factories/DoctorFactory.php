<?php

namespace Database\Factories;

use App\Enums\DayOfWeekEnum;
use App\Models\Doctor;
use App\Models\DoctorSchedule;
use App\Models\DoctorTranslation;
use App\Models\DoctorUnavailability;
use App\Models\MedicalArea;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Doctor>
 */
class DoctorFactory extends Factory
{
    private const MALE_PICTURES = [
        '/images/doctors/doctor-01.jpg',
        '/images/doctors/doctor-02.jpg',
    ];

    private const FEMALE_PICTURES = [
        '/images/doctors/doctor-03.jpg',
        '/images/doctors/doctor-04.jpg',
    ];

    public function configure(): static
    {
        return $this->afterCreating(function (Doctor $doctor): void {
            $user = $doctor->user;
            if ($user === null || $user->profile_photo !== null) {
                return;
            }

            $pictures = match ($user->gender) {
                'male' => self::MALE_PICTURES,
                'female' => self::FEMALE_PICTURES,
                default => [...self::MALE_PICTURES, ...self::FEMALE_PICTURES],
            };

            $user->forceFill(['profile_photo' => fake()->randomElement($pictures)])->save();
        });
    }

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'user_id' => null,
            'consulting_room' => fake()->bothify('##'),
            'phone_extension' => fake()->numerify('####'),
            'is_active' => true,
        ];
    }

    public function withDirectoryRelations(): static
    {
        return $this
            ->state(fn (): array => [
                'user_id' => User::factory(),
            ])
            ->afterCreating(function (Doctor $doctor): void {
                $medicalAreas = MedicalArea::query()
                    ->where('is_active', true)
                    ->with('translations')
                    ->inRandomOrder()
                    ->limit(fake()->numberBetween(1, 2))
                    ->get();

                $doctor->medicalAreas()->sync($medicalAreas->modelKeys());
                $areaNames = $medicalAreas->first()?->translations->pluck('name', 'locale');

                foreach (['es', 'en'] as $locale) {
                    $areaName = $areaNames?->get($locale);
                    $title = match ($locale) {
                        'es' => $areaName ? "Especialista en {$areaName}" : 'Especialista en atención médica',
                        'en' => $areaName ? "Specialist in {$areaName}" : 'Medical specialist',
                    };

                    DoctorTranslation::factory()
                        ->for($doctor)
                        ->create([
                            'locale' => $locale,
                            'title' => $title,
                            'professional_summary' => fake(
                                $locale === 'es' ? 'es_ES' : 'en_US'
                            )->paragraphs(2, true),
                        ]);
                }

                $availableDays = fake()->randomElements(
                    array_column(DayOfWeekEnum::cases(), 'value'),
                    fake()->numberBetween(2, 4)
                );

                foreach ($availableDays as $dayOfWeek) {
                    DoctorSchedule::factory()
                        ->for($doctor)
                        ->create(['day_of_week' => $dayOfWeek]);
                }

                DoctorUnavailability::factory()
                    ->for($doctor)
                    ->create();
            });
    }
}

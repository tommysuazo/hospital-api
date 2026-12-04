<?php

namespace App\Services;

use App\Enums\LocaleEnum;
use App\Exceptions\KnownException;
use App\Models\Doctor;
use App\Repositories\DoctorRepository;
use App\Repositories\MedicalAreaRepository;
use App\Repositories\UserRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

class DoctorService
{
    private const PHOTO_URL_PREFIX = '/storage/';

    public function __construct(
        private readonly DoctorRepository $doctors,
        private readonly MedicalAreaRepository $medicalAreas,
        private readonly UserRepository $users,
    ) {}

    public function list(array $filters): LengthAwarePaginator
    {
        return $this->doctors->paginateForStaff($filters);
    }

    public function details(Doctor $doctor): Doctor
    {
        return $this->doctors->loadStaffDetails($doctor);
    }

    public function medicalAreas(): Collection
    {
        return $this->medicalAreas->getStaffOptions();
    }

    public function save(array $data, ?Doctor $existing = null): Doctor
    {
        $disk = Storage::disk('public');
        $uploadedPath = null;
        $oldPhoto = null;

        try {
            $doctor = DB::transaction(function () use ($existing, $data, $disk, &$uploadedPath, &$oldPhoto): Doctor {
                if ($existing) {
                    $doctor = $this->doctors->lockForManagement($existing);
                    if ($doctor->user) {
                        $this->users->updateProfile($doctor->user, $data);
                    }
                } else {
                    $doctor = $this->doctors->createForStaff($this->users->createDoctorAccount($data)->id);
                }

                $profile = $data;
                if (isset($data['photo'])) {
                    $path = $disk->putFile("doctors/{$doctor->uuid}", $data['photo']);
                    if ($path === false) {
                        throw new KnownException('No pudimos guardar la foto del doctor. Inténtalo de nuevo.');
                    }

                    $uploadedPath = $path;
                    $profile['picture'] = self::PHOTO_URL_PREFIX.$path;
                } elseif ($data['remove_photo'] ?? false) {
                    $profile['picture'] = null;
                }

                if (array_key_exists('picture', $profile)) {
                    $oldPhoto = $doctor->picture;
                }

                $this->doctors->updateProfile($doctor, $profile);
                if (array_key_exists('medical_area_ids', $data)) {
                    $this->doctors->syncMedicalAreas($doctor, $data['medical_area_ids'] ?? []);
                }
                $this->updateTranslations($doctor, $data);

                return $doctor;
            });
        } catch (Throwable $exception) {
            if ($uploadedPath !== null) {
                $disk->delete($uploadedPath);
            }

            throw $exception;
        }

        if ($oldPhoto && str_starts_with($oldPhoto, self::PHOTO_URL_PREFIX."doctors/{$doctor->uuid}/")) {
            $disk->delete(substr($oldPhoto, strlen(self::PHOTO_URL_PREFIX)));
        }

        return $doctor;
    }

    public function setActive(Doctor $doctor, bool $active): void
    {
        DB::transaction(function () use ($doctor, $active): void {
            $this->doctors->updateStatus($this->doctors->lockForManagement($doctor), $active);
        });
    }

    private function updateTranslations(Doctor $doctor, array $data): void
    {
        foreach (LocaleEnum::cases() as $locale) {
            $values = [];
            foreach (['titles' => 'title', 'summaries' => 'professional_summary'] as $field => $attribute) {
                if (array_key_exists($locale->value, $data[$field] ?? [])) {
                    $values[$attribute] = $data[$field][$locale->value];
                }
            }

            if ($values !== []) {
                $this->doctors->updateTranslation($doctor, $locale->value, $values);
            }
        }
    }
}

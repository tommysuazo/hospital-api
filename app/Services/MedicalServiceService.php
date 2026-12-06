<?php

namespace App\Services;

use App\Enums\LocaleEnum;
use App\Exceptions\KnownException;
use App\Models\MedicalService;
use App\Repositories\MedicalServiceCategoryRepository;
use App\Repositories\MedicalServiceRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MedicalServiceService
{
    public function __construct(
        private readonly MedicalServiceRepository $services,
        private readonly MedicalServiceCategoryRepository $categories,
    ) {}

    public function listForStaff(array $filters): LengthAwarePaginator
    {
        return $this->services->paginateForStaff($filters);
    }

    public function details(MedicalService $service): MedicalService
    {
        return $this->services->loadStaffDetails($service);
    }

    public function categoryOptions(): Collection
    {
        return $this->categories->getStaffOptions();
    }

    public function save(array $data, ?MedicalService $existing = null): MedicalService
    {
        $slug = $existing === null
            ? rtrim(Str::limit(Str::slug($data['translations']['es']['name']), 255, ''), '-')
            : null;

        if ($slug === '') {
            throw new KnownException('Escribe un nombre con letras o números para registrar el servicio.');
        }

        return DB::transaction(function () use ($data, $existing, $slug): MedicalService {
            $service = $existing ? $this->services->lockForUpdate($existing) : null;

            try {
                $service = $this->services->save($service, $data['category_id'], $data['sort_order'], $slug);
            } catch (UniqueConstraintViolationException $exception) {
                throw new KnownException('Ya existe un servicio con ese identificador.', 0, $exception);
            }

            foreach (LocaleEnum::cases() as $locale) {
                $translation = $data['translations'][$locale->value] ?? [];

                if (array_key_exists('name', $translation)) {
                    $this->services->saveTranslation($service, $locale, $translation);
                }
            }

            return $service;
        });
    }

    public function setActive(MedicalService $service, bool $active): void
    {
        DB::transaction(fn () => $this->services->updateStatus($this->services->lockForUpdate($service), $active));
    }
}

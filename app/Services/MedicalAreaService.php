<?php

namespace App\Services;

use App\Enums\LocaleEnum;
use App\Exceptions\KnownException;
use App\Models\MedicalArea;
use App\Repositories\MedicalAreaRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class MedicalAreaService
{
    public function __construct(
        private readonly MedicalAreaRepository $medicalAreaRepository,
        private readonly AuditService $audit,
    ) {}

    public function listForStaff(array $filters): LengthAwarePaginator
    {
        return $this->medicalAreaRepository->paginateForStaff($filters);
    }

    public function details(MedicalArea $medicalArea): MedicalArea
    {
        return $this->medicalAreaRepository->loadStaffDetails($medicalArea);
    }

    public function save(array $data, ?MedicalArea $existing = null): MedicalArea
    {
        return DB::transaction(function () use ($data, $existing): MedicalArea {
            $medicalArea = $existing
                ? $this->medicalAreaRepository->lockForUpdate($existing)
                : $this->createArea($data['name_es']);
            $this->medicalAreaRepository->saveName($medicalArea, LocaleEnum::Spanish, $data['name_es']);

            if (array_key_exists('name_en', $data)) {
                $this->medicalAreaRepository->saveName($medicalArea, LocaleEnum::English, $data['name_en']);
            }

            $this->audit->record('medical-areas', $existing ? 'updated' : 'created', $medicalArea->id, $data['name_es']);

            return $medicalArea;
        });
    }

    public function setActive(MedicalArea $medicalArea, bool $active): void
    {
        DB::transaction(function () use ($medicalArea, $active): void {
            $medicalArea = $this->medicalAreaRepository->lockForUpdate($medicalArea);
            if ($medicalArea->is_active !== $active) {
                $this->medicalAreaRepository->updateStatus($medicalArea, $active);
                $medicalArea = $this->medicalAreaRepository->loadStaffDetails($medicalArea);
                $name = $medicalArea->translations->firstWhere('locale', 'es')?->name ?? $medicalArea->slug;
                $this->audit->record('medical-areas', $active ? 'activated' : 'deactivated', $medicalArea->id, $name);
            }
        });
    }

    private function createArea(string $name): MedicalArea
    {
        $slug = rtrim(Str::limit(Str::slug($name), 255, ''), '-');
        if ($slug === '') {
            throw new KnownException('Escribe un nombre con letras o números para registrar el área.');
        }

        if ($this->medicalAreaRepository->hasSpanishName($name)) {
            throw new KnownException('Ya existe un área médica con ese nombre.');
        }

        try {
            return $this->medicalAreaRepository->create($slug);
        } catch (UniqueConstraintViolationException) {
            throw new KnownException('Ya existe un área médica con ese identificador.');
        }
    }

    /**
     * @return Collection<int, MedicalArea>
     */
    public function getPublicList(string $locale): Collection
    {
        return $this->medicalAreaRepository->getPublicList($locale);
    }
}

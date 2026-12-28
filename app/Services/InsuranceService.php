<?php

namespace App\Services;

use App\Exceptions\KnownException;
use App\Models\Insurance;
use App\Repositories\InsuranceRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class InsuranceService
{
    public function __construct(
        private readonly InsuranceRepository $insurances,
        private readonly AuditService $audit,
    ) {}

    public function listForStaff(array $filters): LengthAwarePaginator
    {
        return $this->insurances->paginateForStaff($filters);
    }

    public function save(array $data, ?Insurance $existing = null): Insurance
    {
        $slug = $existing?->slug ?? rtrim(Str::limit(Str::slug($data['name']), 255, ''), '-');
        if ($slug === '') {
            throw new KnownException('Escribe un nombre con letras o números para registrar el seguro.');
        }

        try {
            return DB::transaction(function () use ($data, $existing, $slug): Insurance {
                $insurance = $existing
                    ? $this->insurances->lockForUpdate($existing)
                    : new Insurance(['slug' => $slug, 'is_active' => false]);
                $oldPath = $insurance->logo_path;
                $logoPath = $oldPath;

                if (isset($data['logo'])) {
                    $logoPath = $data['logo']->store('insurances', 'public');
                    if ($logoPath === false) {
                        throw new KnownException('No se pudo guardar el logo del seguro.');
                    }

                    DB::afterRollBack(fn () => Storage::disk('public')->delete($logoPath));
                    if ($oldPath && str_starts_with($oldPath, 'insurances/')) {
                        DB::afterCommit(fn () => Storage::disk('public')->delete($oldPath));
                    }
                }

                if ($logoPath === null) {
                    throw new KnownException('Selecciona el logo de la aseguradora.');
                }

                $insurance = $this->insurances->save($insurance, $data['name'], $data['sort_order'], $logoPath);
                if (! $existing || $insurance->wasChanged()) {
                    $this->audit->record('insurances', $existing ? 'updated' : 'created', $insurance->id, $insurance->name);
                }

                return $insurance;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new KnownException('Ya existe un seguro con ese nombre o identificador.', 0, $exception);
        }
    }

    public function setActive(Insurance $insurance, bool $active): void
    {
        DB::transaction(function () use ($insurance, $active): void {
            $insurance = $this->insurances->lockForUpdate($insurance);
            if ($insurance->is_active !== $active) {
                $this->insurances->setActive($insurance, $active);
                $this->audit->record('insurances', $active ? 'activated' : 'deactivated', $insurance->id, $insurance->name);
            }
        });
    }
}

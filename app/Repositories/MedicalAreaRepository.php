<?php

namespace App\Repositories;

use App\Enums\LocaleEnum;
use App\Models\MedicalArea;
use App\Models\MedicalAreaTranslation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class MedicalAreaRepository
{
    public function paginateForStaff(array $filters): LengthAwarePaginator
    {
        $search = $filters['search'] ?? '';
        $status = $filters['status'] ?? null;
        $direction = ($filters['direction'] ?? null) === 'desc' ? 'desc' : 'asc';

        $query = MedicalArea::query()
            ->select('medical_areas.*')
            ->leftJoin('medical_area_translations as spanish', fn ($join) => $join
                ->on('spanish.medical_area_id', '=', 'medical_areas.id')->where('spanish.locale', LocaleEnum::Spanish->value))
            ->leftJoin('medical_area_translations as english', fn ($join) => $join
                ->on('english.medical_area_id', '=', 'medical_areas.id')->where('english.locale', LocaleEnum::English->value))
            ->with('translations:id,medical_area_id,locale,name')
            ->withCount('doctors')
            ->when($status !== null, fn (Builder $query) => $query->where('medical_areas.is_active', $status === 'active'))
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('spanish.name', '%'.$search.'%')
                ->orWhereLike('english.name', '%'.$search.'%')
                ->orWhereLike('medical_areas.slug', '%'.$search.'%')));

        $sort = $filters['sort'] ?? null;
        match ($sort) {
            'englishName' => $query->orderBy('english.name', $direction),
            'doctorCount' => $query->orderBy('doctors_count', $direction),
            'isActive' => $query->orderBy('medical_areas.is_active', $direction === 'asc' ? 'desc' : 'asc'),
            default => $query,
        };

        $nameDirection = $sort === 'name' ? $direction : 'asc';

        return $query->orderByRaw('COALESCE(spanish.name, english.name, medical_areas.slug) '.$nameDirection)
            ->orderBy('medical_areas.id')
            ->paginate(12)
            ->withQueryString();
    }

    public function loadStaffDetails(MedicalArea $medicalArea): MedicalArea
    {
        return $medicalArea->load('translations:id,medical_area_id,locale,name')->loadCount(['doctors', 'appointments']);
    }

    public function create(string $slug): MedicalArea
    {
        return MedicalArea::create(['slug' => $slug, 'is_active' => true]);
    }

    public function hasSpanishName(string $name): bool
    {
        $normalize = fn (string $value): string => Str::lower(Str::ascii(Str::squish($value)));
        $normalizedName = $normalize($name);

        return MedicalAreaTranslation::query()
            ->select('name')
            ->where('locale', LocaleEnum::Spanish->value)
            ->cursor()
            ->contains(fn (MedicalAreaTranslation $translation): bool => $normalize($translation->name) === $normalizedName);
    }

    public function saveName(MedicalArea $medicalArea, LocaleEnum $locale, ?string $name): void
    {
        if ($name === null) {
            $medicalArea->translations()->where('locale', $locale->value)->delete();

            return;
        }

        $medicalArea->translations()->updateOrCreate(['locale' => $locale->value], ['name' => $name]);
    }

    public function lockForUpdate(MedicalArea $medicalArea): MedicalArea
    {
        return MedicalArea::query()->lockForUpdate()->findOrFail($medicalArea->id);
    }

    public function updateStatus(MedicalArea $medicalArea, bool $active): void
    {
        $medicalArea->update(['is_active' => $active]);
    }

    /**
     * @return Builder<MedicalArea>
     */
    protected function query(): Builder
    {
        $query = MedicalArea::query();

        $query->orderBy('id');

        return $query;
    }

    /**
     * @return Collection<int, MedicalArea>
     */
    public function getPublicList(string $locale): Collection
    {
        return $this->query()
            ->select(['id', 'slug'])
            ->with([
                'translations' => fn ($query) => $query
                    ->whereIn('locale', [$locale, LocaleEnum::Spanish->value])
                    ->orderByRaw('CASE WHEN locale = ? THEN 0 ELSE 1 END', [$locale]),
            ])
            ->where('is_active', true)
            ->get();
    }

    /**
     * @return Collection<int, MedicalArea>
     */
    public function getPublicTranslatedList(): Collection
    {
        return $this->query()
            ->select(['id', 'slug'])
            ->with('translations')
            ->where('is_active', true)
            ->get();
    }

    /** @return Collection<int, MedicalArea> */
    public function getStaffOptions(bool $activeOnly = false): Collection
    {
        return $this->query()
            ->select(['id', 'slug', 'is_active'])
            ->with('translations:id,medical_area_id,locale,name')
            ->when($activeOnly, fn (Builder $query) => $query->where('is_active', true))
            ->get();
    }

    public function lockActiveIds(array $ids): array
    {
        return MedicalArea::query()->whereKey($ids)->where('is_active', true)
            ->orderBy('id')->lockForUpdate()->pluck('id')->all();
    }
}

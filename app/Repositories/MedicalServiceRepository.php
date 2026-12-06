<?php

namespace App\Repositories;

use App\Enums\LocaleEnum;
use App\Models\MedicalService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class MedicalServiceRepository
{
    public function paginateForStaff(array $filters): LengthAwarePaginator
    {
        $search = $filters['search'] ?? '';
        $category = $filters['category'] ?? null;
        $status = $filters['status'] ?? null;
        $direction = ($filters['direction'] ?? null) === 'desc' ? 'desc' : 'asc';

        $query = MedicalService::query()
            ->select('medical_services.*')
            ->leftJoin('medical_service_translations as spanish', fn ($join) => $join
                ->on('spanish.medical_service_id', '=', 'medical_services.id')->where('spanish.locale', LocaleEnum::Spanish->value))
            ->leftJoin('medical_service_translations as english', fn ($join) => $join
                ->on('english.medical_service_id', '=', 'medical_services.id')->where('english.locale', LocaleEnum::English->value))
            ->with(['translations:id,medical_service_id,locale,name', 'category.translations'])
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $match) => $match
                ->whereLike('spanish.name', '%'.$search.'%')
                ->orWhereLike('english.name', '%'.$search.'%')))
            ->when($category !== null, fn (Builder $query) => $query->where('medical_services.medical_service_category_id', $category))
            ->when($status !== null, fn (Builder $query) => $query->where('medical_services.is_active', $status === 'active'));

        match ($filters['sort'] ?? null) {
            'name' => $query->orderByRaw('COALESCE(spanish.name, english.name, medical_services.slug) '.$direction),
            'sortOrder' => $query->orderBy('medical_services.sort_order', $direction),
            'isActive' => $query->orderBy('medical_services.is_active', $direction),
            default => $query->orderBy('medical_services.sort_order'),
        };

        return $query->orderBy('medical_services.id')->paginate(12)->withQueryString();
    }

    public function loadStaffDetails(MedicalService $service): MedicalService
    {
        return $service->load(['translations', 'category.translations']);
    }

    public function lockForUpdate(MedicalService $service): MedicalService
    {
        return MedicalService::query()->lockForUpdate()->findOrFail($service->id);
    }

    public function save(?MedicalService $service, int $categoryId, int $sortOrder, ?string $slug): MedicalService
    {
        $service ??= new MedicalService(['slug' => $slug, 'is_active' => false]);
        $service->fill([
            'medical_service_category_id' => $categoryId,
            'sort_order' => $sortOrder,
        ])->save();

        return $service;
    }

    public function saveTranslation(MedicalService $service, LocaleEnum $locale, array $translation): void
    {
        if ($translation['name'] === null || $translation['name'] === '') {
            $service->translations()->where('locale', $locale->value)->delete();

            return;
        }

        $attributes = array_intersect_key($translation, ['name' => true, 'short_description' => true, 'description' => true]);
        $service->translations()->updateOrCreate(['locale' => $locale->value], $attributes);
    }

    public function updateStatus(MedicalService $service, bool $active): void
    {
        $service->update(['is_active' => $active]);
    }

    /**
     * @return Collection<int, MedicalService>
     */
    public function getPublicList(): Collection
    {
        return $this->publicQuery()
            ->select(['id', 'slug', 'sort_order'])
            ->with('translations')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();
    }

    public function findPublicBySlug(string $slug): MedicalService
    {
        return $this->publicQuery()
            ->select([
                'id',
                'medical_service_category_id',
                'slug',
                'sort_order',
            ])
            ->with([
                'translations',
                'category' => fn ($query) => $query
                    ->select(['id', 'slug'])
                    ->with('translations'),
            ])
            ->where('slug', $slug)
            ->firstOrFail();
    }

    private function publicQuery(): Builder
    {
        return MedicalService::query()
            ->where('is_active', true)
            ->whereHas('category', fn (Builder $query) => $query->where('is_active', true));
    }
}

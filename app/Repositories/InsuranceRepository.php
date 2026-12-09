<?php

namespace App\Repositories;

use App\Models\Insurance;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class InsuranceRepository
{
    public function paginateForStaff(array $filters): LengthAwarePaginator
    {
        $query = Insurance::query()
            ->when(($filters['search'] ?? '') !== '', fn (Builder $query) => $query->whereLike('name', '%'.$filters['search'].'%'))
            ->when(isset($filters['status']), fn (Builder $query) => $query->where('is_active', $filters['status'] === 'active'));

        $column = match ($filters['sort'] ?? null) {
            'name' => 'name',
            'isActive' => 'is_active',
            default => 'sort_order',
        };

        return $query->orderBy($column, $filters['direction'] ?? 'asc')->orderBy('id')->paginate(12)->withQueryString();
    }

    public function getPublicList(): Collection
    {
        return Insurance::query()->where('is_active', true)->orderBy('sort_order')->orderBy('id')->get(['id', 'name', 'logo_path']);
    }

    public function lockForUpdate(Insurance $insurance): Insurance
    {
        return Insurance::query()->lockForUpdate()->findOrFail($insurance->id);
    }

    public function findBySlug(string $slug): ?Insurance
    {
        return Insurance::query()->where('slug', $slug)->first();
    }

    public function createSeeded(string $slug, string $name, string $logoPath, int $order): void
    {
        Insurance::query()->firstOrCreate(['slug' => $slug], [
            'name' => $name,
            'logo_path' => $logoPath,
            'sort_order' => $order,
            'is_active' => true,
        ]);
    }

    public function save(Insurance $insurance, string $name, int $order, string $logoPath): Insurance
    {
        $insurance->fill([
            'name' => $name,
            'sort_order' => $order,
            'logo_path' => $logoPath,
        ])->save();

        return $insurance;
    }

    public function setActive(Insurance $insurance, bool $active): void
    {
        $insurance->update(['is_active' => $active]);
    }
}

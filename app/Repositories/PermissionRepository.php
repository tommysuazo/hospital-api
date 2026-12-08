<?php

namespace App\Repositories;

use App\Support\StaffAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;

class PermissionRepository
{
    public function paginate(string $search): LengthAwarePaginator
    {
        return $this->staffQuery()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $match = '%'.$search.'%';
                $term = Str::ascii(Str::lower($search));
                $modules = array_keys(array_filter(StaffAccess::MODULES, fn (string $name) => str_contains(Str::ascii(Str::lower($name)), $term)));
                $actions = array_keys(array_filter(StaffAccess::ACTIONS, fn (string $name) => str_contains(Str::ascii(Str::lower($name)), $term)));

                $query->where(function (Builder $query) use ($match, $modules, $actions): void {
                    $query->whereLike('name', $match)->orWhereLike('label', $match)->orWhereLike('module', $match);
                    foreach ($modules as $module) {
                        $query->orWhereLike('name', $module.'.%');
                    }
                    foreach ($actions as $action) {
                        $query->orWhereLike('name', '%.'.$action);
                    }
                });
            })
            ->orderBy('name')->paginate(12)->withQueryString();
    }

    public function forStaff(): Collection
    {
        return $this->staffQuery()->orderBy('name')->get();
    }

    public function findMany(array $ids): Collection
    {
        return $this->staffQuery()->whereKey($ids)->get();
    }

    public function create(array $data): Permission
    {
        $permission = new Permission(['name' => $data['key'], 'guard_name' => 'web']);
        $permission->forceFill([
            'label' => $data['label'],
            'module' => $data['module'],
            'description' => $data['description'] ?? null,
        ])->save();

        return $permission;
    }

    private function staffQuery(): Builder
    {
        return Permission::query()->where('guard_name', 'web');
    }
}

<?php

namespace App\Repositories;

use App\Models\AuditEvent;
use App\Models\Doctor;
use App\Support\AuditLabels;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class AuditEventRepository
{
    public function paginate(array $filters, ?string $from, ?string $until): LengthAwarePaginator
    {
        $query = AuditEvent::query()
            ->whereIn('module', AuditLabels::MODULES)
            ->whereIn('action', array_keys(AuditLabels::ACTIONS));

        foreach (['module', 'action'] as $column) {
            if (isset($filters[$column])) {
                $query->where($column, $filters[$column]);
            }
        }

        if (($filters['search'] ?? '') !== '') {
            $search = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $query->where(fn ($match) => $match
                ->whereRaw("LOWER(actor_name) LIKE LOWER(?) ESCAPE '!'", [$search])
                ->orWhereRaw("LOWER(subject_label) LIKE LOWER(?) ESCAPE '!'", [$search]));
        }

        if ($from !== null) {
            $query->where('occurred_at', '>=', $from);
        }
        if ($until !== null) {
            $query->where('occurred_at', '<', $until);
        }

        return $query->orderByDesc('occurred_at')->orderByDesc('id')->paginate(10)->withQueryString();
    }

    public function doctorName(int $id): ?string
    {
        $user = Doctor::withTrashed()->find($id)?->user()->withTrashed()->first();

        return $user ? trim($user->first_name.' '.$user->last_name) : null;
    }

    public function create(array $data): void
    {
        AuditEvent::query()->create([
            'module' => $data['module'],
            'action' => $data['action'],
            'actor_type' => $data['actor_type'],
            'actor_id' => $data['actor_id'],
            'actor_name' => $data['actor_name'],
            'subject_id' => $data['subject_id'],
            'subject_label' => $data['subject_label'],
            'details' => $data['details'],
            'occurred_at' => $data['occurred_at'],
        ]);
    }
}

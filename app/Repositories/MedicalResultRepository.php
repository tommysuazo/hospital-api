<?php

namespace App\Repositories;

use App\Enums\LocaleEnum;
use App\Enums\MedicalResultStatusEnum;
use App\Models\Appointment;
use App\Models\MedicalResult;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class MedicalResultRepository
{
    public function paginate(array $filters, ?int $clientId = null): LengthAwarePaginator
    {
        return MedicalResult::query()
            ->with($clientId === null ? ['translations', 'client:id,uuid,first_name,last_name'] : ['translations'])
            ->withCount('documents')
            ->when($clientId !== null, fn (Builder $query) => $query
                ->where('client_id', $clientId)
                ->where('status', MedicalResultStatusEnum::Published->value)
                ->whereNotNull('published_at'))
            ->when($filters['search'] ?? null, function (Builder $query, string $search) use ($clientId): void {
                $query->where(function (Builder $match) use ($search, $clientId): void {
                    $match->whereHas('translations', fn (Builder $translation) => $translation->where('title', 'like', "%{$search}%"));

                    if ($clientId === null) {
                        $match->orWhereHas('client', fn (Builder $client) => $client
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")
                            ->orWhere('document_number', 'like', "%{$search}%"));
                    }
                });
            })
            ->when($filters['date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('created_at', $date))
            ->when($filters['status'] ?? null, function (Builder $query, string $status): void {
                match ($status) {
                    'withdrawn' => $query->where('status', 'draft')->whereNotNull('withdrawn_at'),
                    'draft' => $query->where('status', 'draft')->whereNull('withdrawn_at'),
                    'published' => $query->where('status', 'published')->whereNotNull('published_at'),
                };
            })
            ->latest($clientId === null ? 'created_at' : 'published_at')
            ->orderByDesc('id')
            ->paginate(12)
            ->withQueryString();
    }

    public function loadDetails(MedicalResult $result, bool $staff = false): MedicalResult
    {
        $relations = ['translations', 'documents', 'appointment'];

        if ($staff) {
            $relations = [...$relations, 'client', 'creator', 'publisher', 'withdrawer'];
        }

        return $result->load($relations)->loadCount('documents');
    }

    public function appointmentsFor(int $clientId): Collection
    {
        return Appointment::query()
            ->select(['id', 'uuid', 'client_id', 'appointment_date', 'turn_number'])
            ->where('client_id', $clientId)
            ->latest('appointment_date')
            ->orderByDesc('id')
            ->get();
    }

    public function findAppointment(int $clientId, string $uuid): ?Appointment
    {
        return Appointment::query()->where('client_id', $clientId)->where('uuid', $uuid)->first();
    }

    public function lock(MedicalResult $result): MedicalResult
    {
        return MedicalResult::query()->lockForUpdate()->findOrFail($result->id);
    }

    public function createDraft(int $clientId, ?int $appointmentId, int $creatorId): MedicalResult
    {
        return MedicalResult::query()->create([
            'client_id' => $clientId,
            'appointment_id' => $appointmentId,
            'created_by' => $creatorId,
            'status' => MedicalResultStatusEnum::Draft->value,
        ]);
    }

    public function assignAppointment(MedicalResult $result, ?int $appointmentId): void
    {
        $result->update(['appointment_id' => $appointmentId]);
    }

    public function saveSpanishTranslation(MedicalResult $result, string $title, ?string $description): void
    {
        $result->translations()->updateOrCreate(['locale' => LocaleEnum::Spanish->value], [
            'title' => $title,
            'description' => $description,
        ]);
    }

    public function addDocument(MedicalResult $result, string $path, string $name, string $mimeType, int $size): void
    {
        $result->documents()->create([
            'file_path' => $path,
            'name' => $name,
            'mime_type' => $mimeType,
            'file_size' => $size,
        ]);
    }

    public function removeDocuments(MedicalResult $result, array $uuids): int
    {
        return $result->documents()->whereIn('uuid', $uuids)->delete();
    }

    public function documents(MedicalResult $result): Collection
    {
        return $result->documents()->get();
    }

    public function markPublished(MedicalResult $result, int $userId): void
    {
        $result->update([
            'status' => MedicalResultStatusEnum::Published->value,
            'published_at' => now(),
            'published_by' => $userId,
        ]);
    }

    public function markWithdrawn(MedicalResult $result, int $userId): void
    {
        $result->update([
            'status' => MedicalResultStatusEnum::Draft->value,
            'withdrawn_at' => now(),
            'withdrawn_by' => $userId,
        ]);
    }

    public function delete(MedicalResult $result): void
    {
        $result->delete();
    }
}

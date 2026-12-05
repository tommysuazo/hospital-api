<?php

namespace App\Repositories;

use App\Enums\LocaleEnum;
use App\Enums\MedicalResultStatusEnum;
use App\Models\Appointment;
use App\Models\MedicalResult;
use App\Models\MedicalResultDocument;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

class MedicalResultRepository
{
    public function paginate(array $filters, ?int $clientId = null): LengthAwarePaginator
    {
        $search = $filters['search'] ?? '';
        $query = MedicalResult::query()
            ->select('medical_results.*')
            ->when($clientId !== null, fn (Builder $query) => $query
                ->published()->where('client_id', $clientId))
            ->when($search !== '', function (Builder $query) use ($clientId, $search): void {
                $query->where(function (Builder $match) use ($search, $clientId): void {
                    $match->whereHas('translations', fn (Builder $translation) => $translation
                        ->when($clientId !== null, fn (Builder $query) => $query->reviewed())
                        ->where('title', 'like', "%{$search}%"));

                    if ($clientId === null) {
                        $match->orWhereHas('client', function (Builder $client) use ($search): void {
                            $fullName = $client->getConnection()->getDriverName() === 'sqlite'
                                ? "trim(first_name) || ' ' || trim(last_name)"
                                : "concat(trim(first_name), ' ', trim(last_name))";
                            $pattern = "%{$search}%";

                            $client->where('first_name', 'like', $pattern)
                                ->orWhere('last_name', 'like', $pattern)
                                ->orWhere('document_number', 'like', $pattern)
                                ->orWhereRaw("{$fullName} like ?", [$pattern]);
                        });
                    }
                });
            })
            ->when($filters['date'] ?? null, fn (Builder $query, string $date) => $query->whereDate('medical_results.created_at', $date))
            ->when($filters['status'] ?? null, function (Builder $query, string $status): void {
                match ($status) {
                    'withdrawn' => $query->unpublished()->whereNotNull('withdrawn_at'),
                    'draft' => $query->unpublished()->whereNull('withdrawn_at'),
                    'published' => $query->published(),
                };
            });

        if ($clientId === null) {
            $this->applyStaffSort($query, $filters);

            return $query->with(['translations', 'client:id,uuid,first_name,last_name', 'uploader:id,first_name,last_name'])
                ->withCount('documents')
                ->paginate(12)
                ->withQueryString();
        }

        $query->latest('published_at')->orderByDesc('id');

        // Lock the page rows separately from the count and use current reads for their relations.
        $total = $query->toBase()->getCountForPagination();

        return $query->sharedLock()
            ->with([
                'translations' => fn ($relation) => $relation->reviewed()->sharedLock(),
                'documents' => fn ($relation) => $relation->select(['id', 'medical_result_id'])->sharedLock(),
            ])
            ->paginate(12, total: $total)
            ->through(function (MedicalResult $result): MedicalResult {
                $result->documents_count = $result->documents->count();

                return $result->unsetRelation('documents');
            })
            ->withQueryString();
    }

    private function applyStaffSort(Builder $query, array $filters): void
    {
        $sort = $filters['sort'] ?? null;
        $direction = ($filters['direction'] ?? null) === 'desc' ? 'desc' : 'asc';

        match ($sort) {
            'title' => $query
                ->leftJoin('medical_result_translations as spanish', fn ($join) => $join
                    ->on('spanish.medical_result_id', '=', 'medical_results.id')->where('spanish.locale', 'es'))
                ->leftJoin('medical_result_translations as english', fn ($join) => $join
                    ->on('english.medical_result_id', '=', 'medical_results.id')->where('english.locale', 'en'))
                ->orderByRaw('COALESCE(spanish.title, english.title, ?) '.$direction, ['Resultado médico']),
            'client' => $query->leftJoin('clients', 'clients.id', '=', 'medical_results.client_id')
                ->orderBy('clients.first_name', $direction)->orderBy('clients.last_name', $direction),
            'uploadedBy' => $query->leftJoin('users', 'users.id', '=', 'medical_results.uploaded_by')
                ->orderByRaw('users.id IS NULL')
                ->orderBy('users.first_name', $direction)->orderBy('users.last_name', $direction),
            'status' => $query->orderByRaw(
                'CASE WHEN medical_results.status = ? AND medical_results.published_at IS NOT NULL THEN 2 WHEN medical_results.withdrawn_at IS NOT NULL THEN 3 ELSE 1 END '.$direction,
                [MedicalResultStatusEnum::Published->value]
            ),
            default => $query,
        };

        $query->orderBy('medical_results.created_at', $sort === 'registeredAt' ? $direction : 'desc')
            ->orderByDesc('medical_results.id');
    }

    public function loadClientDetails(MedicalResult $result): MedicalResult
    {
        $snapshot = $this->lockForRead($result)->load([
            'translations' => fn ($relation) => $relation->reviewed()->sharedLock(),
            'documents' => fn ($relation) => $relation->sharedLock(),
            'appointment' => fn ($relation) => $relation->sharedLock(),
        ]);
        $snapshot->documents_count = $snapshot->documents->count();

        return $snapshot;
    }

    /** @return array{MedicalResult, MedicalResultDocument} */
    public function loadClientDocument(MedicalResult $result, MedicalResultDocument $document): array
    {
        $snapshot = $this->lockForRead($result);

        return [$snapshot, $snapshot->documents()->sharedLock()->findOrFail($document->id)];
    }

    private function lockForRead(MedicalResult $result): MedicalResult
    {
        return MedicalResult::query()->sharedLock()->findOrFail($result->id);
    }

    public function loadStaffDetails(MedicalResult $result): MedicalResult
    {
        return $result->load(['translations', 'documents', 'appointment', 'client', 'creator', 'uploader', 'publisher', 'withdrawer'])
            ->loadCount('documents');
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

    public function updateDraftAppointment(MedicalResult $result, ?int $appointmentId): void
    {
        $result->update([
            'appointment_id' => $appointmentId,
            'status' => MedicalResultStatusEnum::Draft->value,
        ]);
    }

    public function saveTranslation(MedicalResult $result, LocaleEnum $locale, string $title, ?string $description): bool
    {
        $translation = $result->translations()->updateOrCreate(['locale' => $locale->value], [
            'title' => $title,
            'description' => $description,
            'requires_review' => false,
        ]);

        return $translation->wasRecentlyCreated || $translation->wasChanged(['title', 'description']);
    }

    public function markOtherTranslationsForReview(MedicalResult $result): void
    {
        $result->translations()->where('locale', '!=', LocaleEnum::Spanish->value)
            ->update(['requires_review' => true]);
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

    public function hasDocuments(MedicalResult $result): bool
    {
        return $result->documents()->exists();
    }

    public function recordUploader(MedicalResult $result, ?int $userId): void
    {
        $result->update(['uploaded_by' => $userId]);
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

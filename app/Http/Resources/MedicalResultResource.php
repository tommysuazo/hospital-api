<?php

namespace App\Http\Resources;

use App\Enums\LocaleEnum;
use App\Models\Client;
use App\Models\MedicalResultDocument;
use App\Models\User;
use App\Services\MedicalResultService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MedicalResultResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $staff = $request->routeIs('staff.*');
        $translation = $this->translations->firstWhere('locale', $staff ? 'es' : $request->getLocale())
            ?? $this->translations->firstWhere('locale', 'es')
            ?? $this->translations->first();
        $portal = $staff ? 'staff' : 'client';

        return [
            'uuid' => $this->uuid,
            'title' => $translation?->title ?? 'Resultado médico',
            'description' => $this->when($this->relationLoaded('documents'), fn () => $translation?->description),
            'englishTranslation' => $this->when($request->routeIs('staff.medical-results.edit'), fn () => $this->englishTranslation()),
            'status' => $this->displayStatus(),
            'registeredAt' => $this->created_at?->toDateString(),
            'publishedAt' => $this->published_at?->toIso8601String(),
            'documentCount' => $this->documents_count,
            'client' => $this->when($staff, fn () => $this->whenLoaded('client', fn () => [
                'uuid' => $this->client->uuid,
                'name' => $this->name($this->client),
            ])),
            'appointment' => $this->whenLoaded('appointment', fn () => [
                'uuid' => $this->appointment->uuid,
                'date' => $this->appointment->appointment_date->toDateString(),
                'turnNumber' => $this->appointment->turn_number,
            ]),
            'documents' => $this->whenLoaded('documents', fn () => $this->documents
                ->map(fn (MedicalResultDocument $document): array => [
                    'uuid' => $document->uuid,
                    'name' => $document->name,
                    'mimeType' => $document->mime_type,
                    'size' => $document->file_size,
                    'url' => route("{$portal}.medical-results.documents.show", [$this->uuid, $document->uuid]),
                    'canPreview' => in_array($document->mime_type, MedicalResultService::DOCUMENT_MIME_TYPES, true),
                ])->values()->all()),
            'createdBy' => $this->when($staff && $this->relationLoaded('creator'), fn () => $this->name($this->creator)),
            'uploadedBy' => $this->when($staff && $this->relationLoaded('uploader'), fn () => $this->name($this->uploader)),
            'publishedBy' => $this->when($staff && $this->relationLoaded('publisher'), fn () => $this->name($this->publisher)),
            'withdrawnBy' => $this->when($staff && $this->relationLoaded('withdrawer'), fn () => $this->name($this->withdrawer)),
            'withdrawnAt' => $this->when($staff, fn () => $this->withdrawn_at?->toIso8601String()),
        ];
    }

    private function englishTranslation(): ?array
    {
        $translation = $this->translations->firstWhere('locale', LocaleEnum::English->value);

        return $translation ? [
            'title' => $translation->title,
            'description' => $translation->description,
            'requiresReview' => $translation->requires_review,
        ] : null;
    }

    private function name(Client|User|null $account): ?string
    {
        return $account ? trim("{$account->first_name} {$account->last_name}") : null;
    }
}

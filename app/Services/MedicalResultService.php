<?php

namespace App\Services;

use App\Enums\LocaleEnum;
use App\Enums\MedicalResultStatusEnum;
use App\Exceptions\KnownException;
use App\Models\MedicalResult;
use App\Models\MedicalResultDocument;
use App\Models\User;
use App\Repositories\ClientRepository;
use App\Repositories\MedicalResultRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class MedicalResultService
{
    public const DOCUMENT_MIME_TYPES = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp'];

    public function __construct(
        private readonly MedicalResultRepository $results,
        private readonly ClientRepository $clients,
        private readonly AuditService $audit,
        private readonly ClientWhatsAppService $whatsApp,
    ) {}

    public function list(array $filters, ?int $clientId = null): LengthAwarePaginator
    {
        return $clientId === null
            ? $this->results->paginate($filters)
            : DB::transaction(fn () => $this->results->paginate($filters, $clientId));
    }

    public function details(MedicalResult $result, bool $staff = false): MedicalResult
    {
        return $staff
            ? $this->results->loadStaffDetails($result)
            : DB::transaction(fn () => $this->results->loadClientDetails($result));
    }

    /** @return array{MedicalResult, MedicalResultDocument} */
    public function clientDocument(MedicalResult $result, MedicalResultDocument $document): array
    {
        return DB::transaction(fn () => $this->results->loadClientDocument($result, $document));
    }

    public function activeClients(): Collection
    {
        return $this->clients->getActiveAppointmentDirectory();
    }

    public function appointments(?string $clientUuid): Collection
    {
        $client = $clientUuid ? $this->clients->findActiveByUuid($clientUuid) : null;

        return $client ? $this->results->appointmentsFor($client->id) : new Collection;
    }

    public function appointmentsForResult(MedicalResult $result): Collection
    {
        return $this->results->appointmentsFor($result->client_id);
    }

    public function saveDraft(User $staff, array $data, ?MedicalResult $existing = null): MedicalResult
    {
        $disk = Storage::disk('local');
        $savedPaths = [];

        try {
            return DB::transaction(function () use ($staff, $data, $existing, $disk, &$savedPaths): MedicalResult {
                $result = $existing ? $this->results->lock($existing) : null;

                if ($result) {
                    $this->requireDraft($result);
                    $clientId = $result->client_id;
                } else {
                    $client = $this->clients->findActiveByUuid($data['client_uuid']);

                    if (! $client) {
                        throw new KnownException('Selecciona un cliente activo.');
                    }

                    $clientId = $client->id;
                }

                $appointmentId = null;
                if ($appointmentUuid = $data['appointment_uuid'] ?? null) {
                    $appointmentId = $this->results->findAppointment($clientId, $appointmentUuid)?->id;

                    if ($appointmentId === null) {
                        throw new KnownException('La cita seleccionada debe pertenecer al cliente del resultado.');
                    }
                }

                $appointmentChanged = $result && $result->appointment_id !== $appointmentId;
                if ($result) {
                    $this->results->updateDraftAppointment($result, $appointmentId);
                } else {
                    $result = $this->results->createDraft($clientId, $appointmentId, $staff->id);
                }

                $textChanged = $this->results->saveTranslation($result, LocaleEnum::Spanish, $data['title'], $data['description'] ?? null);

                $removed = $data['remove_documents'] ?? [];
                if ($removed && $this->results->removeDocuments($result, $removed) !== count($removed)) {
                    throw new KnownException('Revisa los documentos seleccionados para retirar.');
                }

                $files = $data['files'] ?? [];
                if ($files && ! $result->wasUploadedBy($staff) && $this->results->hasDocuments($result)) {
                    throw new KnownException('Para cargar archivos con tu cuenta, primero retira todos los adjuntos anteriores.');
                }

                foreach ($files as $file) {
                    $path = $disk->putFile("medical-results/{$result->uuid}", $file, 'private');

                    if ($path === false) {
                        throw new KnownException('No se pudo guardar el archivo. Vuelve a intentarlo.');
                    }

                    $savedPaths[] = $path;
                    $name = Str::limit(preg_replace('/[[:cntrl:]]/', '', $file->getClientOriginalName()), 255, '');
                    $this->results->addDocument($result, $path, $name ?: 'Documento', $file->getMimeType(), $file->getSize());
                }

                if ($files) {
                    $this->results->recordUploader($result, $staff->id);
                } elseif ($removed && ! $this->results->hasDocuments($result)) {
                    $this->results->recordUploader($result, null);
                }

                if ($textChanged || $removed || $files) {
                    $this->results->markOtherTranslationsForReview($result);
                }

                $englishReviewed = $data['review_english'] ?? false;
                if ($englishReviewed) {
                    $this->results->saveTranslation($result, LocaleEnum::English, $data['english_title'], $data['english_description'] ?? null);
                }

                if (! $existing || $appointmentChanged || $textChanged || $englishReviewed) {
                    $this->auditResult($existing ? 'updated' : 'created', $result, $staff);
                }
                if ($files) {
                    $this->auditResult('uploaded', $result, $staff, ['attachments' => count($files)]);
                }
                if ($removed) {
                    $this->auditResult('attachments_removed', $result, $staff, ['attachments' => count($removed)]);
                }

                return $result;
            });
        } catch (Throwable $exception) {
            if ($savedPaths) {
                $disk->delete($savedPaths);
            }

            throw $exception;
        }
    }

    public function publish(MedicalResult $result, User $staff): void
    {
        DB::transaction(function () use ($result, $staff): void {
            $result = $this->results->lock($result);
            if (! $result->wasUploadedBy($staff)) {
                throw new KnownException('Solo quien cargó los documentos puede publicar el resultado.');
            }

            if ($result->isPublished()) {
                return;
            }

            $documents = $this->results->documents($result);
            if ($documents->isEmpty()) {
                throw new KnownException('Adjunta al menos un documento antes de publicar.');
            }

            if ($documents->contains(fn (MedicalResultDocument $document): bool => ! $this->documentAvailable($document))) {
                throw new KnownException('Hay documentos que ya no están disponibles. Revísalos antes de publicar.');
            }

            $this->results->markPublished($result, $staff->id);
            $this->auditResult('published', $result, $staff);
            $this->whatsApp->resultAvailable($result);
        });
    }

    public function withdraw(MedicalResult $result, User $staff): void
    {
        DB::transaction(function () use ($result, $staff): void {
            $result = $this->results->lock($result);
            if ($result->status === MedicalResultStatusEnum::Published->value) {
                $this->results->markWithdrawn($result, $staff->id);
                $this->auditResult('withdrawn', $result, $staff);
            }
        });
    }

    public function deleteDraft(MedicalResult $result): void
    {
        DB::transaction(function () use ($result): void {
            $result = $this->results->lock($result);
            $this->requireDraft($result);
            $this->results->delete($result);
            $this->auditResult('deleted', $result);
        });
    }

    public function documentAvailable(MedicalResultDocument $document): bool
    {
        return Str::startsWith($document->file_path, 'medical-results/')
            && ! in_array('..', explode('/', str_replace('\\', '/', $document->file_path)), true)
            && Storage::disk('local')->exists($document->file_path);
    }

    private function auditResult(string $action, MedicalResult $result, ?User $actor = null, array $details = []): void
    {
        $this->audit->record('medical-results', $action, $result->id, "Resultado #{$result->id}", $actor, $details);
    }

    private function requireDraft(MedicalResult $result): void
    {
        if ($result->isPublished()) {
            throw new KnownException('Retira el resultado publicado antes de modificarlo.');
        }
    }
}

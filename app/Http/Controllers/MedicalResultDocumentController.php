<?php

namespace App\Http\Controllers;

use App\Models\MedicalResult;
use App\Models\MedicalResultDocument;
use App\Services\MedicalResultService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MedicalResultDocumentController extends Controller
{
    public function __construct(private readonly MedicalResultService $service) {}

    public function __invoke(Request $request, MedicalResult $medicalResult, MedicalResultDocument $document): StreamedResponse
    {
        if ($request->routeIs('client.*')) {
            [$medicalResult, $document] = $this->service->clientDocument($medicalResult, $document);
        }

        Gate::authorize('view', $medicalResult);
        abort_unless($this->service->documentAvailable($document), 404);

        $previewable = in_array($document->mime_type, MedicalResultService::DOCUMENT_MIME_TYPES, true);
        $name = str_replace(['/', '\\', "\r", "\n"], '-', $document->name);

        return Storage::disk('local')->response($document->file_path, $name, [
            'Content-Type' => $previewable ? $document->mime_type : 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; base-uri 'none'; form-action 'none'",
        ], $previewable && $request->boolean('preview') ? 'inline' : 'attachment');
    }
}

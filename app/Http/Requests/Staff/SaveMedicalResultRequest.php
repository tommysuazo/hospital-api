<?php

namespace App\Http\Requests\Staff;

use App\Services\MedicalResultService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveMedicalResultRequest extends FormRequest
{
    public function rules(): array
    {
        $editing = $this->routeIs('staff.medical-results.update');
        $reviewEnglish = $this->boolean('review_english');

        return [
            'client_uuid' => [Rule::excludeIf($editing), 'required', 'uuid'],
            'appointment_uuid' => ['nullable', 'uuid'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'review_english' => ['sometimes', 'boolean'],
            'english_title' => [Rule::excludeIf(! $reviewEnglish), 'required', 'string', 'max:255'],
            'english_description' => [Rule::excludeIf(! $reviewEnglish), 'nullable', 'string', 'max:5000'],
            'files' => ['sometimes', 'array', 'list', 'max:5'],
            'files.*' => ['required', 'file', 'mimetypes:'.implode(',', MedicalResultService::DOCUMENT_MIME_TYPES), 'max:10240'],
            'remove_documents' => [Rule::excludeIf(! $editing), 'sometimes', 'array', 'list'],
            'remove_documents.*' => ['required', 'uuid', 'distinct'],
        ];
    }

    public function messages(): array
    {
        return [
            'client_uuid.required' => 'Selecciona un cliente.',
            'client_uuid.uuid' => 'El cliente seleccionado no es válido.',
            'title.required' => 'Escribe el nombre del estudio.',
            'english_title.required' => 'Escribe el nombre del estudio en inglés para confirmar la revisión.',
            'files.max' => 'Puedes adjuntar hasta cinco archivos por carga.',
            'files.*.mimetypes' => 'El archivo debe ser PDF, JPG, PNG o WebP.',
            'files.*.max' => 'Cada archivo debe pesar 10 MB o menos.',
            'files.*.uploaded' => 'El archivo no se pudo cargar.',
        ];
    }
}

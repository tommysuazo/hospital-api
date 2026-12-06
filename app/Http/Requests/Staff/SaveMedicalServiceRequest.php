<?php

namespace App\Http\Requests\Staff;

use App\Models\MedicalServiceCategory;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SaveMedicalServiceRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'category_id' => ['bail', 'required', 'integer', Rule::exists(MedicalServiceCategory::class, 'id')->whereNull('deleted_at')],
            'sort_order' => ['required', 'integer', 'between:0,4294967295'],
            'translations' => ['required', 'array:es,en'],
            'translations.es' => ['required', 'array:name,short_description,description'],
            'translations.es.name' => ['required', 'string', 'max:255'],
            'translations.en' => ['sometimes', 'array:name,short_description,description'],
            'translations.en.name' => ['required_with:translations.en.short_description,translations.en.description', 'nullable', 'string', 'max:255'],
            'translations.*.short_description' => ['nullable', 'string', 'max:2000'],
            'translations.*.description' => ['nullable', 'string', 'max:20000'],
        ];
    }

    public function messages(): array
    {
        return [
            'category_id.required' => 'Selecciona una categoría.',
            'category_id.exists' => 'La categoría seleccionada ya no está disponible.',
            'sort_order.required' => 'Indica el orden del servicio.',
            'sort_order.integer' => 'El orden debe ser un número entero.',
            'sort_order.between' => 'El orden debe estar entre 0 y 4294967295.',
            'translations.es.name.required' => 'Escribe el nombre en español.',
            'translations.en.name.required_with' => 'Escribe el nombre en inglés para guardar las descripciones en ese idioma.',
        ];
    }
}

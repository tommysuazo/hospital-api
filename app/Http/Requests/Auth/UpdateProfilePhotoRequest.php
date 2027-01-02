<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class UpdateProfilePhotoRequest extends FormRequest
{
    public function rules(): array
    {
        return self::uploadRules();
    }

    public static function uploadRules(): array
    {
        return [
            'photo' => ['required', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'photo.required' => 'Selecciona una foto de perfil.',
            'photo.image' => 'Selecciona una imagen JPG, PNG o WebP.',
            'photo.mimetypes' => 'Selecciona una imagen JPG, PNG o WebP.',
            'photo.max' => 'La foto de perfil debe pesar como máximo 5 MB.',
            'photo.uploaded' => 'No se pudo cargar la foto de perfil. Revisa el tamaño del archivo.',
        ];
    }
}

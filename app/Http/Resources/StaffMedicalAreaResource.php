<?php

namespace App\Http\Resources;

use App\Enums\LocaleEnum;
use App\Models\MedicalArea;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MedicalArea */
class StaffMedicalAreaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $names = $this->translations->pluck('name', 'locale');
        $spanish = $names->get(LocaleEnum::Spanish->value);
        $english = $names->get(LocaleEnum::English->value);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $spanish ?? $english ?? $this->slug,
            'spanishName' => $spanish,
            'englishName' => $english,
            'isActive' => $this->is_active,
            'doctorCount' => $this->whenCounted('doctors'),
            'appointmentCount' => $this->whenCounted('appointments'),
        ];
    }
}

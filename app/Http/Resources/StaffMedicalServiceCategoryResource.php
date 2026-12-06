<?php

namespace App\Http\Resources;

use App\Enums\LocaleEnum;
use App\Models\MedicalServiceCategory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MedicalServiceCategory */
class StaffMedicalServiceCategoryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $names = $this->translations->pluck('name', 'locale');

        return [
            'id' => $this->id,
            'name' => $names->get(LocaleEnum::Spanish->value) ?? $names->get(LocaleEnum::English->value) ?? $this->slug,
            'isActive' => $this->is_active,
        ];
    }
}

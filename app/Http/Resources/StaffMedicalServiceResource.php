<?php

namespace App\Http\Resources;

use App\Enums\LocaleEnum;
use App\Models\MedicalService;
use App\Models\MedicalServiceTranslation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin MedicalService */
class StaffMedicalServiceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $translations = $this->translations->keyBy('locale');
        $spanish = $translations->get(LocaleEnum::Spanish->value);
        $english = $translations->get(LocaleEnum::English->value);

        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'name' => $spanish?->name ?? $english?->name ?? $this->slug,
            'sortOrder' => $this->sort_order,
            'isActive' => $this->is_active,
            'category' => $this->category ? StaffMedicalServiceCategoryResource::make($this->category)->resolve($request) : null,
            'translations' => $this->when($request->routeIs('staff.medical-services.show', 'staff.medical-services.edit'), fn () => [
                'es' => $this->translation($spanish),
                'en' => $this->translation($english),
            ]),
        ];
    }

    private function translation(?MedicalServiceTranslation $translation): ?array
    {
        return $translation ? [
            'name' => $translation->name,
            'short_description' => $translation->short_description,
            'description' => $translation->description,
        ] : null;
    }
}

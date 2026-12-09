<?php

namespace App\Http\Resources;

use App\Models\Insurance;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Insurance */
class PublicInsuranceResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['name' => $this->name, 'logo' => '/storage/'.$this->logo_path];
    }
}

<?php

namespace App\Http\Resources;

use App\Models\Client;
use App\Models\User;
use App\Support\StaffAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Client|User */
class AccountProfileResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $account = $this->resource;

        return [
            'name' => trim("{$account->first_name} {$account->last_name}"),
            'email' => $account->email,
            'phone' => $account->phone,
            ...($account instanceof Client ? [
                'documentType' => $account->document_type,
                'documentNumber' => $account->document_number,
                'birthDate' => $account->birth_date?->format('d/m/Y'),
            ] : [
                'roles' => $account->roles->map(StaffAccess::roleLabel(...))->values()->all(),
                'isActive' => $account->is_active,
            ]),
        ];
    }
}

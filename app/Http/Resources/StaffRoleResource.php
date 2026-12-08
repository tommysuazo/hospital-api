<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Spatie\Permission\Models\Role;

/** @mixin Role */
class StaffRoleResource extends JsonResource
{
    private const LABELS = [
        'super-admin' => 'Superadministrador',
        'administrator' => 'Administrador',
        'doctor' => 'Doctor',
        'receptionist' => 'Recepción',
        'laboratory' => 'Laboratorio',
        'records-manager' => 'Gestión de expedientes',
        'viewer' => 'Consulta',
    ];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'label' => self::LABELS[$this->name] ?? $this->name,
            'isDoctor' => $this->name === 'doctor',
        ];
    }
}

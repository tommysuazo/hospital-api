<?php

namespace App\Support;

use Spatie\Permission\Models\Role;

class StaffAccess
{
    public const ROLES = [
        'super-admin' => 'Superadministrador',
        'administrator' => 'Administrador',
        'doctor' => 'Doctor',
        'receptionist' => 'Recepción',
        'laboratory' => 'Laboratorio',
        'records-manager' => 'Gestión de expedientes',
        'viewer' => 'Consulta',
    ];

    public const DOCTOR_PERMISSIONS = [
        'dashboard.view',
        'clients.viewAny',
        'clients.view',
        'appointments.viewAny',
        'appointments.view',
        'appointments.update',
        'appointments.reschedule',
        'appointments.cancel',
        'appointments.complete',
        'appointments.markNoShow',
        'doctors.viewAny',
        'doctors.view',
        'doctor-schedules.view',
        'doctor-unavailabilities.view',
        'medical-areas.viewAny',
        'medical-areas.view',
        'medical-services.viewAny',
        'medical-services.view',
        'medical-results.viewAny',
        'medical-results.view',
        'medical-results.create',
        'medical-results.update',
        'medical-results.publish',
    ];

    public const MODULES = [
        'dashboard' => 'Dashboard',
        'clients' => 'Clientes',
        'appointments' => 'Citas',
        'doctors' => 'Doctores',
        'doctor-schedules' => 'Horarios médicos',
        'doctor-unavailabilities' => 'Ausencias médicas',
        'medical-areas' => 'Áreas médicas',
        'medical-services' => 'Servicios médicos',
        'insurances' => 'Seguros',
        'medical-results' => 'Resultados médicos',
        'users' => 'Personal',
        'roles' => 'Roles',
        'permissions' => 'Permisos',
        'audit' => 'Auditoría',
        'settings' => 'Configuración',
    ];

    public const ACTIONS = [
        'viewAny' => 'Ver listado',
        'view' => 'Ver',
        'create' => 'Crear',
        'update' => 'Editar',
        'deactivate' => 'Cambiar estado',
        'delete' => 'Eliminar',
        'assign' => 'Asignar',
        'reschedule' => 'Reprogramar',
        'confirm' => 'Confirmar',
        'cancel' => 'Cancelar',
        'complete' => 'Completar',
        'markNoShow' => 'Marcar inasistencia',
        'manage' => 'Administrar',
        'publish' => 'Publicar',
    ];

    public static function roleLabel(Role $role): string
    {
        return $role->label ?? self::ROLES[$role->name] ?? $role->name;
    }
}

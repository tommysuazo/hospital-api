<?php

namespace App\Support;

class AuditLabels
{
    public const MODULES = [
        'clients', 'appointments', 'medical-results', 'doctors', 'doctor-schedules',
        'doctor-unavailabilities', 'medical-areas', 'medical-services', 'insurances',
        'users', 'roles', 'permissions', 'auth',
    ];

    public const ACTIONS = [
        'registered' => 'Registró una cuenta',
        'created' => 'Creó',
        'updated' => 'Editó',
        'activated' => 'Activó',
        'deactivated' => 'Desactivó',
        'deleted' => 'Eliminó',
        'rescheduled' => 'Reprogramó',
        'cancelled' => 'Canceló',
        'completed' => 'Completó',
        'no_show' => 'Marcó como no asistida',
        'published' => 'Publicó',
        'withdrawn' => 'Retiró la publicación',
        'uploaded' => 'Cargó adjuntos',
        'attachments_removed' => 'Retiró adjuntos',
        'permissions_changed' => 'Actualizó permisos',
        'login' => 'Inició sesión',
        'logout' => 'Cerró sesión',
        'verified' => 'Verificó su cuenta',
        'password_changed' => 'Cambió la contraseña',
        'password_reset' => 'Restableció la contraseña',
        'verification_sent' => 'Envió un correo de verificación',
    ];

    public static function module(string $key): string
    {
        return $key === 'auth' ? 'Acceso y seguridad' : StaffAccess::MODULES[$key];
    }
}

<?php

namespace App\Enums;

enum ClientWhatsAppNotice: string
{
    case AppointmentConfirmed = 'appointment_confirmed';
    case AppointmentRescheduled = 'appointment_rescheduled';
    case AppointmentCancelled = 'appointment_cancelled';
    case ResultAvailable = 'result_available';

    public function template(): string
    {
        return match ($this) {
            self::AppointmentConfirmed => 'cmo_cita_confirmada',
            self::AppointmentRescheduled => 'cmo_cita_reprogramada',
            self::AppointmentCancelled => 'cmo_cita_cancelada',
            self::ResultAvailable => 'cmo_resultado_disponible',
        };
    }
}

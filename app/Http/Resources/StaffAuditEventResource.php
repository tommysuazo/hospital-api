<?php

namespace App\Http\Resources;

use App\Services\AuditService;
use App\Support\AuditLabels;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StaffAuditEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $localDate = $this->occurred_at->setTimezone(AuditService::DISPLAY_TIMEZONE);

        return [
            'id' => $this->id,
            'date' => $localDate->format('d/m/Y'),
            'time' => $localDate->format('H:i:s'),
            'actor' => $this->actor_name ?? match ($this->actor_type) {
                'system' => 'Sistema',
                'staff' => 'Usuario #'.$this->actor_id,
                'client' => 'Cliente #'.$this->actor_id,
                default => 'Sin autor registrado',
            },
            'actorType' => match ($this->actor_type) {
                'staff' => 'Personal',
                'client' => 'Cliente',
                default => null,
            },
            'module' => AuditLabels::module($this->module),
            'action' => AuditLabels::ACTIONS[$this->action],
            'subject' => $this->subject_label,
            'subjectId' => $this->subject_id,
            'details' => $this->when($request->routeIs('staff.audit.show'), $this->details ?? []),
        ];
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['client_id', 'consent_id', 'type', 'subject_id', 'appointment_date', 'turn_number'])]
class ClientWhatsAppMessage extends Model
{
    protected $table = 'client_whatsapp_messages';

    public const PENDING = 'pending';

    public const SENDING = 'sending';

    public const ACCEPTED = 'accepted';

    public const FAILED = 'failed';

    public const SKIPPED = 'skipped';

    public const UNCERTAIN = 'uncertain';

    protected function casts(): array
    {
        return [
            'type' => 'string',
            'status' => 'string',
            'appointment_date' => 'immutable_date',
            'turn_number' => 'integer',
        ];
    }
}

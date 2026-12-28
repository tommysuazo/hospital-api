<?php

namespace App\Listeners;

use App\Models\Client;
use App\Models\User;
use App\Notifications\AuthVerificationCodeNotification;
use App\Services\AuditService;
use Illuminate\Notifications\Events\NotificationSent;

class RecordVerificationEmail
{
    public function __construct(private readonly AuditService $audit) {}

    public function handle(NotificationSent $event): void
    {
        $account = $event->notifiable;
        if ($event->channel !== 'mail' || ! $event->notification instanceof AuthVerificationCodeNotification
            || ! ($account instanceof Client || $account instanceof User)) {
            return;
        }

        $this->audit->record('auth', 'verification_sent', $account->id, $this->audit->accountName($account),
            details: ['purpose' => $event->notification->purpose], system: true);
    }
}

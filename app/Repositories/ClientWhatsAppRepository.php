<?php

namespace App\Repositories;

use App\Enums\AppointmentStatusEnum;
use App\Enums\ClientWhatsAppNotice;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\ClientWhatsAppMessage;
use App\Models\MedicalResult;
use Illuminate\Database\Eloquent\Collection;

class ClientWhatsAppRepository
{
    public function recipient(int $clientId, ?string $consentId = null): ?Client
    {
        return Client::query()->whereKey($clientId)
            ->where('is_active', true)
            ->whereNotNull('whatsapp_consent_id')
            ->when($consentId !== null, fn ($query) => $query->where('whatsapp_consent_id', $consentId))
            ->first();
    }

    public function enqueue(
        Client $client,
        ClientWhatsAppNotice $type,
        int $subjectId,
        ?string $date = null,
        ?int $turn = null,
    ): void {
        $relatedTypes = $type === ClientWhatsAppNotice::ResultAvailable
            ? [ClientWhatsAppNotice::ResultAvailable->value]
            : [
                ClientWhatsAppNotice::AppointmentConfirmed->value,
                ClientWhatsAppNotice::AppointmentRescheduled->value,
                ClientWhatsAppNotice::AppointmentCancelled->value,
            ];

        ClientWhatsAppMessage::query()
            ->where('client_id', $client->id)
            ->where('subject_id', $subjectId)
            ->whereIn('type', $relatedTypes)
            ->where('status', ClientWhatsAppMessage::PENDING)
            ->update(['status' => ClientWhatsAppMessage::SKIPPED]);

        ClientWhatsAppMessage::create([
            'client_id' => $client->id,
            'consent_id' => $client->whatsapp_consent_id,
            'type' => $type->value,
            'subject_id' => $subjectId,
            'appointment_date' => $date,
            'turn_number' => $turn,
        ]);
    }

    public function pending(): Collection
    {
        return ClientWhatsAppMessage::query()->where('status', ClientWhatsAppMessage::PENDING)
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id')->limit(25)->get();
    }

    public function claim(ClientWhatsAppMessage $message): bool
    {
        return ClientWhatsAppMessage::query()->whereKey($message->id)
            ->where('status', ClientWhatsAppMessage::PENDING)
            ->where(fn ($query) => $query->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->update(['status' => ClientWhatsAppMessage::SENDING]) === 1;
    }

    public function applies(ClientWhatsAppMessage $message, ClientWhatsAppNotice $type): bool
    {
        if ($type === ClientWhatsAppNotice::ResultAvailable) {
            return MedicalResult::query()->whereKey($message->subject_id)
                ->where('client_id', $message->client_id)->published()->exists();
        }

        $status = $type === ClientWhatsAppNotice::AppointmentCancelled
            ? AppointmentStatusEnum::Cancelled
            : AppointmentStatusEnum::Confirmed;

        return Appointment::query()->whereKey($message->subject_id)
            ->where('client_id', $message->client_id)
            ->where('status', $status->value)
            ->where('appointment_date', $message->appointment_date->toDateString())
            ->where('turn_number', $message->turn_number)
            ->exists();
    }

    public function finish(ClientWhatsAppMessage $message, string $status, ?string $providerId = null, ?int $error = null): void
    {
        ClientWhatsAppMessage::query()->whereKey($message->id)->update([
            'status' => $status,
            'provider_message_id' => $providerId,
            'provider_error_code' => $error,
            'next_attempt_at' => null,
        ]);
    }

    public function delay(ClientWhatsAppMessage $message, ?int $error): void
    {
        ClientWhatsAppMessage::query()->whereKey($message->id)->update([
            'status' => ClientWhatsAppMessage::PENDING,
            'provider_error_code' => $error,
            'next_attempt_at' => now()->addMinutes(5),
        ]);
    }

    public function markInterrupted(): void
    {
        ClientWhatsAppMessage::query()->where('status', ClientWhatsAppMessage::SENDING)
            ->where('updated_at', '<=', now()->subMinutes(10))
            ->update(['status' => ClientWhatsAppMessage::UNCERTAIN]);
    }
}

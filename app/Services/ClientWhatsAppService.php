<?php

namespace App\Services;

use App\Enums\ClientWhatsAppNotice;
use App\Exceptions\KnownException;
use App\Models\Appointment;
use App\Models\Client;
use App\Models\ClientWhatsAppMessage;
use App\Models\MedicalResult;
use App\Repositories\ClientRepository;
use App\Repositories\ClientWhatsAppRepository;
use App\Support\WhatsAppPhone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ClientWhatsAppService
{
    public function __construct(
        private readonly ClientWhatsAppRepository $messages,
        private readonly ClientRepository $clients,
        private readonly WhatsAppCloudApi $api,
    ) {}

    public function preferences(Client $client): array
    {
        $phone = WhatsAppPhone::normalize($client->phone);

        return [
            'enabled' => $client->whatsapp_consent_id !== null,
            'phone' => $phone === null ? null : '+'.$phone,
            'available' => $this->api->isConfigured(),
        ];
    }

    public function updateConsent(Client $client, bool $enabled, ?string $confirmedPhone = null): void
    {
        DB::transaction(function () use ($client, $enabled, $confirmedPhone): void {
            $client = $this->clients->lockForUpdate($client);
            if ($enabled) {
                $phone = WhatsAppPhone::normalize($client->phone);
                if ($phone === null) {
                    throw new KnownException('Registra un número de WhatsApp válido en Mi perfil para activar los avisos.');
                }
                if ($phone !== WhatsAppPhone::normalize($confirmedPhone)) {
                    throw new KnownException('Confirma el número que aparece en la página para activar los avisos.');
                }
            }

            if ($enabled === ($client->whatsapp_consent_id !== null)) {
                return;
            }

            $this->clients->updateWhatsAppConsent($client, $enabled ? (string) Str::uuid() : null);
        });
    }

    public function appointment(Appointment $appointment, ClientWhatsAppNotice $type): void
    {
        if ($this->api->isConfigured() && ($client = $this->messages->recipient($appointment->client_id))) {
            $this->messages->enqueue(
                $client, $type, $appointment->id, $appointment->appointment_date->toDateString(), $appointment->turn_number,
            );
        }
    }

    public function resultAvailable(MedicalResult $result): void
    {
        if ($this->api->isConfigured() && ($client = $this->messages->recipient($result->client_id))) {
            $this->messages->enqueue($client, ClientWhatsAppNotice::ResultAvailable, $result->id);
        }
    }

    public function deliverPending(): int
    {
        if (! $this->api->isConfigured()) {
            return 0;
        }

        $this->messages->markInterrupted();
        $accepted = 0;
        foreach ($this->messages->pending() as $message) {
            if (! $this->messages->claim($message)) {
                continue;
            }

            $type = ClientWhatsAppNotice::from($message->type);
            $client = $this->messages->recipient($message->client_id, $message->consent_id);
            $phone = WhatsAppPhone::normalize($client?->phone);
            if ($phone === null || ! $this->messages->applies($message, $type)) {
                $this->messages->finish($message, ClientWhatsAppMessage::SKIPPED);

                continue;
            }

            $receipt = $this->api->submit($phone, $type, $this->parameters($message, $type));
            if ($receipt['throttled'] ?? false) {
                $this->messages->delay($message, $receipt['error'] ?? null);

                break;
            }

            $this->messages->finish($message, $receipt['status'], $receipt['id'] ?? null, $receipt['error'] ?? null);
            $accepted += (int) ($receipt['status'] === ClientWhatsAppMessage::ACCEPTED);
        }

        return $accepted;
    }

    private function parameters(ClientWhatsAppMessage $message, ClientWhatsAppNotice $type): array
    {
        return match ($type) {
            ClientWhatsAppNotice::ResultAvailable => [],
            ClientWhatsAppNotice::AppointmentCancelled => [$message->appointment_date->format('d/m/Y')],
            ClientWhatsAppNotice::AppointmentConfirmed, ClientWhatsAppNotice::AppointmentRescheduled => [
                $message->appointment_date->format('d/m/Y'),
                (string) $message->turn_number,
            ],
        };
    }
}

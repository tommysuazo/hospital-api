<?php

namespace App\Services;

use App\Enums\ClientWhatsAppNotice;
use App\Models\ClientWhatsAppMessage;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class WhatsAppCloudApi
{
    public function isConfigured(): bool
    {
        return config('services.whatsapp.enabled')
            && filled(config('services.whatsapp.token'))
            && preg_match('/^v[0-9]+\.[0-9]+$/D', (string) config('services.whatsapp.version'))
            && ctype_digit((string) config('services.whatsapp.phone_number_id'));
    }

    /** @return array{status: string, id?: string, error?: int, throttled?: bool} */
    public function submit(string $phone, ClientWhatsAppNotice $notice, array $parameters): array
    {
        $template = [
            'name' => $notice->template(),
            'language' => ['code' => 'es'],
        ];

        if ($parameters !== []) {
            $template['components'] = [[
                'type' => 'body',
                'parameters' => array_map(fn (string $value) => ['type' => 'text', 'text' => $value], $parameters),
            ]];
        }

        $version = config('services.whatsapp.version');
        $senderId = config('services.whatsapp.phone_number_id');

        try {
            $response = Http::withToken(config('services.whatsapp.token'))->acceptJson()
                ->connectTimeout(5)->timeout(10)->withoutRedirecting()
                ->post("https://graph.facebook.com/{$version}/{$senderId}/messages", [
                    'messaging_product' => 'whatsapp',
                    'recipient_type' => 'individual',
                    'to' => $phone,
                    'type' => 'template',
                    'template' => $template,
                ]);
        } catch (ConnectionException) {
            return ['status' => ClientWhatsAppMessage::UNCERTAIN];
        }

        $error = $response->json('error.code');
        $details = is_int($error) ? ['error' => $error] : [];

        if ($response->status() === 429 || $error === 130429) {
            return ['status' => ClientWhatsAppMessage::PENDING, 'throttled' => true, ...$details];
        }

        if ($response->clientError()) {
            return ['status' => ClientWhatsAppMessage::FAILED, ...$details];
        }

        $id = $response->json('messages.0.id');
        if ($response->successful() && is_string($id) && $id !== '' && strlen($id) <= 255) {
            return ['status' => ClientWhatsAppMessage::ACCEPTED, 'id' => $id];
        }

        return ['status' => ClientWhatsAppMessage::UNCERTAIN, ...$details];
    }
}

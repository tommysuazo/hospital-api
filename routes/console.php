<?php

use App\Services\ClientWhatsAppService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('whatsapp:deliver', function (ClientWhatsAppService $notifications): void {
    $count = $notifications->deliverPending();
    $this->info("Avisos aceptados por WhatsApp: {$count}");
})->purpose('Enviar los avisos pendientes de los clientes por WhatsApp');

Schedule::command('whatsapp:deliver')->everyMinute()->withoutOverlapping(10)
    ->when(fn () => config('services.whatsapp.enabled'));

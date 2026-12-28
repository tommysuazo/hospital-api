<?php

namespace App\Http\Controllers\Client;

use App\Exceptions\KnownException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Client\UpdateWhatsAppPreferencesRequest;
use App\Services\ClientWhatsAppService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class NotificationPreferencesController extends Controller
{
    public function __construct(private readonly ClientWhatsAppService $notifications) {}

    public function show(Request $request): Response
    {
        $client = $request->user('client');
        Gate::authorize('manageOwnProfile', $client);

        return Inertia::render('Client/Notifications', [
            'preferences' => $this->notifications->preferences($client),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(UpdateWhatsAppPreferencesRequest $request): RedirectResponse
    {
        $client = $request->user('client');
        Gate::authorize('manageOwnProfile', $client);
        $data = $request->validated();

        try {
            $this->notifications->updateConsent($client, (bool) $data['enabled'], $data['phone'] ?? null);
        } catch (KnownException $error) {
            return to_route('client.notifications.show')->withErrors(['enabled' => $error->getMessage()]);
        }

        return to_route('client.notifications.show')->with('status', 'Preferencias guardadas.');
    }
}

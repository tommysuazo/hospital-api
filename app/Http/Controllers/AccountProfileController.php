<?php

namespace App\Http\Controllers;

use App\Exceptions\KnownException;
use App\Http\Requests\Auth\UpdateProfilePasswordRequest;
use App\Http\Requests\Auth\UpdateProfilePhoneRequest;
use App\Http\Requests\Auth\UpdateProfilePhotoRequest;
use App\Http\Resources\AccountProfileResource;
use App\Models\Client;
use App\Models\User;
use App\Services\AccountProfileService;
use App\Services\ClientProfilePhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AccountProfileController extends Controller
{
    public function __construct(
        private readonly AccountProfileService $profiles,
        private readonly ClientProfilePhotoService $photos,
    ) {}

    public function show(Request $request): Response
    {
        $account = $this->account($request);

        return Inertia::render($account instanceof User ? 'Staff/Profile' : 'Client/Profile', [
            'profile' => AccountProfileResource::make($this->profiles->details($account))->resolve($request),
            'status' => $request->session()->get('status'),
        ]);
    }

    public function update(UpdateProfilePhoneRequest $request): RedirectResponse
    {
        $account = $this->account($request);
        $this->profiles->updatePhone($account, $request->validated('phone'));

        return to_route($this->guard($request).'.profile.show')->with('status', 'Teléfono actualizado.');
    }

    public function showPhoto(Request $request, string $version): StreamedResponse
    {
        return $this->photoResponse($this->client($request), $version);
    }

    public function showPatientPhoto(Client $patient, string $version): StreamedResponse
    {
        Gate::authorize('view', $patient);

        return $this->photoResponse($patient, $version);
    }

    public function updatePhoto(UpdateProfilePhotoRequest $request): RedirectResponse
    {
        $client = $this->client($request);

        try {
            $this->profiles->updatePhoto($client, $request->validated('photo'));
        } catch (KnownException $exception) {
            return to_route('client.profile.show')->withErrors(['photo' => $exception->getMessage()]);
        }

        return to_route('client.profile.show')->with('status', 'Foto de perfil actualizada.');
    }

    public function updatePassword(UpdateProfilePasswordRequest $request): RedirectResponse
    {
        $account = $this->account($request);
        $guard = $this->guard($request);

        try {
            $account = $this->profiles->changePassword($account, $request->validated('current_password'), $request->validated('password'));
        } catch (KnownException $exception) {
            return to_route($guard.'.profile.show')->withErrors(['current_password' => $exception->getMessage()]);
        }

        Auth::guard($guard)->setUser($account);
        $request->session()->regenerate(true);

        return to_route($guard.'.profile.show')->with('status', 'Contraseña actualizada.');
    }

    private function account(Request $request): Client|User
    {
        $account = $request->user($this->guard($request));
        Gate::authorize('manageOwnProfile', $account);

        return $account;
    }

    private function client(Request $request): Client
    {
        $account = $this->account($request);
        abort_unless($account instanceof Client, 403);

        return $account;
    }

    private function photoResponse(Client $client, string $version): StreamedResponse
    {
        $photo = $this->photos->read($client, $version);
        abort_if($photo === null, 404);

        return response()->stream(function () use ($photo): void {
            try {
                fpassthru($photo['stream']);
            } finally {
                fclose($photo['stream']);
            }
        }, 200, [
            'Content-Type' => $photo['mime'],
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function guard(Request $request): string
    {
        return $request->routeIs('staff.*') ? 'staff' : 'client';
    }
}

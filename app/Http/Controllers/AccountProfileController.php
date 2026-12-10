<?php

namespace App\Http\Controllers;

use App\Exceptions\KnownException;
use App\Http\Requests\Auth\UpdateProfilePasswordRequest;
use App\Http\Requests\Auth\UpdateProfilePhoneRequest;
use App\Http\Resources\AccountProfileResource;
use App\Models\Client;
use App\Models\User;
use App\Services\AccountProfileService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class AccountProfileController extends Controller
{
    public function __construct(private readonly AccountProfileService $profiles) {}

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

    private function guard(Request $request): string
    {
        return $request->routeIs('staff.*') ? 'staff' : 'client';
    }
}

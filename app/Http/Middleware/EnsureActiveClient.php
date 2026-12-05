<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class EnsureActiveClient
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user('client')->is_active) {
            return $next($request);
        }

        Auth::guard('client')->logoutCurrentDevice();
        $request->session()->regenerate(true);
        Inertia::clearHistory();

        return to_route('public.login')->with('status', 'La cuenta de paciente está suspendida.');
    }
}

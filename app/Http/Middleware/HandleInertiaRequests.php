<?php

namespace App\Http\Middleware;

use App\Models\AuditEvent;
use App\Models\Client;
use App\Models\Doctor;
use App\Models\Insurance;
use App\Models\MedicalArea;
use App\Models\MedicalResult;
use App\Models\MedicalService;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Inertia\Middleware;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function version(Request $request): string
    {
        // Invalidate page history created before medical results were encrypted.
        return hash('xxh128', parent::version($request).':medical-results-history');
    }

    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'app' => [
                'locale' => $request->getLocale(),
                'name' => config('app.name'),
            ],
            'auth' => fn () => $this->authenticatedAccount($request),
        ];
    }

    private function authenticatedAccount(Request $request): ?array
    {
        $guards = match (true) {
            $request->routeIs('staff.*') => ['staff'],
            $request->routeIs('client.*') => ['client'],
            default => ['client', 'staff'],
        };

        foreach ($guards as $guard) {
            if ($account = Auth::guard($guard)->user()) {
                $sharedAccount = [
                    'type' => $guard,
                    'first_name' => $account->first_name,
                    'last_name' => $account->last_name,
                ];

                if ($account instanceof Client && $request->routeIs('client.*')) {
                    $version = $account->profilePhotoVersion();
                    $sharedAccount['profile_photo_url'] = $version === null ? null : route('client.profile.photo.show', $version);
                }

                if ($account instanceof User) {
                    if ($request->routeIs('staff.*')) {
                        $sharedAccount['profile_photo_url'] = $account->profile_photo;
                    }
                    $sharedAccount['roles'] = $account->getRoleNames()->values()->all();
                    $sharedAccount['permissions'] = $account->getAllPermissions()
                        ->pluck('name')
                        ->values()
                        ->all();
                    $sharedAccount['can_view_medical_results'] = Gate::forUser($account)->allows('viewAny', MedicalResult::class);
                    $sharedAccount['can_view_doctors'] = Gate::forUser($account)->allows('viewAny', Doctor::class);
                    $sharedAccount['can_view_schedules'] = Gate::forUser($account)->allows('viewSchedules', Doctor::class);
                    $sharedAccount['can_view_absences'] = Gate::forUser($account)->allows('viewAbsences', Doctor::class);
                    $sharedAccount['can_view_patients'] = Gate::forUser($account)->allows('viewAny', Client::class);
                    $sharedAccount['can_view_medical_areas'] = Gate::forUser($account)->allows('viewAny', MedicalArea::class);
                    $sharedAccount['can_view_medical_services'] = Gate::forUser($account)->allows('viewAny', MedicalService::class);
                    $sharedAccount['can_view_insurances'] = Gate::forUser($account)->allows('viewAny', Insurance::class);
                    $sharedAccount['can_view_users'] = Gate::forUser($account)->allows('viewAny', User::class);
                    $sharedAccount['can_view_roles'] = Gate::forUser($account)->allows('viewAny', Role::class);
                    $sharedAccount['can_view_permissions'] = Gate::forUser($account)->allows('viewAny', Permission::class);
                    $sharedAccount['can_view_audit'] = Gate::forUser($account)->allows('viewAny', AuditEvent::class);
                }

                return $sharedAccount;
            }
        }

        return null;
    }
}

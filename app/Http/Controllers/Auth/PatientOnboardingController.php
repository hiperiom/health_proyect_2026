<?php

namespace App\Http\Controllers\Auth;

use App\Contracts\GeoCatalogCacheInterface;
use App\Contracts\RoleRedirectResolverInterface;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\CompletePatientProfileRequest;
use App\Models\Role;
use App\Models\User;
use App\Models\UsersProfile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class PatientOnboardingController extends Controller
{
    public function __construct(
        protected GeoCatalogCacheInterface $geoCache,
        protected RoleRedirectResolverInterface $roleRedirect,
    ) {}

    public function welcome(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->needsPatientProfileCompletion()) {
            return $this->roleRedirect->redirectToHome($user);
        }

        return Inertia::render('auth/RegisterWelcome', [
            'userName' => $user->name,
            'userEmail' => (string) ($user->email ?? ''),
        ]);
    }

    public function logoutToLogin(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('login')->with(
            'status',
            'Tu cuenta fue creada correctamente. Inicia sesión cuando desees continuar y completar tu perfil de paciente.',
        );
    }

    public function showCompleteProfile(Request $request): Response|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        if (! $user->needsPatientProfileCompletion()) {
            return $this->roleRedirect->redirectToHome($user);
        }

        $profile = $user->usersProfile()->first();
        [$defaultFirstName, $defaultLastName] = $this->splitUserName($user->name);

        return Inertia::render('auth/CompletePatientProfile', [
            'userEmail' => (string) ($user->email ?? ''),
            'profile' => [
                'firstName' => $profile?->first_name ?? $defaultFirstName,
                'lastName' => $profile?->last_name ?? $defaultLastName,
                'nacionality' => $profile?->nacionality?->value ?? 'V',
                'dni' => $profile?->dni ?? '',
                'birthDate' => $profile?->birth_date?->toDateString() ?? '',
                'gender' => $profile?->gender?->value ?? '',
                'phoneMobile' => $profile?->phone_mobile ?? '',
                'phoneLandline' => $profile?->phone_landline ?? '',
                'stateId' => $profile?->state_id,
                'municipalityId' => $profile?->municipality_id,
                'address' => $profile?->address ?? '',
            ],
            'availableNacionalities' => $this->availableNacionalities(),
            'availableGenders' => $this->availableGenders(),
            'availableStates' => $this->geoCache->allStates(),
            'availableMunicipalities' => $this->geoCache->allMunicipalities(),
        ]);
    }

    public function storeCompleteProfile(CompletePatientProfileRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless(
            $user->needsPatientProfileCompletion() && $user->roles()->where('slug', 'paciente')->exists(),
            403,
        );

        $data = $request->validated();

        foreach (['state_id', 'municipality_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = ($data[$field] === '' || $data[$field] === null) ? null : (int) $data[$field];
            }
        }

        if (($data['state_id'] ?? null) === null) {
            $data['municipality_id'] = null;
        }

        $data['address'] = ($data['address'] ?? null) === '' ? null : ($data['address'] ?? null);
        $data['phone_landline'] = ($data['phone_landline'] ?? null) === '' ? null : ($data['phone_landline'] ?? null);

        DB::transaction(function () use ($user, $data): void {
            $patientRole = Role::query()->where('slug', 'paciente')->first();

            if ($user->active_role_id === null && $patientRole !== null) {
                $user->active_role_id = $patientRole->id;
            }

            $user->name = trim($data['first_name'].' '.$data['last_name']);
            $user->requires_profile_completion = false;
            $user->save();

            $profile = $user->usersProfile()->first();

            $profileAttributes = [
                'first_name' => $data['first_name'],
                'last_name' => $data['last_name'],
                'nacionality' => $data['nacionality'],
                'dni' => $data['dni'],
                'birth_date' => $data['birth_date'],
                'gender' => $data['gender'],
                'phone_mobile' => $data['phone_mobile'],
                'phone_landline' => $data['phone_landline'],
                'state_id' => $data['state_id'] ?? null,
                'municipality_id' => $data['municipality_id'] ?? null,
                'address' => $data['address'],
            ];

            if ($profile === null) {
                UsersProfile::create(array_merge($profileAttributes, [
                    'user_id' => $user->id,
                    'created_by_user_id' => $user->id,
                ]));
            } else {
                $profile->update($profileAttributes);
            }
        });

        Inertia::flash('toast', [
            'type' => 'success',
            'title' => 'Perfil completado',
            'message' => 'Tus datos de paciente fueron guardados correctamente. ¡Bienvenido a tu panel!',
        ]);

        return to_route('role.dashboard', ['role' => 'paciente']);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitUserName(string $name): array
    {
        $normalized = preg_replace('/\s+/', ' ', trim($name)) ?? '';

        if ($normalized === '') {
            return ['', ''];
        }

        $parts = explode(' ', $normalized, 2);

        return [$parts[0], $parts[1] ?? ''];
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function availableNacionalities(): array
    {
        return array_map(
            static fn (Nacionality $nacionality): array => [
                'value' => $nacionality->value,
                'label' => $nacionality->label(),
            ],
            Nacionality::cases(),
        );
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    private function availableGenders(): array
    {
        return array_map(
            static fn (Gender $gender): array => [
                'value' => $gender->value,
                'label' => $gender->label(),
            ],
            Gender::cases(),
        );
    }
}

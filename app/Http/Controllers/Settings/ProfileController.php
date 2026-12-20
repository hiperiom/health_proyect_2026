<?php

namespace App\Http\Controllers\Settings;

use App\Contracts\GeoCatalogCacheInterface;
use App\Enums\Gender;
use App\Enums\Nacionality;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Models\User;
use App\Models\UsersProfile;
use App\Support\AvatarCatalog;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    public function __construct(
        protected GeoCatalogCacheInterface $geoCache,
    ) {}

    /**
     * Show the user's profile settings page.
     */
    public function edit(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $user->loadMissing('usersProfile');
        $profile = $user->usersProfile->first();

        return Inertia::render('settings/Profile', [
            'mustVerifyEmail' => $user instanceof MustVerifyEmail,
            'status' => $request->session()->get('status'),
            'profile' => [
                'usersProfileId' => $profile?->id,
                'photoUrl' => $profile?->photo_url,
                'firstName' => $profile?->first_name,
                'lastName' => $profile?->last_name,
                'nacionality' => $profile?->nacionality?->value,
                'dni' => $profile?->dni,
                'birthDate' => $profile?->birth_date?->toDateString(),
                'gender' => $profile?->gender?->value,
                'phoneMobile' => $profile?->phone_mobile,
                'phoneLandline' => $profile?->phone_landline,
                'stateId' => $profile?->state_id,
                'municipalityId' => $profile?->municipality_id,
                'address' => $profile?->address,
                'statusLabel' => $user->status?->label(),
                'statusColorClass' => $user->status?->colorClass(),
            ],
            'availableNacionalities' => $this->availableNacionalities(),
            'availableGenders' => $this->availableGenders(),
            'availableStates' => $this->geoCache->allStates(),
            'availableMunicipalities' => $this->geoCache->allMunicipalities(),
        ]);
    }

    /**
     * Update the user's profile information.
     */
    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $data = $request->validated();

        foreach (['state_id', 'municipality_id'] as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = ($data[$field] === '' || $data[$field] === null) ? null : (int) $data[$field];
            }
        }

        if (array_key_exists('state_id', $data) && $data['state_id'] === null) {
            $data['municipality_id'] = null;
        }

        if (array_key_exists('address', $data) && $data['address'] === '') {
            $data['address'] = null;
        }

        if (array_key_exists('phone_landline', $data) && $data['phone_landline'] === '') {
            $data['phone_landline'] = null;
        }

        DB::transaction(function () use ($user, $data): void {
            $profile = $user->usersProfile()->first();

            $hasFirstName = array_key_exists('first_name', $data);
            $hasLastName = array_key_exists('last_name', $data);

            if ($hasFirstName || $hasLastName) {
                $fallbackFirstName = $profile !== null ? $profile->first_name : '';
                $fallbackLastName = $profile !== null ? $profile->last_name : '';
                $computedName = trim(
                    ((string) ($data['first_name'] ?? $fallbackFirstName)).' '
                    .((string) ($data['last_name'] ?? $fallbackLastName))
                );

                if ($computedName !== '') {
                    $user->name = $computedName;
                }
            } elseif (array_key_exists('name', $data)) {
                $user->name = (string) $data['name'];
            }

            if (array_key_exists('email', $data)) {
                $user->email = (string) $data['email'];
            }

            if ($user->isDirty('email')) {
                $user->email_verified_at = null;
            }

            $user->save();

            $nullableProfileKeys = ['phone_landline', 'state_id', 'municipality_id', 'address'];
            $profileFields = collect($data)
                ->only([
                    'first_name',
                    'last_name',
                    'nacionality',
                    'dni',
                    'birth_date',
                    'gender',
                    'phone_mobile',
                    'phone_landline',
                    'state_id',
                    'municipality_id',
                    'address',
                ])
                ->filter(fn (mixed $value, string $key): bool => $value !== null || in_array($key, $nullableProfileKeys, true))
                ->all();

            if ($profileFields !== []) {
                if ($profile === null) {
                    UsersProfile::create(array_merge($profileFields, [
                        'user_id' => $user->id,
                        'created_by_user_id' => $user->id,
                    ]));
                } else {
                    $profile->update($profileFields);
                }
            }

            if ($user->requires_profile_completion) {
                $user->load('usersProfile');

                if ($user->hasCompletePatientProfile()) {
                    $user->requires_profile_completion = false;
                    $user->save();
                }
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Perfil actualizado exitosamente.')]);

        return to_route('profile.edit');
    }

    /**
     * Check whether an email address is already taken by another user.
     */
    public function checkEmail(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $email = trim((string) $validated['email']);

        $exists = User::query()
            ->where('id', '!=', $user->id)
            ->where('email', $email)
            ->exists();

        return response()->json(['exists' => $exists]);
    }

    /**
     * Check whether a national ID document number is already taken by another user profile.
     */
    public function checkDni(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'dni' => ['required', 'string', 'max:50', 'regex:/^\d+$/'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $dni = trim((string) $validated['dni']);

        $exists = UsersProfile::query()
            ->where('user_id', '!=', $user->id)
            ->where('dni', $dni)
            ->exists();

        return response()->json(['exists' => $exists]);
    }

    /**
     * Store or replace the authenticated user's profile photograph.
     */
    public function photoStore(Request $request): RedirectResponse
    {
        $request->validate([
            'photo' => ['required', 'file', 'image', 'mimes:png,jpg,jpeg', 'max:5120'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $profile = $user->usersProfile()->first();

        if ($profile === null) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Primero debes completar y guardar los datos de tu perfil antes de subir una fotografía.'),
            ]);

            return back();
        }

        $photo = $request->file('photo');

        if (! $photo instanceof UploadedFile) {
            return back();
        }

        $this->deletePhotoFile($profile);

        $extension = $photo->getClientOriginalExtension();
        $filename = sprintf('%s-%s.%s', $profile->id, (string) Str::ulid(), strtolower($extension));
        $path = $photo->storeAs(
            "users-profiles/photos/{$profile->id}",
            $filename,
            'public',
        );

        $profile->update(['photo_path' => $path]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Foto de perfil actualizada.')]);
        Inertia::flash('userProfilePhotoUrl', $profile->fresh()?->photo_url);

        return back();
    }

    /**
     * Remove the authenticated user's profile photograph.
     */
    public function photoDestroy(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $profile = $user->usersProfile()->first();

        if ($profile === null) {
            Inertia::flash('toast', [
                'type' => 'error',
                'message' => __('Tu usuario no tiene un perfil asociado.'),
            ]);

            return back();
        }

        $this->deletePhotoFile($profile);
        $profile->update(['photo_path' => null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Foto de perfil eliminada.')]);
        Inertia::flash('userProfilePhotoUrl', null);

        return back();
    }

    /**
     * Delete the user's profile.
     */
    public function destroy(ProfileDeleteRequest $request): RedirectResponse
    {
        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }

    protected function deletePhotoFile(UsersProfile $profile): void
    {
        if (
            $profile->photo_path
            && ! AvatarCatalog::isPresetPath($profile->photo_path)
            && Storage::disk('public')->exists($profile->photo_path)
        ) {
            Storage::disk('public')->delete($profile->photo_path);
        }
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

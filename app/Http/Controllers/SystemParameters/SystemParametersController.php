<?php

namespace App\Http\Controllers\SystemParameters;

use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentModality;
use App\Http\Controllers\Controller;
use App\Http\Requests\SystemParameters\UpdateSystemParametersRequest;
use App\Models\SystemParameter;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class SystemParametersController extends Controller
{
    public function __construct(
        protected SystemParameterServiceInterface $service,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', SystemParameter::class);

        return Inertia::render('system_parameters/Index', [
            'parameters' => $this->service->getGeneralParameters(),
            'can' => [
                'update' => $request->user()?->can('update', SystemParameter::class) ?? false,
                'updateBranding' => $request->user()?->can('updateBranding', SystemParameter::class) ?? false,
                'updateFeatures' => $request->user()?->can('updateFeatures', SystemParameter::class) ?? false,
            ],
        ]);
    }

    public function update(UpdateSystemParametersRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $validated = $request->validated();

        $this->service->updateAppName(
            (string) $validated['app_name'],
            $user,
        );

        if ($user->can('updateBranding', SystemParameter::class) && $request->containsBrandingPayload()) {
            $this->service->updateBranding(
                $validated,
                $request->file('logo_color'),
                $request->file('logo_mono'),
                $user,
            );
        }

        if (array_key_exists('appointment_max_file_size_mb', $validated)) {
            $this->service->updateAppointmentMaxFileSizeMb(
                (int) $validated['appointment_max_file_size_mb'],
                $user,
            );
        }

        if (array_key_exists('user_private_storage_quota_mb', $validated)) {
            $this->service->updateUserPrivateStorageQuotaMb(
                (int) $validated['user_private_storage_quota_mb'],
                $user,
            );
        }

        if (array_key_exists('auto_confirm_appointments', $validated)) {
            $this->service->updateAutoConfirmAppointments(
                (bool) $validated['auto_confirm_appointments'],
                $user,
            );
        }

        if (array_key_exists('no_show_penalty_enabled', $validated)) {
            $this->service->updateNoShowPenaltyEnabled(
                (bool) $validated['no_show_penalty_enabled'],
                $user,
            );
        }

        if (array_key_exists('doctor_can_manage_schedules', $validated)) {
            $this->service->updateDoctorCanManageSchedules(
                (bool) $validated['doctor_can_manage_schedules'],
                $user,
            );
        }

        if ($user->can('updateFeatures', SystemParameter::class) && $request->containsFeaturesPayload()) {
            $hasModalityPayload = array_key_exists('feature_appointment_in_person_enabled', $validated)
                || array_key_exists('feature_appointment_video_enabled', $validated)
                || array_key_exists('feature_appointment_laboratory_enabled', $validated);

            if ($hasModalityPayload) {
                $inPersonEnabled = array_key_exists('feature_appointment_in_person_enabled', $validated)
                    ? (bool) $validated['feature_appointment_in_person_enabled']
                    : $this->service->isAppointmentModalityEnabled(AppointmentModality::InPerson);
                $videoEnabled = array_key_exists('feature_appointment_video_enabled', $validated)
                    ? (bool) $validated['feature_appointment_video_enabled']
                    : $this->service->isAppointmentModalityEnabled(AppointmentModality::Video);
                $laboratoryEnabled = array_key_exists('feature_appointment_laboratory_enabled', $validated)
                    ? (bool) $validated['feature_appointment_laboratory_enabled']
                    : $this->service->isAppointmentModalityEnabled(AppointmentModality::Laboratory);

                $this->service->updateAppointmentModalityFeatures(
                    $inPersonEnabled,
                    $videoEnabled,
                    $laboratoryEnabled,
                    $user,
                );
            }

            if (array_key_exists('feature_patient_promotions_enabled', $validated)) {
                $this->service->updatePatientPromotionsFeature(
                    (bool) $validated['feature_patient_promotions_enabled'],
                    $user,
                );
            }
        }

        Inertia::flash('toast', [
            'type' => 'success',
            'message' => 'Parámetros del sistema actualizados correctamente.',
        ]);

        return to_route('system-parameters.index');
    }
}

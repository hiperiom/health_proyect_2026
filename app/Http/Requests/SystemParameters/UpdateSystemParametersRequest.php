<?php

namespace App\Http\Requests\SystemParameters;

use App\Contracts\SystemParameterServiceInterface;
use App\Enums\AppointmentModality;
use App\Models\SystemParameter;
use App\Support\SvgSanitizer;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class UpdateSystemParametersRequest extends FormRequest
{
    /**
     * @var list<string>
     */
    public const BRANDING_FIELDS = [
        'app_subtitle',
        'app_title_accent_text',
        'app_title_primary_color',
        'app_title_accent_color',
        'app_logo_variant',
        'logo_color',
        'logo_mono',
        'reset_logo_color',
        'reset_logo_mono',
    ];

    /**
     * @var list<string>
     */
    public const FEATURE_FIELDS = [
        'feature_appointment_in_person_enabled',
        'feature_appointment_video_enabled',
        'feature_appointment_laboratory_enabled',
        'feature_patient_promotions_enabled',
    ];

    public function authorize(): bool
    {
        $user = $this->user();

        if (! ($user?->can('update', SystemParameter::class) ?? false)) {
            return false;
        }

        if ($this->containsBrandingPayload() && ! $user->can('updateBranding', SystemParameter::class)) {
            return false;
        }

        if ($this->containsFeaturesPayload() && ! $user->can('updateFeatures', SystemParameter::class)) {
            return false;
        }

        return true;
    }

    public function containsBrandingPayload(): bool
    {
        foreach (self::BRANDING_FIELDS as $field) {
            if ($this->exists($field) || $this->hasFile($field)) {
                return true;
            }
        }

        return false;
    }

    public function containsFeaturesPayload(): bool
    {
        foreach (self::FEATURE_FIELDS as $field) {
            if ($this->exists($field)) {
                return true;
            }
        }

        return false;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        $rawAppName = $this->input('app_name');

        if (is_string($rawAppName)) {
            $merge['app_name'] = trim((string) (preg_replace('/\s+/', ' ', $rawAppName) ?? $rawAppName));
        }

        if ($this->exists('app_subtitle')) {
            $rawSubtitle = $this->input('app_subtitle');
            if (is_string($rawSubtitle)) {
                $merge['app_subtitle'] = trim((string) (preg_replace('/\s+/', ' ', $rawSubtitle) ?? $rawSubtitle));
            } elseif ($rawSubtitle === null) {
                $merge['app_subtitle'] = '';
            }
        }

        if ($this->exists('app_title_accent_text')) {
            $rawAccent = $this->input('app_title_accent_text');
            if (is_string($rawAccent)) {
                $merge['app_title_accent_text'] = trim((string) (preg_replace('/\s+/', ' ', $rawAccent) ?? $rawAccent));
            } elseif ($rawAccent === null) {
                $merge['app_title_accent_text'] = '';
            }
        }

        foreach (['app_title_primary_color', 'app_title_accent_color'] as $colorField) {
            if ($this->has($colorField) && is_string($this->input($colorField))) {
                $merge[$colorField] = strtoupper(trim($this->input($colorField)));
            }
        }

        if ($this->has('app_logo_variant') && is_string($this->input('app_logo_variant'))) {
            $merge['app_logo_variant'] = strtolower(trim($this->input('app_logo_variant')));
        }

        if ($this->has('appointment_max_file_size_mb') && is_string($this->input('appointment_max_file_size_mb'))) {
            $merge['appointment_max_file_size_mb'] = trim($this->input('appointment_max_file_size_mb'));
        }

        if ($this->has('user_private_storage_quota_mb') && is_string($this->input('user_private_storage_quota_mb'))) {
            $merge['user_private_storage_quota_mb'] = trim($this->input('user_private_storage_quota_mb'));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, list<string|Closure>>
     */
    public function rules(): array
    {
        $safeLogoRule = static function (string $attribute, mixed $value, Closure $fail): void {
            if (! $value instanceof UploadedFile) {
                return;
            }

            $ext = strtolower($value->getClientOriginalExtension());
            $mime = strtolower((string) $value->getMimeType());
            $isSvg = $ext === 'svg' || str_contains($mime, 'svg');

            if ($isSvg) {
                $content = @file_get_contents($value->getRealPath());

                if (! is_string($content) || ! SvgSanitizer::isSafeBrandSvg($content)) {
                    $fail('El archivo SVG contiene etiquetas o atributos no permitidos, o no es un SVG válido.');
                }

                return;
            }

            $imageInfo = @getimagesize($value->getRealPath());

            if ($imageInfo === false) {
                $fail('El archivo seleccionado no es una imagen válida.');

                return;
            }

            if ($imageInfo[0] > 2048 || $imageInfo[1] > 2048) {
                $fail('La imagen no puede superar las dimensiones máximas de 2048 × 2048 píxeles.');
            }
        };

        return [
            'app_name' => [
                'required',
                'string',
                'min:2',
                'max:80',
                'regex:/^[\p{L}\p{N}\s\.\-\_&\/\(\)\+]+$/u',
            ],
            'app_subtitle' => [
                'sometimes',
                'nullable',
                'string',
                'max:100',
                'regex:/^[\p{L}\p{N}\s\.\-\_&\/\(\)\+·,:]*$/u',
            ],
            'app_title_accent_text' => [
                'sometimes',
                'nullable',
                'string',
                'max:80',
                'regex:/^[\p{L}\p{N}\s\.\-\_&\/\(\)\+]*$/u',
            ],
            'app_title_primary_color' => [
                'sometimes',
                'required',
                'string',
                'regex:/^#[0-9A-Fa-f]{6}$/',
            ],
            'app_title_accent_color' => [
                'sometimes',
                'required',
                'string',
                'regex:/^#[0-9A-Fa-f]{6}$/',
            ],
            'app_logo_variant' => [
                'sometimes',
                'required',
                'string',
                'in:color,mono',
            ],
            'logo_color' => [
                'sometimes',
                'nullable',
                'file',
                'mimes:png,jpg,jpeg,webp,svg',
                'max:2048',
                $safeLogoRule,
            ],
            'logo_mono' => [
                'sometimes',
                'nullable',
                'file',
                'mimes:png,jpg,jpeg,webp,svg',
                'max:2048',
                $safeLogoRule,
            ],
            'reset_logo_color' => [
                'sometimes',
                'boolean',
            ],
            'reset_logo_mono' => [
                'sometimes',
                'boolean',
            ],
            'appointment_max_file_size_mb' => [
                'sometimes',
                'required',
                'integer',
                'min:'.SystemParameter::MIN_APPOINTMENT_MAX_FILE_SIZE_MB,
                'max:'.SystemParameter::MAX_APPOINTMENT_MAX_FILE_SIZE_MB,
            ],
            'user_private_storage_quota_mb' => [
                'sometimes',
                'required',
                'integer',
                'min:'.SystemParameter::MIN_USER_PRIVATE_STORAGE_QUOTA_MB,
                'max:'.SystemParameter::MAX_USER_PRIVATE_STORAGE_QUOTA_MB,
            ],
            'auto_confirm_appointments' => [
                'sometimes',
                'boolean',
            ],
            'no_show_penalty_enabled' => [
                'sometimes',
                'boolean',
            ],
            'doctor_can_manage_schedules' => [
                'sometimes',
                'boolean',
            ],
            'feature_appointment_in_person_enabled' => [
                'sometimes',
                'boolean',
            ],
            'feature_appointment_video_enabled' => [
                'sometimes',
                'boolean',
            ],
            'feature_appointment_laboratory_enabled' => [
                'sometimes',
                'boolean',
            ],
            'feature_patient_promotions_enabled' => [
                'sometimes',
                'boolean',
            ],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if (! $this->containsFeaturesPayload()) {
                    return;
                }

                $service = app(SystemParameterServiceInterface::class);

                $inPerson = $this->has('feature_appointment_in_person_enabled')
                    ? $this->boolean('feature_appointment_in_person_enabled')
                    : $service->isAppointmentModalityEnabled(AppointmentModality::InPerson);

                $video = $this->has('feature_appointment_video_enabled')
                    ? $this->boolean('feature_appointment_video_enabled')
                    : $service->isAppointmentModalityEnabled(AppointmentModality::Video);

                $laboratory = $this->has('feature_appointment_laboratory_enabled')
                    ? $this->boolean('feature_appointment_laboratory_enabled')
                    : $service->isAppointmentModalityEnabled(AppointmentModality::Laboratory);

                if (! $inPerson && ! $video && ! $laboratory) {
                    $message = 'Debe permanecer activa al menos una modalidad para la creación de citas.';
                    $validator->errors()->add('appointment_modalities_feature', $message);
                    $validator->errors()->add('feature_appointment_in_person_enabled', $message);
                }
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'app_name.required' => 'El nombre de la aplicación es obligatorio.',
            'app_name.string' => 'El nombre de la aplicación debe ser una cadena de texto válida.',
            'app_name.min' => 'El nombre de la aplicación debe tener al menos :min caracteres.',
            'app_name.max' => 'El nombre de la aplicación no puede superar los :max caracteres.',
            'app_name.regex' => 'El nombre de la aplicación solo puede contener letras, números, espacios y los símbolos . - _ & / ( ) +.',
            'app_subtitle.max' => 'El subtítulo no puede superar los :max caracteres.',
            'app_subtitle.regex' => 'El subtítulo solo puede contener letras, números, espacios y signos de puntuación básicos.',
            'app_title_accent_text.max' => 'El segmento resaltado no puede superar los :max caracteres.',
            'app_title_accent_text.regex' => 'El segmento resaltado solo puede contener letras, números, espacios y los símbolos . - _ & / ( ) +.',
            'app_title_primary_color.required' => 'El color primario del título es obligatorio.',
            'app_title_primary_color.regex' => 'El color primario debe tener un formato hexadecimal válido (ej. #0F7682).',
            'app_title_accent_color.required' => 'El color secundario del título es obligatorio.',
            'app_title_accent_color.regex' => 'El color secundario debe tener un formato hexadecimal válido (ej. #CE8514).',
            'app_logo_variant.in' => 'La variante de logotipo debe ser a color o monocromático.',
            'logo_color.file' => 'El logotipo a color debe ser un archivo válido.',
            'logo_color.mimes' => 'El logotipo a color debe ser PNG, JPG, WEBP o SVG.',
            'logo_color.max' => 'El logotipo a color no puede superar los 2 MB.',
            'logo_mono.file' => 'El logotipo monocromático debe ser un archivo válido.',
            'logo_mono.mimes' => 'El logotipo monocromático debe ser PNG, JPG, WEBP o SVG.',
            'logo_mono.max' => 'El logotipo monocromático no puede superar los 2 MB.',
            'appointment_max_file_size_mb.required' => 'El peso máximo por archivo en Nueva Cita es obligatorio.',
            'appointment_max_file_size_mb.integer' => 'El peso máximo por archivo debe ser un número entero en megabytes.',
            'appointment_max_file_size_mb.min' => 'El peso máximo por archivo debe ser de al menos :min MB.',
            'appointment_max_file_size_mb.max' => 'El peso máximo por archivo no puede superar los :max MB.',
            'user_private_storage_quota_mb.required' => 'La cuota máxima de almacenamiento privado por usuario es obligatoria.',
            'user_private_storage_quota_mb.integer' => 'La cuota máxima de almacenamiento privado debe ser un número entero en megabytes.',
            'user_private_storage_quota_mb.min' => 'La cuota máxima de almacenamiento privado debe ser de al menos :min MB.',
            'user_private_storage_quota_mb.max' => 'La cuota máxima de almacenamiento privado no puede superar los :max MB.',
            'auto_confirm_appointments.boolean' => 'La confirmación automática de citas debe ser verdadero o falso.',
            'no_show_penalty_enabled.boolean' => 'La penalización por inasistencias debe ser verdadero o falso.',
            'doctor_can_manage_schedules.boolean' => 'La opción para permitir al doctor crear o renovar agenda debe ser verdadero o falso.',
            'feature_appointment_in_person_enabled.boolean' => 'El estado de citas presenciales debe ser verdadero o falso.',
            'feature_appointment_video_enabled.boolean' => 'El estado de citas por videollamada debe ser verdadero o falso.',
            'feature_appointment_laboratory_enabled.boolean' => 'El estado de citas de laboratorio debe ser verdadero o falso.',
            'feature_patient_promotions_enabled.boolean' => 'El estado de promociones y destacados debe ser verdadero o falso.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'app_name' => 'nombre de la aplicación',
            'app_subtitle' => 'subtítulo de marca',
            'app_title_accent_text' => 'segmento resaltado del título',
            'app_title_primary_color' => 'color primario del título',
            'app_title_accent_color' => 'color secundario del título',
            'app_logo_variant' => 'variante de logotipo',
            'logo_color' => 'logotipo a color',
            'logo_mono' => 'logotipo monocromático',
            'appointment_max_file_size_mb' => 'peso máximo por archivo en citas',
            'user_private_storage_quota_mb' => 'cuota máxima de almacenamiento privado por usuario',
            'auto_confirm_appointments' => 'confirmación automática de citas',
            'no_show_penalty_enabled' => 'penalización por inasistencias consecutivas',
            'doctor_can_manage_schedules' => 'permitir al doctor crear o renovar agenda',
            'feature_appointment_in_person_enabled' => 'modalidad de citas presenciales',
            'feature_appointment_video_enabled' => 'modalidad de citas por videollamada',
            'feature_appointment_laboratory_enabled' => 'modalidad de citas de laboratorio',
            'feature_patient_promotions_enabled' => 'promociones y destacados',
        ];
    }
}

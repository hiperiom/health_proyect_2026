export type AppLogoVariant = 'color' | 'mono';

export type AppBranding = {
    app_name: string;
    subtitle: string;
    title_accent_text: string;
    title_primary_color: string;
    title_accent_color: string;
    logo_variant: AppLogoVariant;
    logo_color_url: string;
    logo_mono_url: string;
    active_logo_url: string;
    is_custom_logo_color: boolean;
    is_custom_logo_mono: boolean;
};

export type SystemParameterUpdatedBy = {
    id: number;
    name: string;
    email: string;
};

export type SystemGeneralParameters = {
    app_name: string;
    default_app_name: string;
    is_custom_app_name: boolean;
    app_subtitle: string;
    default_app_subtitle: string;
    app_title_accent_text: string;
    default_app_title_accent_text: string;
    app_title_primary_color: string;
    default_app_title_primary_color: string;
    app_title_accent_color: string;
    default_app_title_accent_color: string;
    app_logo_variant: AppLogoVariant;
    default_app_logo_variant: AppLogoVariant;
    logo_color_url: string;
    default_logo_color_url: string;
    logo_mono_url: string;
    default_logo_mono_url: string;
    active_logo_url: string;
    is_custom_logo_color: boolean;
    is_custom_logo_mono: boolean;
    is_custom_branding: boolean;
    appointment_max_file_size_mb: number;
    default_appointment_max_file_size_mb: number;
    min_appointment_max_file_size_mb: number;
    max_appointment_max_file_size_mb: number;
    is_custom_appointment_max_file_size_mb: boolean;
    user_private_storage_quota_mb: number;
    default_user_private_storage_quota_mb: number;
    min_user_private_storage_quota_mb: number;
    max_user_private_storage_quota_mb: number;
    is_custom_user_private_storage_quota_mb: boolean;
    auto_confirm_appointments: boolean;
    default_auto_confirm_appointments: boolean;
    is_custom_auto_confirm_appointments: boolean;
    no_show_penalty_enabled: boolean;
    default_no_show_penalty_enabled: boolean;
    is_custom_no_show_penalty_enabled: boolean;
    feature_appointment_in_person_enabled: boolean;
    default_feature_appointment_in_person_enabled: boolean;
    feature_appointment_video_enabled: boolean;
    default_feature_appointment_video_enabled: boolean;
    feature_appointment_laboratory_enabled: boolean;
    default_feature_appointment_laboratory_enabled: boolean;
    feature_patient_promotions_enabled: boolean;
    default_feature_patient_promotions_enabled: boolean;
    doctor_can_manage_schedules: boolean;
    default_doctor_can_manage_schedules: boolean;
    is_custom_doctor_can_manage_schedules: boolean;
    is_custom_features: boolean;
    updated_at: string | null;
    updated_by: SystemParameterUpdatedBy | null;
};

export type SystemParametersCapabilities = {
    update: boolean;
    updateBranding: boolean;
    updateFeatures: boolean;
};

export type SystemParametersPageProps = {
    parameters: SystemGeneralParameters;
    can: SystemParametersCapabilities;
};

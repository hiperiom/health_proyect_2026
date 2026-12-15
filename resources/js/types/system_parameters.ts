export type SystemParameterUpdatedBy = {
    id: number;
    name: string;
    email: string;
};

export type SystemGeneralParameters = {
    app_name: string;
    default_app_name: string;
    is_custom_app_name: boolean;
    appointment_max_file_size_mb: number;
    default_appointment_max_file_size_mb: number;
    min_appointment_max_file_size_mb: number;
    max_appointment_max_file_size_mb: number;
    is_custom_appointment_max_file_size_mb: boolean;
    updated_at: string | null;
    updated_by: SystemParameterUpdatedBy | null;
};

export type SystemParametersCapabilities = {
    update: boolean;
};

export type SystemParametersPageProps = {
    parameters: SystemGeneralParameters;
    can: SystemParametersCapabilities;
};

export type TimelineCategory =
    | 'appointment'
    | 'history'
    | 'vitals'
    | 'consultation'
    | 'prescription'
    | 'diagnostic'
    | 'admission_procedure'
    | 'milestone';

export type TimelineRoleView = 'doctor' | 'nursing' | 'patient' | 'admin';

export type ClinicalRecordStatusValue =
    | 'draft'
    | 'signed'
    | 'amended'
    | 'entered_in_error';

export type TimelineEntityType =
    | 'appointment_booking'
    | 'medical_history'
    | 'vital_sign'
    | 'clinical_note'
    | 'prescription'
    | 'diagnostic_report'
    | 'hospital_admission'
    | 'clinical_procedure'
    | 'milestone';

export interface TimelineActiveAppointment {
    id: number;
    event_id: string;
    code: string;
    modality: string;
    modality_label: string;
    status: string;
    status_label: string;
    status_tone: string;
    specialty_id: number | null;
    specialty_name: string;
    doctor_name: string | null;
    location: string | null;
    appointment_date: string | null;
    appointment_time: string | null;
    date_time_label: string;
    consultation_reason: string | null;
    episode_id: number | null;
    episode_code: string | null;
    can_join_video_room: boolean;
    video_room_url: string | null;
    dashboard_url: string | null;
}

export interface TimelineCapabilities {
    roleView: TimelineRoleView;
    canCreateSoapNote: boolean;
    canCreateNursingNote: boolean;
    canRecordVitals: boolean;
    canCreatePrescription: boolean;
    canOrderDiagnostic: boolean;
    canCollectSample: boolean;
    canValidatePatientStudy: boolean;
    canCreateAdmissionProcedure: boolean;
    canManageHistory: boolean;
    canManageAlerts: boolean;
    canUploadPatientStudy: boolean;
    canCreateAddendum: boolean;
    canSearchAllPatients: boolean;
}

export interface TimelinePatientOption {
    id: number;
    mrn: string;
    patient_name: string;
    is_self?: boolean;
    dni: string | null;
    blood_type: string | null;
    status: string;
    episodes_count?: number;
    activities_count?: number;
}

export interface PatientAllergyItem {
    id: number;
    substance: string;
    category: string;
    criticality: 'low' | 'high' | 'unable_to_assess' | string;
    reaction: string | null;
    clinical_status: string;
    recorded_at: string | null;
}

export interface PatientConditionItem {
    id: number;
    coding_system: string;
    code: string | null;
    display_name: string;
    category: 'chronic' | 'alert' | 'problem' | string;
    severity: string | null;
    clinical_status: string;
    is_pinned_alert: boolean;
    onset_date: string | null;
    notes: string | null;
}

export interface TimelineVitalsSummary {
    blood_pressure?: string | null;
    heart_rate?: number | null;
    respiratory_rate?: number | null;
    temperature_c?: number | null;
    spo2?: number | null;
    weight_kg?: number | null;
    height_cm?: number | null;
    bmi?: number | null;
    glucose_mg_dl?: number | null;
}

export interface TimelineSelectedRecord {
    id: number;
    mrn: string;
    mrn_verified: boolean;
    fhir_uuid: string;
    status: string;
    blood_type: string | null;
    allergies: string[];
    structured_allergies: PatientAllergyItem[];
    conditions: PatientConditionItem[];
    chronic_medications: string[];
    medical_history: string | null;
    emergency_contact_name: string | null;
    emergency_contact_phone: string | null;
    opened_at: string | null;
    patient: {
        id: number | null;
        name: string;
        email: string | null;
        dni: string | null;
        age: number | null;
        gender: string | null;
        phone: string | null;
    };
    latest_vitals: TimelineVitalsSummary | null;
    latest_vitals_at: string | null;
}

export interface TimelineEpisodeSummary {
    id: number;
    episode_code: string;
    episode_type: string;
    episode_type_label: string;
    modality: string | null;
    status: string;
    status_label: string;
    encounter_status: string;
    triage_level: string | null;
    chief_complaint: string;
    primary_diagnosis_code: string | null;
    primary_diagnosis_name: string | null;
    specialty_name: string | null;
    doctor_name: string | null;
    opened_at: string | null;
    closed_at: string | null;
}

export interface TimelineAddendumItem {
    id: number;
    addendum_code: string;
    reason_type: string;
    reason_label: string;
    content: string;
    author_name: string;
    author_role: string;
    signed_at: string | null;
    signature_hash_short: string;
}

export interface TimelinePrescriptionItem {
    id: number;
    medication_name: string;
    active_ingredient: string | null;
    dosage: string;
    route: string | null;
    frequency: string;
    duration_days: number | null;
    quantity: string | null;
    instructions: string | null;
    is_chronic: boolean;
}

export interface TimelineEventItem {
    id: string;
    entity_type: TimelineEntityType;
    entity_id: number;
    category: TimelineCategory;
    category_label: string;
    code: string;
    title: string;
    subtitle: string;
    occurred_at: string | null;
    date_key: string;
    time_label: string;
    status: ClinicalRecordStatusValue | string;
    status_label: string;
    visibility: 'patient_visible' | 'clinical_internal';
    is_immutable: boolean;
    can_sign: boolean;
    can_amend: boolean;
    can_validate: boolean;
    can_release: boolean;
    print_url: string | null;
    signed_at: string | null;
    signed_by_name: string | null;
    signature_hash_short: string | null;
    author_name: string | null;
    author_role: string | null;
    specialty_id: number | null;
    specialty_name: string | null;
    episode_id: number | null;
    episode_code: string | null;
    encounter_modality: string | null;
    payload: Record<string, any>;
    addenda: TimelineAddendumItem[];
}

export interface TimelineStats {
    totalEvents: number;
    activeAppointments: number;
    history: number;
    vitals: number;
    consultations: number;
    prescriptions: number;
    diagnostics: number;
    admissionsProcedures: number;
    pendingValidations: number;
}

export interface TimelineCatalogs {
    specialties: Array<{ id: number; name: string }>;
    doctors: Array<{ id: number; name: string }>;
}

export interface TimelineFilters {
    category: string;
    specialty_id: number | null;
    date_from: string | null;
    date_to: string | null;
    search: string;
}

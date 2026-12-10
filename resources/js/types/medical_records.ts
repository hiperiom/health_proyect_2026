export type MedicalRecordStatus = 'active' | 'archived';

export type ClinicalEpisodeTypeValue = 'emergency' | 'outpatient_consultation';

export type ClinicalEpisodeStatusValue =
    | 'open'
    | 'in_followup'
    | 'resolved'
    | 'referred';

export type ClinicalActivityTypeValue =
    | 'planned_consultation'
    | 'episode_followup'
    | 'emergency_attention'
    | 'lab_exam'
    | 'specialist_referral';

export type LabFlagValue = 'normal' | 'abnormal' | 'critical';

export interface ClinicalVitals {
    blood_pressure?: string | null;
    heart_rate?: number | string | null;
    resp_rate?: number | string | null;
    temperature?: number | string | null;
    spo2?: number | string | null;
    weight_kg?: number | string | null;
}

export interface MedicalRecordPatientSummary {
    id: number | null;
    name: string;
    email: string | null;
    dni: string | null;
    birth_date?: string | null;
    age: number | null;
    gender: string | null;
    phone: string | null;
    address?: string | null;
}

export interface MedicalRecordListItem {
    id: number;
    mrn: string;
    mrn_verified: boolean;
    fhir_uuid: string;
    status: MedicalRecordStatus;
    blood_type: string | null;
    allergies: string[];
    allergies_count: number;
    chronic_medications: string[];
    medical_history: string | null;
    surgical_history: string | null;
    family_history: string | null;
    emergency_contact_name: string | null;
    emergency_contact_phone: string | null;
    emergency_contact_relationship: string | null;
    episodes_count: number;
    open_episodes_count: number;
    emergency_episodes_count: number;
    activities_count: number;
    opened_at: string | null;
    opened_by_name: string | null;
    patient: MedicalRecordPatientSummary;
}

export interface MedicalRecordMetrics {
    totalRecords: number;
    activeRecords: number;
    openEpisodes: number;
    activeEmergencies: number;
    specialistReferrals: number;
}

export interface LinkedAppointmentBooking {
    id: number;
    code: string;
    specialty_name: string;
    doctor_name: string;
    outpatient_center: string;
    appointment_date: string | null;
    appointment_time: string;
    consultation_reason: string;
    status: string;
}

export interface ClinicalActivityItem {
    id: number;
    activity_code: string;
    activity_type: ClinicalActivityTypeValue;
    activity_type_label: string;
    title: string;
    clinical_episode_id: number | null;
    episode_code: string | null;
    episode_type: ClinicalEpisodeTypeValue | null;
    specialty_name: string | null;
    doctor_name: string | null;
    ambulatory_name: string | null;
    performed_by_name: string | null;
    subjective: string | null;
    objective: string | null;
    assessment: string | null;
    plan: string | null;
    vitals: ClinicalVitals | null;
    diagnosis_code: string | null;
    diagnosis_name: string | null;
    lab_test_name: string | null;
    lab_result_summary: string | null;
    lab_reference_range: string | null;
    lab_flag: LabFlagValue | null;
    occurred_at: string | null;
    appointment_booking: LinkedAppointmentBooking | null;
}

export interface ClinicalEpisodeItem {
    id: number;
    episode_code: string;
    episode_type: ClinicalEpisodeTypeValue;
    episode_type_label: string;
    status: ClinicalEpisodeStatusValue;
    status_label: string;
    triage_level: string | null;
    chief_complaint: string;
    primary_diagnosis_code: string | null;
    primary_diagnosis_name: string | null;
    discharge_summary: string | null;
    ambulatory_id: number | null;
    ambulatory_name: string | null;
    medical_specialty_id: number | null;
    specialty_name: string | null;
    attending_doctor_id: number | null;
    doctor_name: string | null;
    opened_at: string | null;
    closed_at: string | null;
    activities_count: number;
    activities: ClinicalActivityItem[];
}

export interface MedicalRecordDetail {
    id: number;
    mrn: string;
    mrn_verified: boolean;
    fhir_uuid: string;
    status: MedicalRecordStatus;
    blood_type: string | null;
    allergies: string[];
    chronic_medications: string[];
    medical_history: string | null;
    surgical_history: string | null;
    family_history: string | null;
    emergency_contact_name: string | null;
    emergency_contact_phone: string | null;
    emergency_contact_relationship: string | null;
    opened_at: string | null;
    opened_by_name: string | null;
    patient: MedicalRecordPatientSummary;
    latest_vitals: ClinicalVitals | null;
    latest_vitals_at: string | null;
}

export interface MedicalRecordCatalogs {
    specialties: Array<{ id: number; name: string }>;
    doctors: Array<{
        id: number;
        name: string;
        specialty_ids: number[];
        specialty_names: string[];
    }>;
    ambulatories: Array<{ id: number; name: string }>;
}

export interface PatientLookupResponse {
    found: boolean;
    patient: {
        id: number;
        name: string;
        email: string;
        dni: string | null;
        birthDate: string | null;
        age: number | null;
        gender: string | null;
        phone: string | null;
    } | null;
    existingRecord: {
        id: number;
        mrn: string;
    } | null;
}

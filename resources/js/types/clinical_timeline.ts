import type {
    ClinicalEpisodeStatusValue,
    ClinicalEpisodeTypeValue,
    ClinicalVitals,
    LabFlagValue,
} from '@/types/medical_records';

export type TimelineCategory =
    | 'emergency'
    | 'consultation'
    | 'lab'
    | 'referral'
    | 'milestone';

export interface TimelinePatientOption {
    id: number;
    mrn: string;
    patient_name: string;
    dni: string | null;
    blood_type: string | null;
    status: string;
    episodes_count: number;
    activities_count: number;
}

export interface TimelineSelectedRecord {
    id: number;
    mrn: string;
    mrn_verified: boolean;
    fhir_uuid: string;
    status: string;
    blood_type: string | null;
    allergies: string[];
    chronic_medications: string[];
    medical_history: string | null;
    emergency_contact_name: string | null;
    emergency_contact_phone: string | null;
    opened_at: string | null;
    patient: {
        name: string;
        email: string | null;
        dni: string | null;
        age: number | null;
        gender: string | null;
        phone: string | null;
    };
    latest_vitals: ClinicalVitals | null;
    latest_vitals_at: string | null;
}

export interface TimelineEpisodeSummary {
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
    specialty_name: string | null;
    doctor_name: string | null;
    opened_at: string | null;
    closed_at: string | null;
    activities_count: number;
}

export interface TimelineEventItem {
    id: string;
    kind: string;
    category: TimelineCategory;
    category_label: string;
    code: string;
    title: string;
    subtitle: string;
    occurred_at: string | null;
    date_key: string;
    time_label: string;
    episode_id: number | null;
    episode_code: string | null;
    episode_type: ClinicalEpisodeTypeValue | null;
    triage_level: string | null;
    specialty_name: string | null;
    doctor_name: string | null;
    ambulatory_name: string | null;
    diagnosis_code: string | null;
    diagnosis_name: string | null;
    subjective: string | null;
    objective: string | null;
    assessment: string | null;
    plan: string | null;
    vitals: ClinicalVitals | null;
    lab: {
        test_name: string | null;
        result_summary: string | null;
        reference_range: string | null;
        flag: LabFlagValue;
    } | null;
    appointment_booking: {
        code: string;
        specialty_name: string;
        doctor_name: string;
        outpatient_center: string;
        appointment_date: string | null;
        appointment_time: string;
        status: string;
    } | null;
}

export interface TimelineStats {
    totalEvents: number;
    emergencies: number;
    consultations: number;
    labs: number;
    referrals: number;
}

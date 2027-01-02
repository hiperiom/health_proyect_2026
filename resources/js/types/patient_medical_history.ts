export type PatientAntecedentType =
    | 'allergy'
    | 'condition'
    | 'surgery'
    | 'hospitalization'
    | 'medication';

export type PatientAllergyItem = {
    id: number;
    substance: string;
    category: 'medication' | 'food' | 'environment' | 'latex' | 'other' | string;
    category_label: string;
    criticality: 'low' | 'medium' | 'high' | string;
    criticality_label: string;
    reaction: string | null;
    clinical_status: string;
    recorded_by_role: string | null;
    recorded_at: string | null;
    is_verified_by_doctor: boolean;
    can_patient_manage: boolean;
};

export type PatientConditionItem = {
    id: number;
    display_name: string;
    category: 'chronic' | 'preexisting' | 'genetic' | 'other' | string;
    category_label: string;
    severity: 'mild' | 'moderate' | 'severe' | string | null;
    severity_label: string | null;
    onset_date: string | null;
    onset_date_formatted: string | null;
    notes: string | null;
    clinical_status: string;
    is_pinned_alert: boolean;
    recorded_by_role: string | null;
    is_verified_by_doctor: boolean;
    can_patient_manage: boolean;
};

export type PatientHistoryItem = {
    id: number;
    history_code: string;
    category: 'surgical' | 'hospitalization' | 'pharmacological' | string;
    title: string;
    description: string | null;
    event_date: string | null;
    event_date_formatted: string | null;
    status: string;
    author_role_slug: string | null;
    signed_at: string | null;
    signed_by_name: string | null;
    is_verified_by_doctor: boolean;
    can_patient_manage: boolean;
};

export type PatientAntecedentsSummary = {
    allergies: number;
    conditions: number;
    surgeries: number;
    hospitalizations: number;
    medications: number;
    total: number;
    pendingValidation: number;
};

export type PatientAntecedentsPayload = {
    medical_record_id: number | null;
    mrn: string | null;
    allergies: PatientAllergyItem[];
    conditions: PatientConditionItem[];
    surgeries: PatientHistoryItem[];
    hospitalizations: PatientHistoryItem[];
    medications: PatientHistoryItem[];
    summary: PatientAntecedentsSummary;
};

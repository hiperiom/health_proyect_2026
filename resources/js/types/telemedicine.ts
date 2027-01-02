import type {
    ConsultationMedicalRecordContext,
    ConsultationSoapDraft,
    ConsultationVitals,
    HistoricalConsultation,
} from '@/types/medical_consultation';
import type {
    PatientAllergyItem,
    PatientAntecedentsSummary,
    PatientConditionItem,
    PatientHistoryItem,
} from '@/types/patient_medical_history';

export type TelemedicineVitalsSnapshot = {
    bp?: string;
    hr?: string;
    rr?: string;
    spo2?: string;
    temp?: string;
    weight?: string;
    recorded_at?: string;
};

export type TelemedicinePriorVisit = {
    date: string;
    title: string;
    summary: string;
};

export type TelemedicineHistorySnapshot = {
    medical_record_id?: number | null;
    mrn?: string | null;
    allergies?: Array<string | PatientAllergyItem>;
    conditions?: PatientConditionItem[];
    surgeries?: PatientHistoryItem[];
    hospitalizations?: PatientHistoryItem[];
    medications?: PatientHistoryItem[];
    allergy_names?: string[];
    condition_names?: string[];
    surgery_titles?: string[];
    hospitalization_titles?: string[];
    medication_titles?: string[];
    chronic_conditions?: string[];
    surgical_history?: string[];
    daily_medications?: string[];
    blood_type?: string;
    prior_visits?: TelemedicinePriorVisit[];
    summary?: PatientAntecedentsSummary;
};

export type TelemedicinePrescriptionItem = {
    drug: string;
    presentation: string;
    dosage: string;
    frequency: string;
    duration: string;
    instructions?: string;
};

export type TelemedicinePrescription = {
    id: string;
    code: string;
    issued_at: string;
    doctor_name: string;
    notes?: string;
    items: TelemedicinePrescriptionItem[];
};

export type TelemedicineLabOrder = {
    id: string;
    code: string;
    issued_at: string;
    doctor_name: string;
    priority: 'rutina' | 'urgente';
    studies: string[];
    observations?: string;
};

export type TelemedicineCertificate = {
    id: string;
    code: string;
    issued_at: string;
    doctor_name: string;
    type: 'attendance' | 'rest';
    type_label: string;
    rest_days: number;
    start_date: string;
    end_date: string;
    cie10_code?: string;
    diagnosis?: string;
    observations?: string;
};

export type TelemedicineParticipant = {
    id: number | null;
    name: string;
    email: string;
    photo_url?: string | null;
};

export type TelemedicinePatientParticipant = TelemedicineParticipant & {
    first_name?: string | null;
    last_name?: string | null;
    short_name?: string;
    initials?: string;
    gender?: 'M' | 'F' | string | null;
    birth_date?: string | null;
    age?: number | null;
    age_label?: string | null;
    is_pediatric?: boolean;
    representative_name?: string | null;
    medical_record_id?: number | null;
    medical_record_number?: string | null;
    hce_url?: string | null;
    allergies_summary?: string | null;
};

export type TelemedicineAttachment = {
    id: number;
    description: string;
    original_name: string;
    mime_type: string;
    file_kind: 'pdf' | 'image';
    size_bytes: number;
    size_formatted: string;
    document_date: string | null;
    uploaded_at: string | null;
    preview_url: string;
    download_url: string;
};

export type TelemedicineAttachmentFocusPayload = {
    documentId: number;
    originalName?: string;
    action:
        | 'patient_presenting'
        | 'patient_stopped_presenting'
        | 'doctor_reviewing'
        | 'doctor_stopped_reviewing';
    actorName: string;
};

export type TelemedicineClinicalUpdatePayload = {
    kind: 'prescription' | 'lab_order' | 'certificate';
    label: string;
    doctorName: string;
    prescriptions?: TelemedicinePrescription[];
    lab_orders?: TelemedicineLabOrder[];
    certificates?: TelemedicineCertificate[];
};

export type TelemedicineStorageQuota = {
    usedBytes: number;
    usedFormatted: string;
    quotaMb: number;
    quotaBytes: number;
    quotaFormatted: string;
    remainingBytes: number;
    remainingFormatted: string;
    usagePercent: number;
};

export type PatientVideoRoomSessionDto = {
    id: number;
    code: string;
    booking_id: number;
    booking_code: string;
    openvidu_session_id: string;
    specialty_name: string;
    reason: string;
    status: 'scheduled' | 'active' | 'completed' | 'cancelled';
    scheduled_at: string | null;
    started_at: string | null;
    doctor: {
        id: number | null;
        name: string;
        last_name: string;
        photo_url: string | null;
    };
    patient: {
        id: number | null;
        name: string;
    };
};

export type PatientVideoRoomStateResponse = {
    session: PatientVideoRoomSessionDto;
    attachments: TelemedicineAttachment[];
    prescriptions: TelemedicinePrescription[];
    lab_orders: TelemedicineLabOrder[];
    certificates: TelemedicineCertificate[];
    openvidu_configured: boolean;
    storage_quota: TelemedicineStorageQuota | null;
};

export type TelemedicineSessionDto = {
    id: number;
    code: string;
    booking_code?: string;
    openvidu_session_id: string;
    invite_token: string;
    invite_url: string;
    specialty_name: string;
    reason: string;
    status: 'scheduled' | 'active' | 'completed' | 'cancelled';
    scheduled_at: string | null;
    started_at: string | null;
    ended_at: string | null;
    doctor: TelemedicineParticipant;
    patient: TelemedicinePatientParticipant;
    can_manage_clinical_data: boolean;
    clinical_notes: string;
    vitals_snapshot: TelemedicineVitalsSnapshot;
    medical_history_snapshot: TelemedicineHistorySnapshot;
    prescriptions: TelemedicinePrescription[];
    lab_orders: TelemedicineLabOrder[];
    certificates: TelemedicineCertificate[];
    attachments?: TelemedicineAttachment[];
    historical_consultations?: HistoricalConsultation[];
    latest_vitals?: ConsultationVitals | null;
    soap_draft?: ConsultationSoapDraft | null;
    medical_record?: ConsultationMedicalRecordContext | null;
    hce_committed?: boolean;
};

export type OpenViduConnectionPayload = {
    session_id: string;
    connection_id: string | null;
    token: string | null;
    role: 'PUBLISHER' | 'SUBSCRIBER';
    mode: 'openvidu' | 'local_preview';
    server_url: string | null;
    server_configured: boolean;
    warning: string | null;
};

export type TelemedicineGuestSessionDto = {
    id: number;
    code: string;
    openvidu_session_id: string;
    invite_token: string;
    invite_token_expires_at?: string | null;
    specialty_name: string;
    reason?: string;
    status: 'scheduled' | 'active' | 'completed' | 'cancelled';
    scheduled_at: string | null;
    doctor_name: string;
    default_guest_name: string;
};

export type RemotePeerPresence = {
    peerId: string;
    role: 'doctor' | 'guest';
    name: string;
    hasVideo: boolean;
    hasAudio: boolean;
    isScreenSharing: boolean;
};

export type RoomChatMessage = {
    id: string;
    senderName: string;
    senderRole: 'doctor' | 'guest';
    text: string;
    sentAt: string;
};

export type MediaPermissionError = {
    code:
        | 'NotAllowedError'
        | 'NotFoundError'
        | 'NotReadableError'
        | 'SecurityError'
        | 'Unknown';
    title: string;
    description: string;
    recoverySteps: string[];
};

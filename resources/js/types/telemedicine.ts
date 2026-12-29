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
    allergies?: string[];
    chronic_conditions?: string[];
    surgical_history?: string[];
    daily_medications?: string[];
    blood_type?: string;
    prior_visits?: TelemedicinePriorVisit[];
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
};

export type TelemedicineSessionDto = {
    id: number;
    code: string;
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
    patient: TelemedicineParticipant;
    can_manage_clinical_data: boolean;
    clinical_notes: string;
    vitals_snapshot: TelemedicineVitalsSnapshot;
    medical_history_snapshot: TelemedicineHistorySnapshot;
    prescriptions: TelemedicinePrescription[];
    lab_orders: TelemedicineLabOrder[];
    certificates: TelemedicineCertificate[];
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

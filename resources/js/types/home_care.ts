export type HomeCareStage =
    | 'intake'
    | 'active_chat'
    | 'escalation'
    | 'discharged';

export type HomeCareConsciousness = 'A' | 'C' | 'V' | 'P' | 'U';

export type HomeCareAcuity = 'low' | 'medium' | 'high';

export type HomeCareMessageSender =
    | 'patient'
    | 'caregiver'
    | 'clinician'
    | 'system';

export type HomeCareMessageTag =
    | 'clinico'
    | 'indicaciones'
    | 'nota_interna'
    | 'alerta'
    | 'diagnostico'
    | 'recipe';

export type HomeCareVitals = {
    systolicBp: number;
    diastolicBp: number;
    heartRate: number;
    respiratoryRate: number;
    spo2: number;
    temperature: number;
    glycemia: number | null;
    consciousness: HomeCareConsciousness;
    recordedAt: string;
};

export type HomeCareMessage = {
    id: string;
    sender: HomeCareMessageSender;
    senderName: string;
    tag?: HomeCareMessageTag;
    text: string;
    timestamp: string;
    attachmentLabel?: string;
};

export type HomeCareDiagnosis = {
    id: string;
    name: string;
    cie11Code: string;
    certainty: 'presuntivo' | 'definitivo';
    notes: string;
    createdAt: string;
    author: string;
};

export type HomeCarePrescriptionItem = {
    id: string;
    drug: string;
    dosage: string;
    route: string;
    frequency: string;
    duration: string;
    instructions: string;
};

export type HomeCarePrescription = {
    id: string;
    code: string;
    issuedAt: string;
    author: string;
    deliveryMode: 'domicilio' | 'retiro';
    deliveryAddress: string;
    items: HomeCarePrescriptionItem[];
    notes: string;
};

export type HomeCareHistoryRecord = {
    id: string;
    date: string;
    type: string;
    summary: string;
    clinician: string;
};

export type HomeCareEpisode = {
    id: string;
    code: string;
    stage: HomeCareStage;
    patientName: string;
    documentId: string;
    age: number;
    gender: 'Masculino' | 'Femenino';
    bloodType: string;
    address: string;
    parish: string;
    caregiverName: string;
    caregiverPhone: string;
    assignedClinician: string;
    chiefComplaint: string;
    lastActivityLabel: string;
    unreadCount: number;
    homeVisitDispatched: boolean;
    allergies: string[];
    chronicConditions: string[];
    surgicalHistory: string[];
    dailyMedications: string[];
    vitals: HomeCareVitals;
    messages: HomeCareMessage[];
    diagnoses: HomeCareDiagnosis[];
    prescriptions: HomeCarePrescription[];
    medicalHistory: HomeCareHistoryRecord[];
};

export type HomeCareConversationSummary = {
    id: number;
    patientName: string;
    doctorName: string;
    activatedAt: string | null;
    latestMessage: {
        body: string;
        senderName: string;
        createdAt: string | null;
    } | null;
};

export type HomeCareConversationMessage = {
    id: number;
    senderUserId: number;
    senderName: string;
    body: string;
    createdAt: string | null;
};

export type HomeCareConversationDetails = {
    id: number;
    status: 'active' | 'closed';
    activatedAt: string | null;
    patientName: string;
    doctorName: string;
    messages: HomeCareConversationMessage[];
};

export type HomeCareStageMeta = {
    key: HomeCareStage;
    title: string;
    subtitle: string;
    wipLimit?: number;
};

export type News2Result = {
    score: number;
    acuity: HomeCareAcuity;
    label: string;
    triggers: string[];
};

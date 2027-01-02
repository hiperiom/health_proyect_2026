import type { PatientAntecedentsPayload } from '@/types/patient_medical_history';

export type ConsultationMode = 'in_person' | 'virtual';

export type ConsultationAutosaveState = 'idle' | 'saving' | 'saved' | 'error';

export type ConsultationVitals = {
    peso: string;
    talla: string;
    temp: string;
    spo2: string;
    fc: string;
    fr: string;
    glic: string;
    taSis: string;
    taDia: string;
};

export type ConsultationDiagnosis = {
    id: string;
    name: string;
    code: string;
    desc: string;
};

export type HistoricalConsultation = {
    id: number;
    date: string;
    day: string;
    month: string;
    year: string;
    doctor: string;
    spec: string;
    badge: string;
    vitals: ConsultationVitals;
    motivo: string;
    enfermedad: string;
    examen: string;
    diag: ConsultationDiagnosis[];
    plan: string;
};

export type ConsultationResourceKey =
    | 'recipes'
    | 'estudios'
    | 'fotos'
    | 'imagenes'
    | 'archivos'
    | 'constancias';

export type ConsultationNavKey = 'historial' | ConsultationResourceKey;

export type ConsultationResourceMeta = {
    key: ConsultationResourceKey;
    label: string;
    title: string;
    summary: string;
    showCount: boolean;
};

export type ConsultationResourceRecord = {
    id: string;
    title: string;
    notes: string;
    createdAt: string;
};

export type StructuredPrescriptionItem = {
    drug: string;
    presentation: string;
    dosage: string;
    frequency: string;
    duration: string;
    instructions?: string;
};

export type StructuredPrescription = {
    id: string;
    code: string;
    issued_at: string;
    doctor_name: string;
    notes?: string;
    items: StructuredPrescriptionItem[];
};

export type StructuredLabOrder = {
    id: string;
    code: string;
    issued_at: string;
    doctor_name: string;
    priority: 'rutina' | 'urgente';
    studies: string[];
    observations?: string;
};

export type StructuredCertificate = {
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

export type ConsultationSoapDraft = {
    draftNoteId?: number | null;
    updatedAt?: string | null;
    vitals?: Partial<ConsultationVitals> | null;
    motivo: string;
    enfermedad: string;
    examen: string;
    plan: string;
    diagnoses: ConsultationDiagnosis[];
    prescriptions?: StructuredPrescription[];
    labOrders?: StructuredLabOrder[];
    certificates?: StructuredCertificate[];
};

export type ConsultationMedicalRecordContext = {
    id: number;
    mrn: string;
    clinicalEpisodeId: number | null;
    bloodType: string | null;
    allergies: string[];
    antecedents?: PatientAntecedentsPayload | null;
};

export type ConsultationPatientContext = {
    name: string;
    email?: string;
    photoUrl?: string | null;
    recordLabel: string;
    recordPrefix: 'MRN' | 'Cita' | 'Exp' | 'NHC';
    ageLabel: string;
    genderLabel?: string | null;
    isPediatric?: boolean;
    representativeName?: string | null;
    metaExtra?: string | null;
    bloodType?: string | null;
    allergies: string[];
    hceUrl?: string | null;
    specialtyName?: string | null;
    consultationCode?: string | null;
};

export type ConsultationBookingContext = {
    id: number;
    code: string;
    formattedDate?: string | null;
    formattedTime?: string | null;
    modality?: string;
    modalityLabel?: string;
    roomLabel?: string;
    statusLabel?: string;
    medicalSpecialtyId?: number | null;
    consultationReason?: string | null;
};

export type ConsultationCommitPayload = {
    vitals: ConsultationVitals;
    motivo: string;
    enfermedad: string;
    examen: string;
    plan: string;
    diagnoses: ConsultationDiagnosis[];
    prescriptions: StructuredPrescription[];
    labOrders: StructuredLabOrder[];
    certificates: StructuredCertificate[];
};

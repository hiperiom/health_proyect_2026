export type EmergencyPatientMode =
    | 'existing'
    | 'quick_register'
    | 'unidentified';

export type EmergencyTriageColor =
    | 'danger'
    | 'warning'
    | 'info'
    | 'success'
    | 'secondary';

export type EmergencyCareVitals = {
    blood_pressure?: string | null;
    heart_rate?: number | string | null;
    respiratory_rate?: number | string | null;
    temperature?: number | string | null;
    spo2?: number | string | null;
    glucose?: number | string | null;
};

export type EmergencyCarePatientInfo = {
    id: number;
    name: string;
    email: string;
    dniFormatted: string | null;
    phoneMobile: string | null;
};

export type EmergencyCareDoctorRef = {
    id: number;
    name: string;
    specialties: string[];
};

export type EmergencyCareNurseRef = {
    id: number;
    name: string;
    serviceArea: string | null;
    nursingLevel: string | null;
};

export type EmergencyCareItem = {
    id: number;
    eventCode: string;
    isUnidentified: boolean;
    unidentifiedAlias: string | null;
    unidentifiedNotes: string | null;
    patientDisplayName: string;
    patient: EmergencyCarePatientInfo | null;
    medicalRecord: { id: number; mrn: string } | null;
    clinicalEpisode: {
        id: number;
        episodeCode: string;
        status: string;
        statusLabel: string;
    } | null;
    healthCenterId: number | null;
    healthCenterName: string | null;
    ambulatoryId: number | null;
    ambulatoryName: string | null;
    eventType: string;
    eventTypeLabel: string;
    triageLevel: string;
    triageLabel: string;
    triageShortLabel: string;
    triageColor: EmergencyTriageColor;
    status: string;
    statusLabel: string;
    isTerminal: boolean;
    arrivedAt: string;
    arrivedAtInput: string;
    dischargedAt: string | null;
    incidentLocation: string | null;
    chiefComplaint: string;
    initialVitals: EmergencyCareVitals;
    proceduresApplied: string | null;
    clinicalNotes: string | null;
    outcomeNotes: string | null;
    registeredByName: string | null;
    doctors: EmergencyCareDoctorRef[];
    nurses: EmergencyCareNurseRef[];
    createdAt: string | null;
    updatedAt: string | null;
};

export type EmergencyCareKpis = {
    total: number;
    inAttention: number;
    criticalTriage: number;
    unidentifiedPending: number;
    todayCount: number;
};

export type EmergencyCareOption = {
    value: string;
    label: string;
};

export type EmergencyCareTriageOption = EmergencyCareOption & {
    shortLabel: string;
    color: EmergencyTriageColor;
};

export type EmergencyCareStatusOption = EmergencyCareOption & {
    isTerminal: boolean;
};

export type EmergencyCareAmbulatoryOption = {
    id: number;
    name: string;
    healthCenterId: number | null;
};

export type EmergencyCareLookupPatient = {
    id: number;
    name: string;
    email: string;
    dniFormatted: string | null;
    phoneMobile: string | null;
    mrn: string | null;
};

export type EmergencyCareCatalogs = {
    eventTypes: EmergencyCareOption[];
    triageLevels: EmergencyCareTriageOption[];
    statuses: EmergencyCareStatusOption[];
    patientModes: EmergencyCareOption[];
    ambulatories: EmergencyCareAmbulatoryOption[];
    doctors: EmergencyCareDoctorRef[];
    nurses: EmergencyCareNurseRef[];
    availableNacionalities: EmergencyCareOption[];
    availableGenders: EmergencyCareOption[];
    defaultAmbulatoryId: number | null;
};

export type EmergencyCarePagination<T> = {
    data: T[];
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
    links: Array<{ url: string | null; label: string; active: boolean }>;
};

export type EmergencyCareFilters = {
    search: string;
    status: string;
    triage_level: string;
    event_type: string;
    only_unidentified: boolean;
    per_page: number;
};

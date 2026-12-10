export type RiskLevel = 'low' | 'medium' | 'high';

export type PatientGender = 'M' | 'F';

export type TrackingFilterKey =
    | 'all'
    | 'male'
    | 'female'
    | 'adult'
    | 'pediatric'
    | 'vip'
    | 'high_risk';

export type ModuleIndicatorStatus = 'done' | 'pending' | 'empty';

export type DetailSectionKey =
    | 'patient_info'
    | 'admin_data'
    | 'current_episode'
    | 'past_episodes'
    | 'studies'
    | 'evolution'
    | 'contact';

export type TrackedPatient = {
    id: number;
    fullName: string;
    documentId: string;
    age: number;
    gender: PatientGender;
    locationCode: string;
    serviceArea: string;
    elapsedLabel: string;
    elapsedMinutes: number;
    riskLevel: RiskLevel;
    isVip: boolean;
    status: 'admitted' | 'discharged';
    hasWhatsapp: boolean;
    phone: string | null;
    insurer: string;
    admissionType: string;
    attendingDoctor: string;
    admissionDate: string;
    chiefComplaint: string;
    diagnosis: string;
    vitals: {
        bp: string;
        hr: string;
        temp: string;
        spo2: string;
    };
    indicators: {
        info: ModuleIndicatorStatus;
        history: ModuleIndicatorStatus;
        studies: ModuleIndicatorStatus;
        tasks: ModuleIndicatorStatus;
    };
    pastEpisodes: Array<{
        date: string;
        area: string;
        diagnosis: string;
        doctor: string;
    }>;
    pendingTasks: string[];
    studiesList: Array<{
        name: string;
        status: 'Completado' | 'En proceso' | 'Pendiente';
        requestedAt: string;
    }>;
    notes: string;
};

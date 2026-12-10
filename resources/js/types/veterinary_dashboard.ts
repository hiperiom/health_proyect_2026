export type VeterinarySpecies = 'canino' | 'felino' | 'exotico';

export type VeterinaryAcuity =
    | 'estable'
    | 'observacion'
    | 'prioritario'
    | 'critico';

export type VeterinaryAppointmentStatus =
    | 'waiting'
    | 'in_progress'
    | 'completed';

export type VeterinaryAppointmentModality =
    | 'consulta'
    | 'urgencia'
    | 'cirugia'
    | 'vacunacion'
    | 'teleconsulta';

export interface VeterinaryVitals {
    tempC: number;
    heartRateBpm: number;
    respRateRpm: number;
    crtSeconds: string;
    mucousMembranes: string;
    hydrationStatus: string;
}

export interface VeterinaryAppointmentItem {
    id: string;
    time: string;
    petName: string;
    species: VeterinarySpecies;
    breed: string;
    sexReproductive: string;
    ageLabel: string;
    weightKg: number;
    microchip: string;
    recordCode: string;
    tutorName: string;
    tutorPhone: string;
    boxLabel: string;
    modality: VeterinaryAppointmentModality;
    acuity: VeterinaryAcuity;
    status: VeterinaryAppointmentStatus;
    chiefComplaint: string;
    clinicalAlerts: string[];
    vaccinesUpToDate: boolean;
    lastDeworming: string;
    vitals: VeterinaryVitals;
}

export type VeterinaryBoxZone = 'caninos' | 'felinos' | 'uci' | 'aislamiento';

export interface VeterinaryHospitalizationBox {
    id: string;
    boxCode: string;
    zone: VeterinaryBoxZone;
    petName: string;
    species: VeterinarySpecies;
    breed: string;
    weightKg: number;
    tutorName: string;
    diagnosis: string;
    fluidRateMlHr: number;
    fluidType: string;
    painScaleLabel: string;
    painScore: string;
    nextRoundTime: string;
    lastCheckLabel: string;
    acuity: VeterinaryAcuity;
    checkedInShift: boolean;
}

export type VeterinarySurgeryStatus =
    | 'programada'
    | 'preanestesia'
    | 'en_quirofano'
    | 'recuperacion';

export interface VeterinarySurgeryItem {
    id: string;
    time: string;
    petName: string;
    species: VeterinarySpecies;
    breed: string;
    weightKg: number;
    procedure: string;
    asaClass: 'ASA I' | 'ASA II' | 'ASA III' | 'ASA IV';
    fastingConfirmed: boolean;
    leadVet: string;
    status: VeterinarySurgeryStatus;
}

export interface VeterinaryLabResultItem {
    id: string;
    petName: string;
    species: VeterinarySpecies;
    tutorName: string;
    studyName: string;
    category: 'hematologia' | 'bioquimica' | 'serologia' | 'imagen';
    summary: string;
    reportedAt: string;
    severity: 'critical' | 'abnormal' | 'normal';
    reviewed: boolean;
}

export interface VeterinaryProphylaxisItem {
    id: string;
    petName: string;
    species: VeterinarySpecies;
    tutorName: string;
    productName: string;
    route: 'SC' | 'IM' | 'Oral';
    batchCode: string;
    dueTime: string;
    applied: boolean;
}

export interface VeterinaryDosePreset {
    id: string;
    name: string;
    speciesNote: string;
    doseMgKg: number;
    concentrationMgMl: number;
    route: string;
}

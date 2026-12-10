export type DentalSpecialtyKey =
    | 'operatoria'
    | 'endodoncia'
    | 'ortodoncia'
    | 'cirugia'
    | 'periodoncia'
    | 'rehabilitacion';

export type DentalAppointmentStatus = 'waiting' | 'in_chair' | 'completed';

export type ToothCondition =
    | 'sano'
    | 'caries'
    | 'restaurado'
    | 'endodoncia'
    | 'corona'
    | 'implante'
    | 'extraccion'
    | 'ausente';

export interface ToothFinding {
    fdi: number;
    condition: ToothCondition;
    surfaces?: string;
    note?: string;
}

export interface DentalAppointmentItem {
    id: string;
    time: string;
    durationMinutes: number;
    patientName: string;
    documentId: string;
    age: number;
    weightKg: number;
    phone: string;
    asaClass: 'ASA I' | 'ASA II' | 'ASA III';
    chairLabel: string;
    specialty: DentalSpecialtyKey;
    status: DentalAppointmentStatus;
    procedure: string;
    teethInvolved: number[];
    vitaShade?: string;
    consentSigned: boolean;
    medicalAlerts: string[];
    periodontalIndex: string;
    bloodPressure: string;
    lastRadiograph: string;
    odontogram: Record<number, ToothFinding>;
}

export type DentalChairStatus =
    | 'en_atencion'
    | 'desinfeccion'
    | 'disponible'
    | 'preparacion';

export interface DentalChairItem {
    id: string;
    name: string;
    specialtyFocus: string;
    status: DentalChairStatus;
    currentPatient: string | null;
    autoclaveBatch: string;
    sterilizationValid: boolean;
    updatedLabel: string;
}

export type DentalLabStatus = 'en_laboratorio' | 'listo_prueba' | 'entregado';

export interface DentalLabOrderItem {
    id: string;
    orderCode: string;
    patientName: string;
    workDescription: string;
    teethLabel: string;
    vitaShade: string;
    labName: string;
    dueDateLabel: string;
    status: DentalLabStatus;
}

export interface DentalImagingConsentItem {
    id: string;
    patientName: string;
    studyType: 'Periapical RVG' | 'Panorámica OPG' | 'CBCT 3D' | 'Consentimiento';
    summary: string;
    reportedAt: string;
    priority: 'alta' | 'normal';
    completed: boolean;
}

export interface DentalAnestheticPreset {
    id: string;
    name: string;
    concentrationPercent: number;
    mgPerCarpule: number;
    maxMgPerKg: number;
    absoluteMaxMg: number;
    vasoconstrictor: string;
    clinicalNote: string;
}

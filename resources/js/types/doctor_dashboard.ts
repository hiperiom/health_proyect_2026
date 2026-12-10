export type DoctorAppointmentStatus =
    | 'waiting'
    | 'in_progress'
    | 'scheduled'
    | 'completed';

export type DoctorAppointmentModality = 'presencial' | 'telemedicina';

export type DoctorAppointmentItem = {
    id: string;
    time: string;
    patientName: string;
    documentId: string;
    age: number;
    reason: string;
    modality: DoctorAppointmentModality;
    roomOrChannel: string;
    status: DoctorAppointmentStatus;
    clinicalAlert?: string | null;
    vitalsBrief?: string | null;
};

export type CriticalResultSeverity = 'critical' | 'abnormal' | 'normal';

export type DoctorPendingResult = {
    id: string;
    patientName: string;
    study: string;
    finding: string;
    referenceRange: string;
    reportedAt: string;
    severity: CriticalResultSeverity;
    reviewed: boolean;
};

export type DoctorPendingTaskType =
    | 'recipe'
    | 'evolution'
    | 'interconsult'
    | 'certificate';

export type DoctorPendingTask = {
    id: string;
    title: string;
    patientName: string;
    type: DoctorPendingTaskType;
    dueLabel: string;
    completed: boolean;
};

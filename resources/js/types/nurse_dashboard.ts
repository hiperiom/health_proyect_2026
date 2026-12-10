export type MedicationScheduleStatus = 'due' | 'overdue' | 'administered';

export type NurseMedicationItem = {
    id: string;
    scheduledTime: string;
    room: string;
    patientName: string;
    drug: string;
    dosage: string;
    route: 'VO' | 'IV' | 'SC' | 'IM';
    allergyAlert?: string | null;
    status: MedicationScheduleStatus;
    administeredAt?: string | null;
};

export type News2RiskLevel = 'high' | 'medium' | 'low';

export type NurseVitalWatchItem = {
    id: string;
    room: string;
    patientName: string;
    diagnosis: string;
    news2Score: number;
    riskLevel: News2RiskLevel;
    bp: string;
    hr: number;
    spo2: number;
    temp: string;
    lastCheck: string;
    rechecked: boolean;
};

export type NurseCareTask = {
    id: string;
    room: string;
    patientName: string;
    procedure: string;
    dueTime: string;
    priority: 'alta' | 'normal';
    completed: boolean;
};

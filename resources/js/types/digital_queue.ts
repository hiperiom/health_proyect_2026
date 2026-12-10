export type QueueServiceKey =
    | 'admission'
    | 'cardiology'
    | 'laboratory'
    | 'pediatrics'
    | 'triage';

export type QueueServiceFilter = 'all' | QueueServiceKey;

export type QueuePriority = 'normal' | 'priority';

export type QueueTicketStatus = 'waiting' | 'calling' | 'attended' | 'absent';

export type QueueServiceMeta = {
    key: QueueServiceKey;
    prefix: string;
    label: string;
    defaultModule: string;
    defaultFloor: string;
    doctorName: string;
};

export type QueueTicket = {
    id: string;
    code: string;
    service: QueueServiceKey;
    serviceLabel: string;
    patientName: string;
    initials: string;
    priority: QueuePriority;
    moduleName: string;
    floor: string;
    doctorName: string;
    status: QueueTicketStatus;
    waitMinutes: number;
    issuedAt: string;
    calledAt: string | null;
    recallCount: number;
};

export type DigitalQueueTicket = {
    id: number;
    bookingCode: string;
    turnoNumber: number;
    code: string;
    initials: string;
    specialtyName: string;
    doctorName: string;
    roomLabel: string;
    floorLabel: string;
    status: string;
    statusLabel: string;
    isDeferred: boolean;
    deferredCount: number;
    callCount: number;
    recallCount: number;
    calledAtIso: string | null;
    calledAtFormatted: string | null;
    issuedAtFormatted: string;
    waitMinutes: number;
    callVersion: string;
};

export type DigitalQueueStats = {
    waitingCount: number;
    deferredCount: number;
    averageWaitMinutes: number;
    attendedTodayCount: number;
};

export type DigitalQueueFacilityContext = {
    healthCenterName: string | null;
    branchName: string | null;
};

export type DigitalQueueBoardState = {
    activeTicket: DigitalQueueTicket | null;
    waitingQueue: DigitalQueueTicket[];
    recentHistory: DigitalQueueTicket[];
    stats: DigitalQueueStats;
    availableSpecialties: string[];
    facilityContext: DigitalQueueFacilityContext;
    selectedDate: string;
    serverTimestamp: string;
};

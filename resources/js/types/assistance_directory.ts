export type AssistanceDirectoryBranch = {
    id: number;
    health_center_id: number;
    health_center_name: string;
    name: string;
    code: string | null;
};

export type AssistanceDirectorySpecialty = {
    id: number;
    name: string;
    description: string | null;
    image: string | null;
    parent_id: number | null;
    parent_name: string | null;
    doctors_count: number;
    doctors_with_agenda_count: number;
    booked_count: number;
    total_capacity: number;
    remaining_count: number;
    has_agenda_on_date: boolean;
};

export type AssistanceDirectoryDoctor = {
    id: number;
    name: string;
    displayName: string;
    initials: string;
    photoUrl: string | null;
    gender: string | null;
    licenseNumber: string | null;
    specialtyId: number;
    specialtyName: string;
    consultingRooms: string[];
    scheduleRanges: string[];
    hasAgenda: boolean;
    nonWorkingDayTitle: string | null;
    bookedCount: number;
    remainingCount: number;
    totalCapacity: number;
    occupancyPercent: number;
};

export type AssistanceDirectoryPatientTurn = {
    id: number;
    code: string;
    turnNumber: number;
    arrivalOrder: number | null;
    queueNumber: number | null;
    appointmentTime: string | null;
    appointmentTimeFormatted: string;
    status: string;
    statusLabel: string;
    statusTone: string;
    modality: string;
    modalityLabel: string;
    patientName: string;
    patientDni: string | null;
    patientAge: string | null;
    patientPhone: string | null;
    consultationReason: string | null;
    consultingRoom: string | null;
};

export type AssistanceDirectoryEmptySlot = {
    key: string;
    slotId: number | null;
    turnNumber: number;
    startTime: string | null;
    endTime: string | null;
    timeRangeFormatted: string;
    consultingRoom: string | null;
    modality: string;
    modalityLabel: string;
    visibility: string;
    visibilityLabel: string;
};

export type AssistanceDirectoryTurnsPayload = {
    doctor: {
        id: number;
        name: string;
        displayName: string;
        initials: string;
        photoUrl: string | null;
        licenseNumber: string | null;
        specialtyId: number;
        specialtyName: string;
        consultingRooms: string[];
        scheduleRanges: string[];
    };
    date: string;
    hasAgenda: boolean;
    nonWorkingDayTitle: string | null;
    summary: {
        bookedCount: number;
        remainingCount: number;
        totalCapacity: number;
        occupancyPercent: number;
    };
    patients: AssistanceDirectoryPatientTurn[];
    emptySlots: AssistanceDirectoryEmptySlot[];
};

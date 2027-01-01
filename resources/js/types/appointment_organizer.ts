export type CalendarViewMode =
    | 'daily'
    | 'weekly'
    | 'biweekly'
    | 'monthly'
    | 'bimonthly'
    | 'quarterly'
    | 'semiannual'
    | 'annual';

export type AppointmentModalityValue = 'in_person' | 'video' | 'laboratory';

export type OrganizerModalityOption = {
    value: AppointmentModalityValue;
    label: string;
    shortLabel: string;
    description: string;
};

export type OrganizerOption = {
    value: string;
    label: string;
};

export type ShiftPresetOption = {
    value: string;
    label: string;
    startTime: string;
    endTime: string;
    breakStartTime: string | null;
    breakEndTime: string | null;
};

export type OrganizerHealthCenterOption = {
    id: number;
    name: string;
    centerTypeLabel: string;
    description: string | null;
    imageUrl: string | null;
    branchesCount: number;
    specialtyIds: number[];
};

export type OrganizerBranchOption = {
    id: number;
    healthCenterId: number;
    healthCenterName: string;
    name: string;
    description: string | null;
    imageUrl: string | null;
    specialtyIds: number[];
    doctorIds: number[];
};

export type OrganizerSpecialtyOption = {
    id: number;
    name: string;
    description: string | null;
    imageUrl: string | null;
    parent_id: number | null;
    healthCenterIds: number[];
    ambulatoryIds: number[];
};

export type OrganizerDoctorOption = {
    id: number;
    name: string;
    specialtyIds: number[];
    specialtyNames: string[];
    specialtiesByBranch?: Record<number, number[]>;
    healthCenterIds: number[];
    ambulatoryIds: number[];
    licenseNumber: string | null;
    photoUrl: string | null;
};

export type OrganizerFocusedDoctor = {
    id: number;
    name: string;
    displayName?: string;
    shortName?: string | null;
    email: string | null;
    licenseNumber: string | null;
    photoUrl: string | null;
    isActive: boolean;
    hasOperationalFacility: boolean;
    specialtyIds: number[];
    specialtyNames: string[];
    healthCenterIds: number[];
    healthCenters: Array<{ id: number; name: string }>;
    ambulatoryIds: number[];
    branches: Array<{ id: number; name: string; healthCenterId: number | null }>;
    specialtiesByBranch: Record<number, number[]>;
};

export type AvailableRoomConflict = {
    doctorName: string;
    specialtyName: string;
    scheduleName: string | null;
    sampleDate: string;
    startTime: string;
    endTime: string;
    conflictDaysCount: number;
};

export type AvailableConsultingRoomOption = {
    id: number | null;
    facilitySpaceId?: number | null;
    code: string;
    name: string;
    spaceType?: 'office' | 'cubicle' | 'laboratory' | 'room' | 'operating_room';
    spaceTypeLabel?: string;
    floor: string | null;
    floorCode?: string | null;
    wing: string | null;
    conflict?: AvailableRoomConflict;
};

export type AvailableConsultingRoomsResponse = {
    rooms: AvailableConsultingRoomOption[];
    occupiedRooms?: AvailableConsultingRoomOption[];
    occupiedCount: number;
    totalActive: number;
};

export type AppointmentSlotModel = {
    id: number;
    scheduleId: number | null;
    scheduleName: string | null;
    healthCenterId: number | null;
    healthCenterName: string | null;
    ambulatoryId: number | null;
    ambulatoryName: string | null;
    medicalSpecialtyId: number;
    medicalSpecialtyName: string;
    doctorId: number | null;
    doctorName: string | null;
    doctorShortName?: string | null;
    consultingRoomId: number | null;
    consultingRoom: string | null;
    slotDate: string;
    startTime: string;
    endTime: string;
    slotType: 'attention' | 'break';
    slotTypeLabel: string;
    appointmentModality?: AppointmentModalityValue;
    appointmentModalityLabel?: string;
    appointmentModalityShortLabel?: string;
    queueNumber?: number | null;
    visibility: 'public' | 'private';
    visibilityLabel: string;
    capacity: number;
    status: 'available' | 'booked' | 'blocked';
    statusLabel: string;
    patientName: string | null;
    patientShortName?: string | null;
    patientSex?: 'M' | 'F' | null;
    patientAgeGroup?: 'adult' | 'pediatric' | null;
    arrivalTurn?: number | null;
    notes: string | null;
};

export type AppointmentScheduleModel = {
    id: number;
    name: string;
    healthCenterId: number | null;
    healthCenterName: string | null;
    ambulatoryId: number | null;
    ambulatoryName: string | null;
    medicalSpecialtyId: number;
    medicalSpecialtyName: string;
    doctorId: number | null;
    doctorName: string | null;
    doctorShortName?: string | null;
    consultingRoomId: number | null;
    consultingRoom: string | null;
    periodType: CalendarViewMode;
    periodTypeLabel: string;
    startDate: string;
    endDate: string;
    shiftPreset: 'morning' | 'afternoon' | 'full_day';
    shiftPresetLabel: string;
    startTime: string;
    endTime: string;
    breakStartTime: string | null;
    breakEndTime: string | null;
    patientsPerHour: number;
    visibility: 'public' | 'private';
    visibilityLabel: string;
    appointmentModality?: AppointmentModalityValue;
    appointmentModalityLabel?: string;
    modalityDistribution?: {
        preset?: string;
        base_modality?: AppointmentModalityValue;
        secondary_modality?: AppointmentModalityValue;
        slot_modalities?: Record<string, AppointmentModalityValue>;
    } | null;
    workDays: number[];
    isActive: boolean;
    attentionSlotsCount: number;
    breakSlotsCount: number;
    notes: string | null;
};

export type NonWorkingDayModel = {
    id: number;
    date: string;
    title: string;
    type: 'holiday' | 'medical_vacation' | 'administrative_block';
    typeLabel: string;
    medicalSpecialtyId: number | null;
    medicalSpecialtyName: string | null;
    doctorId: number | null;
    doctorName: string | null;
    isRecurring: boolean;
    notes: string | null;
};

export type DailySlotSummary = {
    publicCount: number;
    privateCount: number;
    breakCount: number;
    bookedCount: number;
};

export type OrganizerStats = {
    totalAttention: number;
    publicSlots: number;
    privateSlots: number;
    breakBlocks: number;
    nonWorkingInRange: number;
};

export type OrganizerCalendarPayload = {
    rangeStart: string;
    rangeEnd: string;
    slots: AppointmentSlotModel[];
    dailySummary: Record<string, DailySlotSummary>;
    schedules: AppointmentScheduleModel[];
    nonWorkingDays: NonWorkingDayModel[];
    stats: OrganizerStats;
};

export type RenewableSchedulePreview = {
    id: number;
    name: string;
    healthCenterId: number | null;
    healthCenterName: string | null;
    ambulatoryId: number | null;
    ambulatoryName: string | null;
    medicalSpecialtyId: number;
    medicalSpecialtyName: string;
    doctorId: number | null;
    doctorName: string | null;
    doctorShortName?: string | null;
    consultingRoomId: number | null;
    facilitySpaceId: number | null;
    consultingRoom: string | null;
    periodType: CalendarViewMode;
    periodTypeLabel: string;
    currentStartDate: string;
    currentEndDate: string;
    nextStartDate: string;
    nextEndDate: string;
    isExpired: boolean;
    daysUntilExpiry: number;
    shiftPreset: 'morning' | 'afternoon' | 'full_day';
    shiftPresetLabel: string;
    startTime: string;
    endTime: string;
    breakStartTime: string | null;
    breakEndTime: string | null;
    patientsPerHour: number;
    visibility: 'public' | 'private';
    visibilityLabel: string;
    appointmentModality: AppointmentModalityValue;
    appointmentModalityLabel: string;
    workDays: number[];
    isActive: boolean;
    requiresPhysicalSpace: boolean;
    eligibleDaysCount: number;
    estimatedAttentionSlots: number;
    estimatedBreakBlocks: number;
    skippedNonWorkingDays: number;
    canRenew: boolean;
    blockingReason: string | null;
    doctorConflict: string | null;
    roomConflict: AvailableRoomConflict | null;
    roomMissingOrInactive: boolean;
    availableAlternativeRooms: AvailableConsultingRoomOption[];
};

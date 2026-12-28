export type AssistanceStageKey =
    | 'pending_confirmation'
    | 'to_check'
    | 'preconsultation'
    | 'cancelled'
    | 'rescheduled'
    | 'in_consultation'
    | 'completed';

import type { DoctorAvailabilityResponse } from '@/types/new_appointment';

export type AssistanceBookingBadgeTone =
    | 'neutral'
    | 'warning'
    | 'primary'
    | 'success'
    | 'danger';

export type AssistanceStatusBadge = {
    label: string;
    tone: AssistanceBookingBadgeTone;
    category: string;
};

export type AssistanceBookingItem = {
    id: number;
    code: string;
    appointmentDate: string | null;
    appointmentTime: string;
    formattedTime: string;
    shiftPeriod?: 'morning' | 'afternoon';
    shiftLabel?: string;
    slotHour: string | null;
    status: string;
    statusBadge: AssistanceStatusBadge;
    patientName: string;
    patientFullName?: string;
    patientPhotoUrl: string | null;
    patientGender?: 'F' | 'M' | null;
    patientGenderLabel?: string | null;
    patientAgeLabel?: string | null;
    documentId: string;
    specialtyName: string;
    doctorId: number | null;
    doctorName: string;
    doctorFullName?: string;
    doctorPhotoUrl: string | null;
    roomLabel: string;
    appointmentDateFormatted?: string | null;
    healthCenterId: number | null;
    healthCenterName: string | null;
    ambulatoryId: number | null;
    branchName: string | null;
    consultationReason: string | null;
    arrivalOrder: number | null;
    dailyCapacity: number;
    takenArrivalOrders: number[];
    isCheckedIn: boolean;
    checkedInAt: string | null;
    callCount: number;
    calledAt: string | null;
    isCalled: boolean;
    isDeferred: boolean;
    deferredAt: string | null;
    deferredCount: number;
    isRescheduled: boolean;
    rescheduledAt: string | null;
    rescheduledDateFormatted?: string | null;
    confirmedAt?: string | null;
    confirmedDateFormatted?: string | null;
    cancelledAt?: string | null;
    cancelledDateFormatted?: string | null;
    canConfirm: boolean;
    canToggleCheckIn: boolean;
    canSendToPreconsultation: boolean;
    canCallPatient: boolean;
    canMarkDeferred: boolean;
    canReschedule: boolean;
    canCancel: boolean;
    canAssignArrivalOrder: boolean;
    patientUserId?: number;
    isMinor?: boolean;
    representativeName?: string | null;
    representativeDocument?: string | null;
    profileCompletion?: number;
    missingFields?: string[];
    totalProfileFields?: number;
    doctorUnavailability?: AssistanceDoctorUnavailability | null;
    historyCategory?: 'rescheduled' | 'cancelled' | 'completed' | null;
    historyEventLabel?: string | null;
    historyEventDateFormatted?: string | null;
};

export type AssistanceDoctorUnavailability = {
    title: string;
    typeLabel: string;
    notes: string | null;
};

export type AssistanceDoctorOption = {
    id: number;
    name: string;
    specialtyName: string | null;
};

export type AssistanceLayeredKpis = {
    todayTotal: number;
    confirmedToday: number;
    pendingArrivalToday: number;
    onlinePendingCount: number;
    assignedTurns: number;
    pendingProfileDataCount: number;
    attendees: number;
    completedPatients: number;
};

export type AssistanceKpis = {
    pendingCheckins: number;
    inWaitingOrPreconsultation: number;
    inConsultation: number;
    checkedInWithOrder: number;
    checkedInTotal: number;
    checkedInWithoutOrder: number;
    confirmedTotal: number;
    confirmedTodayCount?: number;
    rescheduledTodayCount?: number;
    cancelledTodayCount?: number;
    totalActiveDay: number;
    availableRooms: number;
    totalRooms: number;
};

export type AssistanceStageCounts = Record<AssistanceStageKey, number>;

export type AssistanceFacilityContext = {
    healthCenterName: string | null;
    branchName: string | null;
};

export type AssistanceDashboardProps = {
    bookings: AssistanceBookingItem[];
    kpis: AssistanceKpis;
    stageCounts: AssistanceStageCounts;
    activeStage: AssistanceStageKey | null;
    selectedDate: string;
    clinicToday?: string;
    facilityContext: AssistanceFacilityContext;
};

export type RescheduleDoctorOption = {
    id: number;
    name: string;
};

export type RescheduleBranchOption = {
    id: number;
    name: string;
    doctors: RescheduleDoctorOption[];
};

export type RescheduleOptionsPayload = {
    canReschedule: boolean;
    reason: string | null;
    today?: string;
    booking: {
        id: number;
        code: string;
        patientName: string;
        healthCenterId: number | null;
        healthCenterName: string | null;
        ambulatoryId: number | null;
        branchName: string | null;
        medicalSpecialtyId: number | null;
        specialtyName: string | null;
        doctorId: number | null;
        doctorName: string | null;
        appointmentDate: string | null;
        appointmentTime: string | null;
        appointmentModality: string;
    };
    branches: RescheduleBranchOption[];
};

export type RescheduleAvailabilityPayload = DoctorAvailabilityResponse & {
    today?: string;
};

export type AssistanceBookingDetailDocument = {
    id: number;
    originalName: string;
    description: string | null;
    mimeType: string | null;
    documentDate: string | null;
};

export type AssistanceAuditChangeItem = {
    field: string;
    label: string;
    before: string | null;
    after: string | null;
};

export type AssistanceBookingDetailHistoryItem = {
    id: number;
    eventType: string;
    eventLabel: string;
    eventTone: AssistanceBookingBadgeTone;
    actionCategory: string;
    source: string | null;
    sourceLabel: string;
    fromStatusLabel: string | null;
    toStatusLabel: string;
    changedByName: string;
    changedByRole: string | null;
    changedByRoleLabel: string | null;
    notes: string | null;
    changes: AssistanceAuditChangeItem[];
    ipAddress: string | null;
    createdAtFormatted: string | null;
};

export type AssistanceBookingDetailPayload = {
    id: number;
    code: string;
    status: string;
    statusLabel: string;
    statusBadge: AssistanceStatusBadge;
    appointmentDate: string | null;
    appointmentDateFormatted: string | null;
    appointmentTime: string;
    formattedTime: string;
    modalityLabel: string;
    queueNumber: number | null;
    arrivalOrder: number | null;
    sequenceNumber: number;
    createdAtFormatted: string | null;
    patientName: string;
    patientPhotoUrl: string | null;
    documentId: string;
    patientEmail: string | null;
    patientPhone: string | null;
    patientGender: string | null;
    patientBirthDate: string | null;
    bookedByName: string | null;
    healthCenterName: string | null;
    branchName: string | null;
    specialtyName: string;
    doctorName: string;
    doctorPhotoUrl: string | null;
    roomLabel: string;
    consultationReason: string | null;
    referralNotes: string | null;
    labExams: string[];
    attachedDocuments: AssistanceBookingDetailDocument[];
    confirmedAtFormatted: string | null;
    confirmedByName: string | null;
    checkedInAtFormatted: string | null;
    checkedInByName: string | null;
    calledAtFormatted: string | null;
    calledByName: string | null;
    callCount: number;
    deferredAtFormatted: string | null;
    deferredByName: string | null;
    deferredCount: number;
    rescheduledAtFormatted: string | null;
    rescheduledByName: string | null;
    cancelledAtFormatted: string | null;
    cancelledByName: string | null;
    cancellationReason: string | null;
    canViewAudit?: boolean;
    statusHistories: AssistanceBookingDetailHistoryItem[];
};

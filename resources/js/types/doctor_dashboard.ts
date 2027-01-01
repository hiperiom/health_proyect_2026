export type DoctorTabKey = 'consultation' | 'management' | 'history';

export type DoctorModalityFilter = 'all' | 'in_person' | 'video' | 'laboratory';

export type DoctorAssignableStatus =
    | 'confirmed'
    | 'preconsultation'
    | 'in_consultation'
    | 'completed';

export type DoctorBadgeTone =
    | 'neutral'
    | 'warning'
    | 'primary'
    | 'success'
    | 'danger';

export type DoctorStatusBadge = {
    label: string;
    tone: DoctorBadgeTone;
    category: string;
};

export type DoctorBookingItem = {
    id: number;
    code: string;
    appointmentDate: string | null;
    appointmentDateFormatted: string | null;
    isToday: boolean;
    isFuture: boolean;
    appointmentTime: string;
    formattedTime: string;
    shiftLabel: string;
    status: string;
    statusLabel: string;
    statusBadge: DoctorStatusBadge;
    modality: 'in_person' | 'video' | 'laboratory';
    modalityLabel: string;
    isVideo: boolean;
    patientUserId: number;
    patientName: string;
    patientFullName: string;
    patientPhotoUrl: string | null;
    patientGender?: 'F' | 'M' | null;
    patientGenderLabel?: string | null;
    patientAgeLabel?: string | null;
    documentId: string;
    isMinor?: boolean;
    representativeName?: string | null;
    representativeDocument?: string | null;
    specialtyName: string;
    doctorId: number | null;
    doctorName: string;
    roomLabel: string;
    healthCenterName: string | null;
    branchName: string | null;
    consultationReason: string | null;
    arrivalOrder: number | null;
    queueNumber: number | null;
    isCheckedIn: boolean;
    telemedicineSessionId: number | null;
    telemedicineStatus: string | null;
    canOpenVideoRoom: boolean;
    canOpenConsultation: boolean;
    canAssignConfirmed: boolean;
    canAssignPreconsultation: boolean;
    canAssignInConsultation: boolean;
    canComplete: boolean;
    historyCategory?: 'completed' | 'cancelled' | 'no_show' | 'expired' | null;
    historyEventLabel?: string | null;
    historyEventDateFormatted?: string | null;
};

export type DoctorFacilityContext = {
    healthCenterName: string | null;
    branchName: string | null;
    doctorName: string | null;
    hasDoctorProfile: boolean;
};

export type DoctorDashboardKpis = {
    todayTotal: number;
    inPersonToday: number;
    videoToday: number;
    inConsultationCount: number;
    readyForConsultationCount: number;
    consultationTabCount: number;
    pendingManagementCount: number;
    pendingConfirmationCount: number;
    preconsultationCount: number;
    completedToday: number;
};

export type DoctorDashboardPayload = {
    clinicToday: string;
    selectedDate: string;
    selectedDateFormatted: string;
    selectedDateWeekdayFormatted: string;
    facilityContext: DoctorFacilityContext;
    kpis: DoctorDashboardKpis;
    consultationBookings: DoctorBookingItem[];
    managementBookings: DoctorBookingItem[];
    historyBookings: DoctorBookingItem[];
};

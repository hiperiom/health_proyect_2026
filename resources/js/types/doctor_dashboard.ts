export type DoctorTabKey = 'consultation' | 'management' | 'history';

export type DoctorModalityFilter = 'all' | 'in_person' | 'video' | 'laboratory';

export type DoctorAssignableStatus =
    | 'confirmed'
    | 'preconsultation'
    | 'ready_for_consultation'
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

export type DoctorHistoryRange = 'today' | '7d' | '30d';

export type DoctorHomeVitalSnapshot = {
    bp: string | null;
    hr: string | null;
    temp: string | null;
    spo2: string | null;
    triageLevel: string | null;
    notes: string | null;
    authorName: string | null;
    measuredAtFormatted: string | null;
};

export type DoctorHomeAllergy = {
    substance: string;
    criticality: string;
    isPatientReported?: boolean;
};

export type DoctorHomeCondition = {
    name: string;
    severity: string | null;
    isPatientReported: boolean;
};

export type DoctorHomeHistoryEntry = {
    title: string;
    year: string | null;
    isPatientReported: boolean;
};

export type DoctorHomeLastControl = {
    doctorName: string | null;
    dateFormatted: string | null;
    referenceCode: string;
    diagnosisLabel: string | null;
};

export type DoctorClinicalSnapshot = {
    vitals: DoctorHomeVitalSnapshot | null;
    allergies: DoctorHomeAllergy[];
    conditions?: DoctorHomeCondition[];
    surgeries?: DoctorHomeHistoryEntry[];
    hospitalizations?: DoctorHomeHistoryEntry[];
    currentMedications: string[];
    lastControl: DoctorHomeLastControl | null;
};

export type DoctorHomeClinicalNote = {
    id: number;
    noteCode: string;
    status: string;
    statusLabel: string;
    isDraft: boolean;
    codingSystem: string;
    diagnosisCode: string | null;
    diagnosisName: string | null;
    title: string;
    signedAtFormatted: string | null;
};

export type DoctorHomePrescription = {
    id: number;
    code: string;
    status: string;
};

export type DoctorHomeDiagnosticOrder = {
    id: number;
    code: string;
    testName: string;
    orderType: string;
};

export type DoctorHomeAttachedDoc = {
    id: number;
    originalName: string;
    description: string | null;
    mimeType: string | null;
};

export type DoctorHomeBookingItem = DoctorBookingItem & {
    medicalRecordId: number | null;
    mrn: string | null;
    slotVisibility: 'public' | 'private' | null;
    slotVisibilityLabel: string | null;
    canPassToReady: boolean;
    canReschedule: boolean;
    canCancel: boolean;
    attachedDocuments: DoctorHomeAttachedDoc[];
    preconsultationVitalsSummary: string | null;
    clinicalSnapshot: DoctorClinicalSnapshot;
    clinicalNote: DoctorHomeClinicalNote | null;
    prescriptions: DoctorHomePrescription[];
    diagnosticOrders: DoctorHomeDiagnosticOrder[];
    telemedicineDurationMinutes: number | null;
    isRescheduled: boolean;
    historyFilterCategory: 'signed' | 'draft_pending' | 'missed_or_cancelled' | null;
};

export type DoctorCalendarDayActivity = {
    bookingsCount: number;
    videoCount: number;
    slotsCount: number;
};

export type DoctorCalendarMonth = {
    yearMonth: string;
    label: string;
    shortLabel: string;
    consultationDaysCount: number;
    daysWithActivity: Record<string, DoctorCalendarDayActivity>;
};

export type DoctorUpcomingActivity = {
    bookingId: number;
    type: 'video' | 'in_person';
    title: string;
    subtitle: string;
    date: string | null;
    dateFormatted: string;
    timeFormatted: string;
    turnNumber: number | null;
    canOpenVideoRoom: boolean;
    statusLabel: string;
};

export type DoctorHomeFacilityContext = DoctorFacilityContext & {
    specialties: string[];
    licenseNumber: string | null;
    greetingLabel: string;
};

export type DoctorHomeKpis = DoctorDashboardKpis & {
    newPatientsCount: number;
    newPatientsTodayCount: number;
    newPatientsDeltaPct: number | null;
    historyTotalCount: number;
};

export type DoctorHomeDashboardPayload = {
    clinicToday: string;
    selectedDate: string;
    selectedDateFormatted: string;
    selectedDateWeekdayFormatted: string;
    historyRange: DoctorHistoryRange;
    facilityContext: DoctorHomeFacilityContext;
    kpis: DoctorHomeKpis;
    consultationBookings: DoctorHomeBookingItem[];
    managementBookings: DoctorHomeBookingItem[];
    historyBookings: DoctorHomeBookingItem[];
    calendarMonth: DoctorCalendarMonth;
    upcomingActivities: DoctorUpcomingActivity[];
};

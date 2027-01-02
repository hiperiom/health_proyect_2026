export type PatientDashboardTab = 'dashboard' | 'perfil' | 'preferencias';

export type PatientStatTone = 'teal' | 'blue' | 'pink' | 'orange';

export type PatientStatIconKey = 'calendar' | 'file-text' | 'heart' | 'clock';

export type PatientDashboardStat = {
    id: string;
    icon: PatientStatIconKey;
    tone: PatientStatTone;
    value: string;
    label: string;
    trend: 'up' | 'down';
    trendText: string;
};

export type PatientQuickActionIconKey =
    | 'calendar-plus'
    | 'file-text'
    | 'message'
    | 'pill';

export type PatientQuickAction = {
    id: string;
    icon: PatientQuickActionIconKey;
    label: string;
    description: string;
};

export type PatientAppointmentStatus = 'confirmed' | 'pending' | 'completed';

export type PatientAppointmentItem = {
    id: string;
    time: string;
    period: 'AM' | 'PM';
    title: string;
    subtitle: string;
    tone: PatientStatTone;
    status: PatientAppointmentStatus;
    statusText: string;
    dayOfMonth: number;
};

export type PatientFeatureItem = {
    id: string;
    icon: 'calendar' | 'file-text' | 'pill' | 'bell';
    tone: PatientStatTone;
    label: string;
    description: string;
};

export type PatientAppointmentModality = 'video' | 'presencial' | 'laboratorio';

export type PatientAppointmentViewStatus = 'scheduled' | 'completed';

export type PatientAppointmentDetailMode =
    | 'video'
    | 'location'
    | 'instructions';

export type PatientDashboardAppointment = {
    id: string;
    bookingId?: number;
    code?: string;
    modality: PatientAppointmentModality;
    status: PatientAppointmentViewStatus;
    rawStatus?: string;
    statusLabel?: string;
    statusTone?: string;
    isForRelative?: boolean;
    beneficiaryUserId?: number;
    beneficiaryName?: string | null;
    beneficiaryRelationship?: string | null;
    sequenceNumber?: number;
    parentBookingId?: number | null;
    canCancelOrReschedule?: boolean;
    modifyBlockedReason?: string | null;
    canJoinVideoRoom?: boolean;
    videoJoinBlockedReason?: string | null;
    videoRoomUrl?: string | null;
    cancelUrl?: string;
    rescheduleOptionsUrl?: string;
    rescheduleUrl?: string;
    badgeLabel: string;
    title: string;
    provider: string;
    providerRole?: string | null;
    providerPhoto?: string | null;
    dateTime: string;
    dateLabel?: string;
    appointmentDate?: string | null;
    appointmentTime?: string | null;
    queueNumber?: number | null;
    location?: string | null;
    branchOpeningTimeLabel?: string | null;
    branchClosingTimeLabel?: string | null;
    address?: string | null;
    googleMapsUrl?: string | null;
    consultationReason?: string | null;
    labExamsCount?: number;
    documentsCount?: number;
    preparationNotice?: string | null;
    instructions?: string[];
    rating?: number | null;
    ratingComment?: string;
};

export type BookingPenaltyStatus = {
    isPenalized: boolean;
    penaltyUntil: string | null;
    penaltyUntilFormatted: string | null;
};

export type PatientDashboardPromotion = {
    id: number;
    title: string;
    description: string;
    badgeLabel: string;
    icon: string;
    ctaLabel: string;
    ctaVariant: 'primary' | 'outline';
    appointmentModality: string | null;
    terms: string | null;
    startsAt: string | null;
    endsAt: string | null;
    isFeatured: boolean;
};

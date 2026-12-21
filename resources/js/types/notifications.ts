export type PatientNotificationEvent =
    | 'approved'
    | 'cancelled'
    | 'rescheduled'
    | 'completed'
    | 'reminder_48h'
    | 'reminder_24h';

export type PatientNotificationTone =
    | 'success'
    | 'danger'
    | 'warning'
    | 'info'
    | 'primary';

export type PatientNotificationItem = {
    id: string;
    event: PatientNotificationEvent | string;
    bookingId: number | null;
    bookingCode: string | null;
    modality: string | null;
    title: string;
    detail: string;
    beneficiaryName: string | null;
    isForRelative: boolean;
    appointmentDate: string | null;
    appointmentTime: string | null;
    doctorName: string | null;
    specialtyName: string | null;
    actionUrl: string;
    icon: string;
    tone: PatientNotificationTone | string;
    readAt: string | null;
    createdAt: string | null;
    timeAgo: string;
};

export type PatientNotificationPushState = {
    configured: boolean;
    vapidPublicKey: string;
    hasSubscription: boolean;
};

export type PatientNotificationsPayload = {
    unreadCount: number;
    items: PatientNotificationItem[];
    push: PatientNotificationPushState;
};

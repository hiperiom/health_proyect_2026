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

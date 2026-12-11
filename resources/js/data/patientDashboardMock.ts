import type {
    PatientAppointmentItem,
    PatientDashboardStat,
    PatientFeatureItem,
    PatientQuickAction,
} from '@/types/patient_dashboard';

export const PATIENT_DASHBOARD_SUMMARY =
    'Como paciente, puedes gestionar tus citas médicas, consultar resultados de exámenes, revisar tu historial clínico y comunicarte con tu equipo médico.';

export const PATIENT_DASHBOARD_STATS: PatientDashboardStat[] = [
    {
        id: 'pending-appointments',
        icon: 'calendar',
        tone: 'teal',
        value: '3',
        label: 'Citas pendientes',
        trend: 'up',
        trendText: '+1',
    },
    {
        id: 'completed-exams',
        icon: 'file-text',
        tone: 'blue',
        value: '12',
        label: 'Exámenes realizados',
        trend: 'up',
        trendText: '+2',
    },
    {
        id: 'treatment-adherence',
        icon: 'heart',
        tone: 'pink',
        value: '98%',
        label: 'Adherencia al tratamiento',
        trend: 'up',
        trendText: '+5%',
    },
    {
        id: 'days-until-next',
        icon: 'clock',
        tone: 'orange',
        value: '5',
        label: 'Días hasta próxima cita',
        trend: 'down',
        trendText: '-2',
    },
];

export const PATIENT_QUICK_ACTIONS: PatientQuickAction[] = [
    {
        id: 'book-appointment',
        icon: 'calendar-plus',
        label: 'Agendar cita',
        description: 'Solicita una nueva consulta con tu especialista',
    },
    {
        id: 'view-results',
        icon: 'file-text',
        label: 'Ver resultados',
        description: 'Consulta tus informes de laboratorio e imágenes',
    },
    {
        id: 'consult-doctor',
        icon: 'message',
        label: 'Atención Domiciliaria',
        description: 'Abre tus conversaciones domiciliarias activas con el médico',
    },
    {
        id: 'my-medications',
        icon: 'pill',
        label: 'Mis medicamentos',
        description: 'Revisa dosis, horarios y recetas vigentes',
    },
];

export const PATIENT_UPCOMING_APPOINTMENTS: PatientAppointmentItem[] = [
    {
        id: 'appt-1',
        time: '9:00',
        period: 'AM',
        title: 'Consulta General',
        subtitle: 'Dr. Eula Harris',
        tone: 'teal',
        status: 'confirmed',
        statusText: 'Confirmada',
        dayOfMonth: 12,
    },
    {
        id: 'appt-2',
        time: '11:30',
        period: 'AM',
        title: 'Exámenes de sangre',
        subtitle: 'Laboratorio Central',
        tone: 'blue',
        status: 'pending',
        statusText: 'Pendiente',
        dayOfMonth: 15,
    },
    {
        id: 'appt-3',
        time: '3:00',
        period: 'PM',
        title: 'Control odontológico',
        subtitle: 'Dra. Sara Medina',
        tone: 'pink',
        status: 'confirmed',
        statusText: 'Confirmada',
        dayOfMonth: 18,
    },
];

export const PATIENT_CALENDAR_EVENT_DAYS = [5, 12, 15, 18, 22, 25];

export const PATIENT_FEATURES: PatientFeatureItem[] = [
    {
        id: 'feat-agenda',
        icon: 'calendar',
        tone: 'teal',
        label: 'Agenda de citas',
        description: 'Consulta, confirma o reprograma tus citas',
    },
    {
        id: 'feat-history',
        icon: 'file-text',
        tone: 'blue',
        label: 'Historial clínico',
        description: 'Revisa diagnósticos y evolución médica',
    },
    {
        id: 'feat-prescriptions',
        icon: 'pill',
        tone: 'pink',
        label: 'Recetas médicas',
        description: 'Accede a tus tratamientos e indicaciones',
    },
    {
        id: 'feat-reminders',
        icon: 'bell',
        tone: 'orange',
        label: 'Recordatorios',
        description: 'Alertas de medicación y próximas visitas',
    },
];

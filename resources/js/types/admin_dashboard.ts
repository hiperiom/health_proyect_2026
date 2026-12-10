export type AdminDashboardRange = 'today' | '7d' | '30d';

export interface AdminHealthCenterOption {
    id: number;
    name: string;
    center_type_label: string;
}

export interface AdminDashboardKpis {
    active_branches: number;
    total_branches: number;
    active_health_centers: number;
    total_health_centers: number;
    active_consulting_rooms: number;
    total_consulting_rooms: number;
    total_clinical_staff: number;
    active_clinical_staff: number;
    appointments_in_range: number;
    appointments_today: number;
    open_emergencies: number;
    open_episodes: number;
    operational_users_total: number;
    operational_users_active: number;
    operational_users_pending: number;
    active_shifts_today: number;
}

export interface AdminInfrastructureMetrics {
    total_health_centers: number;
    active_health_centers: number;
    total_branches: number;
    active_branches: number;
    independent_branches: number;
    total_consulting_rooms: number;
    active_consulting_rooms: number;
    inactive_consulting_rooms: number;
    total_medical_records: number;
}

export interface AdminWorkforceMetrics {
    doctors_total: number;
    doctors_active: number;
    nurses_total: number;
    nurses_active: number;
    assistance_total: number;
    assistance_active: number;
    specialties_total: number;
    total_clinical_staff: number;
    active_clinical_staff: number;
}

export interface AdminClinicalOpsMetrics {
    appointments_today: number;
    appointments_in_range: number;
    appointments_confirmed: number;
    appointments_pending: number;
    open_episodes: number;
    open_emergencies: number;
    open_consultations: number;
    referred_episodes: number;
    active_shifts_today: number;
    scheduled_shifts_today: number;
}

export interface AdminBranchRow {
    id: number;
    name: string;
    description: string | null;
    health_center_id: number | null;
    health_center_name: string | null;
    health_center_type: string | null;
    google_maps_url: string | null;
    is_active: boolean;
    open_episodes_count: number;
}

export interface AdminAppointmentRow {
    id: number;
    code: string;
    patient_name: string;
    specialty_name: string;
    doctor_name: string;
    outpatient_center: string;
    appointment_date: string;
    appointment_time: string;
    status: string;
}

export interface AdminShiftRow {
    id: number;
    code: string;
    staff_name: string;
    staff_category: string;
    role_label: string | null;
    service_area: string;
    shift_type: string;
    shift_date: string;
    time_window: string;
    status: string;
}

export interface AdminSpecialtyCoverageRow {
    id: number;
    name: string;
    doctors_count: number;
}

export interface AdminOperationalUserRow {
    id: number;
    name: string;
    email: string;
    status: string | null;
    status_label: string;
    is_recent_in_range: boolean;
    roles: Array<{ slug: string; name: string }>;
    created_at_human: string;
}

export interface AdminOperationalAlert {
    id: string;
    severity: 'critical' | 'warning' | 'info';
    title: string;
    detail: string;
    href: string;
    action_label: string;
}

export interface AdminOperationalShortcut {
    slug: string;
    title: string;
    description: string;
    category: string;
    href: string;
}

export interface AdminScopeNotice {
    role_label: string;
    is_superuser: boolean;
    excluded_governance: string[];
}

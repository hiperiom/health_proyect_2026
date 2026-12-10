export interface StaffShiftNursingSummary {
    rounds_count: number;
    critical_beds_count: number;
    open_alerts_count: number;
    pending_tasks_count: number;
    total_tasks_count: number;
    open_alerts_preview: Array<{
        id: number;
        bed_or_scope: string;
        title: string;
        severity: 'alert' | 'pending';
    }>;
}

export interface StaffShiftItem {
    id: number;
    code: string;
    shift_date: string | null;
    shift_type: 'morning' | 'afternoon' | 'night' | '24h';
    shift_type_label: string;
    start_time: string;
    end_time: string;
    service_area: string;
    staff_name: string;
    staff_category: 'doctor' | 'nurse' | 'assistance';
    staff_category_label: string;
    role_label: string;
    assigned_beds: string[];
    status: 'scheduled' | 'active' | 'handover' | 'completed' | 'absent';
    status_label: string;
    is_on_call: boolean;
    handover_notes: string;
    handed_over_to_shift_id: number | null;
    next_shift: {
        id: number;
        code: string;
        staff_name: string;
        shift_type: string;
        schedule: string;
    } | null;
    handover_at: string | null;
    nursing_summary: StaffShiftNursingSummary;
}

export interface StaffShiftHandoverTarget {
    id: number;
    code: string;
    staff_name: string;
    staff_category: string;
    shift_type: string;
    service_area: string;
    schedule: string;
}

export interface StaffShiftMetrics {
    active_count: number;
    scheduled_count: number;
    handover_count: number;
    doctors_on_duty: number;
    nurses_on_duty: number;
    assistance_on_duty: number;
    open_nursing_alerts: number;
}

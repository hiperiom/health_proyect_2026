export interface NursingCareTask {
    id: string;
    label: string;
    completed: boolean;
    completed_at: string | null;
}

export interface NursingVitalsSnapshot {
    bp?: string;
    hr?: number;
    temp?: number;
    spo2?: number;
    glucose?: number | null;
    ketones?: string;
    insulin?: string;
    updated_at?: string;
    recorded_by?: string;
}

export interface NursingMedicationEntry {
    id: string;
    drug: string;
    dose: string;
    route: string;
    notes?: string;
    administered_at: string;
    by: string;
}

export interface NursingEvolutionEntry {
    id: string;
    note: string;
    created_at: string;
    author: string;
}

export interface NursingCareRecordItem {
    id: number;
    staff_shift_id: number;
    round_time: string;
    patient_name: string;
    bed_code: string;
    patient_initials: string;
    acuity_level: 'stable' | 'observation' | 'critical';
    care_tasks: NursingCareTask[];
    completed_tasks: number;
    total_tasks: number;
    vitals: NursingVitalsSnapshot;
    medication_log: NursingMedicationEntry[];
    evolution_notes: NursingEvolutionEntry[];
    is_critical: boolean;
    status: 'pending' | 'in_progress' | 'completed';
}

export interface NursingAlertItem {
    id: number;
    staff_shift_id: number;
    nursing_care_record_id: number | null;
    bed_or_scope: string;
    title: string;
    severity: 'alert' | 'pending';
    action_label: string;
    action_type: 'review' | 'notify_doctor' | 'confirm_med' | 'handover';
    status: 'open' | 'resolved';
    resolution_note: string | null;
    resolved_at: string | null;
}

export interface NursingInventoryItemDto {
    id: number;
    cart_name: string;
    item_name: string;
    unit: string;
    quantity: number;
    min_threshold: number;
    restock_status: 'ok' | 'requested' | 'waiting';
    requested_by: string | null;
    requested_at: string | null;
}

export interface ShiftHeaderSummary {
    id: number;
    code: string;
    shift_date: string | null;
    shift_type: 'morning' | 'afternoon' | 'night' | '24h';
    shift_type_label: string;
    start_time: string;
    end_time: string;
    service_area: string;
    staff_name: string;
    role_label: string;
    assigned_beds: string[];
    status: 'scheduled' | 'active' | 'handover' | 'completed' | 'absent';
    handover_notes: string;
    next_shift: {
        id: number;
        code: string;
        staff_name: string;
        shift_type: string;
        schedule: string;
    } | null;
}

export interface DutyTeamMember {
    id: number;
    code: string;
    staff_name: string;
    staff_category: 'doctor' | 'nurse' | 'assistance';
    staff_category_label: string;
    role_label: string;
    shift_type: string;
    schedule: string;
    status: string;
    is_on_call: boolean;
}

export type AppointmentModalityValue = 'in_person' | 'video' | 'laboratory';

export interface AppointmentModalityOption {
    value: AppointmentModalityValue;
    label: string;
    shortLabel: string;
    description: string;
}

export interface HealthCenterOption {
    id: number;
    name: string;
    subtitle: string;
    description: string | null;
    image: string | null;
    branches_count: number;
}

export interface BranchOption {
    id: number;
    health_center_id: number;
    health_center_name: string | null;
    name: string;
    subtitle: string;
    image: string | null;
    specialty_ids: number[];
    doctor_ids: number[];
}

export interface AppointmentSpecialtyOption {
    id: number;
    name: string;
    subtitle: string;
    icon: string;
    tone: string;
    ambulatory_ids: number[];
    consultation_reasons?: string[];
}

export interface AppointmentDoctorOption {
    id: number;
    name: string;
    subtitle: string;
    license_number: string | null;
    rating?: number | null;
    rating_count?: number | null;
    specialty_ids: number[];
    specialty_names: string[];
    branch_specialties?: Record<number, number[]>;
    ambulatory_ids: number[];
    health_center_ids: number[];
    avatar: string | null;
    initials: string;
}

export interface DoctorAvailableSlot {
    slot_id: number;
    queue_number: number;
    value: string;
    label: string;
    end_time: string;
    shift_label: string;
    shift_window: string;
    appointment_modality: AppointmentModalityValue;
    appointment_modality_label: string;
    consulting_room: string | null;
    remaining_capacity: number;
}

export interface DoctorDayAvailabilitySummary {
    date: string;
    max_patients: number;
    booked_count: number;
    available_spots: number;
    next_queue_number: number | null;
    shift_label: string | null;
    consulting_room: string | null;
}

export interface DoctorAvailabilityResponse {
    month: string;
    first_available_date: string | null;
    available_months: string[];
    days: Record<string, DoctorAvailableSlot[]>;
    day_summaries?: Record<string, DoctorDayAvailabilitySummary>;
}

export interface AppointmentDocumentDraft {
    id: string;
    file: File | null;
    fileName: string;
    fileSize: number;
    description: string;
    documentDate: string;
}

export interface AppointmentSummaryPayload {
    appointmentModality: AppointmentModalityValue;
    appointmentModalityLabel: string;
    healthCenter: HealthCenterOption | null;
    branch: BranchOption | null;
    specialty: AppointmentSpecialtyOption | null;
    doctor: AppointmentDoctorOption | null;
    appointmentDate: string;
    slot: DoctorAvailableSlot | null;
    consultationReason: string;
    documents?: AppointmentDocumentDraft[];
}

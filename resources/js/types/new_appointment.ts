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
}

export interface AppointmentDoctorOption {
    id: number;
    name: string;
    subtitle: string;
    license_number: string | null;
    specialty_ids: number[];
    specialty_names: string[];
    ambulatory_ids: number[];
    health_center_ids: number[];
    avatar: string | null;
    initials: string;
}

export interface DoctorAvailableSlot {
    slot_id: number;
    value: string;
    label: string;
    end_time: string;
    consulting_room: string | null;
    remaining_capacity: number;
}

export interface DoctorAvailabilityResponse {
    month: string;
    first_available_date: string | null;
    available_months: string[];
    days: Record<string, DoctorAvailableSlot[]>;
}

export interface AppointmentSummaryPayload {
    healthCenter: HealthCenterOption | null;
    branch: BranchOption | null;
    specialty: AppointmentSpecialtyOption | null;
    doctor: AppointmentDoctorOption | null;
    appointmentDate: string;
    slot: DoctorAvailableSlot | null;
    consultationReason: string;
}

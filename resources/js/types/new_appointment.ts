export interface OutpatientCenterOption {
    id: string;
    name: string;
    subtitle: string;
    image: string;
}

export interface AppointmentSpecialtyOption {
    id: number | null;
    key: string;
    name: string;
    subtitle: string;
    icon: string;
    tone: string;
}

export interface AppointmentDoctorOption {
    id: number | null;
    key: string;
    name: string;
    subtitle: string;
    specialtyNames: string[];
    rating: number;
    reviews: number;
    avatar: string | null;
    initials: string;
}

export interface AppointmentTimeSlotOption {
    value: string;
    label: string;
}

export interface LabExamDraft {
    uid: string;
    exam_date: string;
    title: string;
    observations: string;
    file: File | null;
    file_name: string;
    file_size_label: string;
}

export interface RecentAppointmentBooking {
    id: number;
    code: string;
    outpatient_center: string;
    outpatient_location: string | null;
    specialty_name: string;
    doctor_name: string;
    doctor_specialty_label: string | null;
    appointment_date: string | null;
    appointment_time: string;
    consultation_reason: string;
    exams_count: number;
    status: string;
    created_at: string | null;
}

export interface AppointmentSummaryPayload {
    outpatientCenter: OutpatientCenterOption | null;
    specialty: AppointmentSpecialtyOption | null;
    doctor: AppointmentDoctorOption | null;
    appointmentDate: string;
    appointmentTime: string;
    appointmentTimeLabel: string;
    consultationReason: string;
    exams: LabExamDraft[];
}

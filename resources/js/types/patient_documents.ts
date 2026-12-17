export interface PatientDocumentAppointmentRef {
    id: number;
    code: string;
    appointment_date: string | null;
    appointment_date_formatted: string | null;
    specialty_name: string;
    doctor_name: string;
    appointment_modality: 'in_person' | 'video' | 'laboratory' | null;
    appointment_modality_label: string | null;
}

export interface PatientDocumentItem {
    id: number;
    description: string;
    document_date: string | null;
    document_date_formatted: string | null;
    original_name: string;
    size_bytes: number;
    size_formatted: string;
    mime_type: string;
    source: 'appointment' | 'manual';
    created_at: string | null;
    created_at_formatted: string | null;
    preview_url: string;
    download_url: string;
    appointment: PatientDocumentAppointmentRef | null;
}

export interface PatientDocumentStats {
    totalDocuments: number;
    totalSizeBytes: number;
    fromAppointmentsCount: number;
    standaloneCount: number;
    quotaMb?: number;
    quotaBytes?: number;
    remainingBytes?: number;
    usagePercent?: number;
}

export interface PatientDocumentFilters {
    search: string;
    source: 'all' | 'appointment' | 'manual';
    sort: 'newest' | 'oldest' | 'date_desc' | 'date_asc';
}

export interface PaginatedPatientDocuments {
    data: PatientDocumentItem[];
    meta: {
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    links: {
        prev: string | null;
        next: string | null;
    };
}

export type AdmissionCheckinStatus =
    | 'pending_arrival'
    | 'pending_docs'
    | 'checked_in'
    | 'in_triage';

export type AssistanceCheckinItem = {
    id: string;
    appointmentTime: string;
    patientName: string;
    documentId: string;
    coverage: string;
    specialty: string;
    doctorName: string;
    room: string;
    status: AdmissionCheckinStatus;
    note?: string | null;
};

export type ConsultingRoomOperationalStatus =
    | 'available'
    | 'occupied'
    | 'cleaning';

export type AssistanceRoomStatusItem = {
    id: string;
    code: string;
    name: string;
    floor: string;
    assignedDoctor: string;
    status: ConsultingRoomOperationalStatus;
    nextSlot: string;
};

export type LogisticsRequestStatus = 'pending' | 'in_progress' | 'completed';

export type AssistanceLogisticsTask = {
    id: string;
    category: 'traslado' | 'insumos' | 'habitacion' | 'confirmacion';
    title: string;
    location: string;
    requestedBy: string;
    priority: 'urgente' | 'normal';
    elapsed: string;
    status: LogisticsRequestStatus;
};

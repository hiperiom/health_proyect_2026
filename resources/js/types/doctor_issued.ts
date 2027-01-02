import type { StructuredPrescriptionItem } from '@/types/medical_consultation';

export type DoctorIssuedOriginFilter = 'all' | 'hce' | 'telemedicine';

export type DoctorIssuedPrescription = {
    id: string;
    code: string;
    origin: 'hce' | 'telemedicine';
    originLabel: string;
    issuedAt: string;
    issuedDate: string;
    patientName: string;
    patientEmail: string;
    patientDocumentId: string;
    mrn: string | null;
    medicalRecordId: number | null;
    specialtyName: string;
    doctorName: string;
    status: string;
    statusLabel: string;
    diagnosisCode: string | null;
    diagnosisName: string | null;
    notes: string;
    validUntil: string | null;
    printUrl: string | null;
    items: StructuredPrescriptionItem[];
};

export type DoctorIssuedPrescriptionSummary = {
    total: number;
    todayCount: number;
    hceCount: number;
    telemedicineCount: number;
};

export type DoctorIssuedLabOrder = {
    id: string;
    code: string;
    origin: 'hce' | 'telemedicine';
    originLabel: string;
    orderType: string;
    orderTypeLabel: string;
    testName: string;
    studies: string[];
    priority: 'rutina' | 'urgente';
    orderStatus: string;
    orderStatusLabel: string;
    resultSummary: string | null;
    referenceRange: string | null;
    abnormalFlag: string | null;
    observations: string;
    occurredAt: string;
    occurredDate: string;
    patientName: string;
    patientDocumentId: string;
    mrn: string | null;
    medicalRecordId: number | null;
    specialtyName: string;
};

export type DoctorIssuedLabOrderSummary = {
    total: number;
    pendingCount: number;
    finalCount: number;
    telemedicineCount: number;
};

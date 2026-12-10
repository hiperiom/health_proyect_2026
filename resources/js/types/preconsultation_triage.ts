export type ClinicalListItem = {
    id: number;
    text: string;
    date: string;
};

export type DailyMedicationItem = {
    id: number;
    name: string;
    dosage: string;
    indications: string;
};

export type TriagePatientProfile = {
    fullName: string;
    documentId: string;
    email: string;
    age: number;
    gender: string;
    phone: string;
    photoUrl: string | null;
};

export type TriageVitalSigns = {
    weight: string;
    height: string;
    temperature: string;
    spo2: string;
    heartRate: string;
    respiratoryRate: string;
    glycemia: string;
    systolicBp: string;
    diastolicBp: string;
};

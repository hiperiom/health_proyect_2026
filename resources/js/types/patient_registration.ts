export type RegisteredPatientSummary = {
    id: number;
    fullName: string;
    email: string;
    dniFormatted: string;
    phoneMobile: string | null;
    createdAt?: string | null;
    passwordResetSent?: boolean;
};

export type PatientRegistrationFlash = {
    registeredPatient?: RegisteredPatientSummary;
};

export type AssistanceStaffOption = {
    value: string;
    label: string;
};

export type AssistanceStaffModel = {
    id: number;
    userId: number;
    name: string;
    email: string;
    status: string | null;
    statusLabel: string | null;
    statusColorClass: string | null;
    employeeCode: string | null;
    position: string | null;
    positionLabel: string | null;
    serviceArea: string | null;
    serviceAreaLabel: string | null;
    shift: string | null;
    shiftLabel: string | null;
    employmentType: string | null;
    employmentTypeLabel: string | null;
    hireDate: string | null;
    workstation: string | null;
    internalExtension: string | null;
    supervisorName: string | null;
    hasBiosecurityTraining: boolean;
    emergencyContactName: string | null;
    emergencyContactPhone: string | null;
    operationalNotes: string | null;
    isActive: boolean;
    usersProfileId: number | null;
    photoUrl: string | null;
    firstName: string | null;
    lastName: string | null;
    nacionality: string | null;
    dni: string | null;
    birthDate: string | null;
    gender: string | null;
    phoneMobile: string | null;
    phoneLandline: string | null;
    stateId: number | null;
    stateName: string | null;
    municipalityId: number | null;
    municipalityName: string | null;
    parishId: number | null;
    parishName: string | null;
    address: string | null;
    healthCenterIds?: number[];
    ambulatoryIds?: number[];
    healthCenters?: Array<{ id: number; name: string }>;
    ambulatories?: Array<{
        id: number;
        name: string;
        healthCenterId: number | null;
    }>;
    createdAt: string | null;
    updatedAt: string | null;
};

export type LinkableAssistanceStaffUser = {
    id: number;
    name: string;
    email: string;
    status: string;
    photoUrl: string | null;
    firstName: string;
    lastName: string;
    nacionality: string;
    dni: string;
    birthDate: string;
    gender: string;
    phoneMobile: string;
    phoneLandline: string;
    stateId: number | null;
    municipalityId: number | null;
    parishId: number | null;
    address: string;
};

export type AssistanceStaffParishOption = {
    id: number;
    name: string;
    municipality_id: number;
};

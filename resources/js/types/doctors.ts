export type AvatarPresetOption = {
    path: string;
    url: string;
    label: string;
};

export type DoctorSpecialtyItem = {
    id: number;
    name: string;
    parent_id: number | null;
};

export type DoctorBranchOption = {
    id: number;
    name: string;
    health_center_id: number;
};

export type DoctorHealthCenterOption = {
    id: number;
    name: string;
    centerTypeLabel: string;
    branches: DoctorBranchOption[];
};

export type DoctorPracticeLocation = {
    id: number;
    name: string;
    healthCenterId: number | null;
    healthCenterName: string | null;
    specialtyIds?: number[];
};

export type DoctorDirectoryCenterOption = {
    id: number;
    name: string;
    description: string | null;
    image: string | null;
    branches_count: number;
};

export type DoctorDirectoryBranchOption = {
    id: number;
    health_center_id: number;
    health_center_name: string;
    name: string;
    description: string | null;
    image: string | null;
    doctors_count: number;
};

export type DoctorTitleItem = {
    id?: number;
    title: string;
    institution: string | null;
    year: number | null;
    is_verified: boolean;
    sort_order?: number;
};

export type DoctorModel = {
    id: number;
    userId: number;
    name: string;
    email: string;
    status: string | null;
    statusLabel: string | null;
    statusColorClass: string | null;
    licenseNumber: string | null;
    hireDate: string | null;
    bio: string | null;
    signatureUrl: string | null;
    stampUrl: string | null;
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
    specialtyIds: number[];
    specialties: DoctorSpecialtyItem[];
    healthCenterIds?: number[];
    healthCenters?: Array<{ id: number; name: string }>;
    ambulatoryIds?: number[];
    branchSpecialties?: Record<number, number[]>;
    practiceLocations: DoctorPracticeLocation[];
    attentionDays: number[];
    hasAgenda: boolean;
    bookableSpecialtyId: number | null;
    titles: DoctorTitleItem[];
    titlesCount: number;
    verifiedTitlesCount: number;
    createdAt: string | null;
    updatedAt: string | null;
};

export type LinkableDoctorUser = {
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

export type DoctorParishOption = {
    id: number;
    name: string;
    municipality_id: number;
};

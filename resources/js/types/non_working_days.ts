export type NonWorkingDayTypeValue =
    | 'holiday'
    | 'medical_vacation'
    | 'administrative_block';

export type NonWorkingDayRecord = {
    id: number;
    date: string;
    title: string;
    type: NonWorkingDayTypeValue;
    typeLabel: string;
    medicalSpecialtyId: number | null;
    medicalSpecialtyName: string | null;
    doctorId: number | null;
    doctorName: string | null;
    isRecurring: boolean;
    notes: string | null;
    createdByName: string | null;
    createdAt: string | null;
};

export type NonWorkingDayStats = {
    total: number;
    holidays: number;
    medicalVacations: number;
    administrativeBlocks: number;
    recurringCount: number;
    upcomingCount: number;
};

export type NonWorkingDayOption = {
    value: string;
    label: string;
};

export type NonWorkingDaySpecialtyOption = {
    id: number;
    name: string;
};

export type NonWorkingDayDoctorOption = {
    id: number;
    name: string;
    specialtyIds: number[];
    licenseNumber: string | null;
};

export type NonWorkingDayFilters = {
    search?: string;
    type?: string;
    scope?: string;
    recurring?: string;
    per_page?: number;
};

export type NonWorkingDayPaginationMeta = {
    current_page?: number;
    last_page?: number;
    per_page?: number;
    total?: number;
    from?: number | null;
    to?: number | null;
};

export type NonWorkingDaysPageProps = {
    items: NonWorkingDayPaginationMeta & {
        data: NonWorkingDayRecord[];
        meta?: NonWorkingDayPaginationMeta;
    };
    stats: NonWorkingDayStats;
    filters?: NonWorkingDayFilters;
    availableTypes: NonWorkingDayOption[];
    availableSpecialties: NonWorkingDaySpecialtyOption[];
    availableDoctors: NonWorkingDayDoctorOption[];
    can: {
        create: boolean;
        update: boolean;
        delete: boolean;
    };
};

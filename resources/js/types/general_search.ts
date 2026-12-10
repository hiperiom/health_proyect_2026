export type GeneralSearchMode = 'simple' | 'advanced';

export type GeneralSearchCategory =
    | 'all'
    | 'patient'
    | 'exam'
    | 'doctor'
    | 'appointment';

export type GeneralSearchBadgeVariant = 'primary' | 'purple' | 'neutral';

export type GeneralSearchTag = {
    label: string;
    variant: GeneralSearchBadgeVariant;
};

export type GeneralSearchRecord = {
    id: string;
    category: Exclude<GeneralSearchCategory, 'all'>;
    title: string;
    subtitle: string;
    document: string;
    area: string;
    gender: 'Masculino' | 'Femenino' | 'N/A';
    status: 'Activo' | 'Pendiente' | 'Completado' | 'En espera';
    date: string;
    updatedLabel: string;
    metaValue: string;
    metaLabel: string;
    tags: GeneralSearchTag[];
    details: string;
};

export type GeneralSearchAdvancedFilters = {
    name: string;
    document: string;
    category: GeneralSearchCategory;
    area: string;
    gender: string;
    status: string;
    dateFrom: string;
    dateTo: string;
};

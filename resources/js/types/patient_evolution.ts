export type EvolutionEntryType =
    | 'historia_inicial'
    | 'evolucion'
    | 'laboratorio'
    | 'imagenes'
    | 'plan'
    | 'receta';

export type EvolutionAuthorRole = 'doctor' | 'enfermeria';

export type EvolutionEpisodeType =
    | 'hospitalization'
    | 'consultation'
    | 'emergency'
    | 'surgery';

export type EvolutionVitals = {
    ta?: string;
    fc?: string;
    temp?: string;
    spo2?: string;
    peso?: string;
    talla?: string;
};

export type EvolutionAttachment = {
    name: string;
    size: string;
};

export type EvolutionEntryContent = {
    signosVitales?: EvolutionVitals;
    motivoConsulta?: string;
    antecedentes?: string;
    enfermedadActual?: string;
    examenFisico?: string;
    problemaIngreso?: string;
    summary?: string;
    text?: string;
    attachments?: EvolutionAttachment[];
};

export type EvolutionEntry = {
    id: number;
    type: EvolutionEntryType;
    typeLabel: string;
    author: string;
    role: EvolutionAuthorRole;
    roleLabel: string;
    date: string;
    time: string;
    content: EvolutionEntryContent;
};

export type EvolutionDayGroup = {
    date: string;
    dayName: string;
    entries: EvolutionEntry[];
};

export type EvolutionEpisode = {
    id: number;
    title: string;
    type: EvolutionEpisodeType;
    dateStart: string;
    dateEnd: string;
    status: 'open' | 'closed';
    days: EvolutionDayGroup[];
};

export type EvolutionPatientBanner = {
    fullName: string;
    documentId: string;
    age: number;
    gender: string;
    birthDate: string;
    bloodType: string;
    lastVisit: string;
};

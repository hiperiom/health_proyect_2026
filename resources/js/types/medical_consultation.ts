export type ConsultationVitals = {
    peso: string;
    talla: string;
    temp: string;
    spo2: string;
    fc: string;
    fr: string;
    glic: string;
    taSis: string;
    taDia: string;
};

export type ConsultationDiagnosis = {
    id: string;
    name: string;
    code: string;
    desc: string;
};

export type HistoricalConsultation = {
    id: number;
    date: string;
    day: string;
    month: string;
    year: string;
    doctor: string;
    spec: string;
    badge: string;
    vitals: ConsultationVitals;
    motivo: string;
    enfermedad: string;
    examen: string;
    diag: ConsultationDiagnosis[];
    plan: string;
};

export type ConsultationResourceKey =
    | 'recipes'
    | 'estudios'
    | 'fotos'
    | 'imagenes'
    | 'archivos'
    | 'constancias';

export type ConsultationNavKey = 'historial' | ConsultationResourceKey;

export type ConsultationResourceMeta = {
    key: ConsultationResourceKey;
    label: string;
    title: string;
    summary: string;
    showCount: boolean;
};

export type ConsultationResourceRecord = {
    id: string;
    title: string;
    notes: string;
    createdAt: string;
};

export type AnatomyGender = 'male' | 'female';

export type AnatomyPartId =
    | 'cabeza'
    | 'cuello'
    | 'pecho-derecho-izquierdo'
    | 'abdomen-medio'
    | 'abdomen-inferior'
    | 'brazo-derecho'
    | 'brazo-izquierdo'
    | 'pie-derecho'
    | 'pie-izquierdo';

export type AnatomyCategoryKey =
    | 'cabeza-cuello'
    | 'tronco'
    | 'extremidades-superiores'
    | 'extremidades-inferiores';

export type AnatomyIconKey =
    | 'brain'
    | 'neck'
    | 'chest'
    | 'abdomen'
    | 'pelvis'
    | 'arm'
    | 'leg';

export type AnatomyRegionMeta = {
    id: AnatomyPartId;
    name: string;
    shortName: string;
    categoryKey: AnatomyCategoryKey;
    categoryLabel: string;
    icon: AnatomyIconKey;
    description: string;
    muscles: string;
};

export type AnatomyCategoryGroup = {
    key: AnatomyCategoryKey;
    label: string;
    icon: AnatomyIconKey;
    regions: AnatomyRegionMeta[];
};

export type ObservationType =
    | 'dolor'
    | 'lesion'
    | 'inflamacion'
    | 'movilidad'
    | 'piel'
    | 'neurologico'
    | 'normal'
    | 'otro';

export type ObservationSeverity = 'leve' | 'moderado' | 'severo' | '';

export type AnatomyObservation = {
    id: string;
    partId: AnatomyPartId;
    partName: string;
    gender: AnatomyGender;
    type: ObservationType;
    typeLabel: string;
    severity: ObservationSeverity;
    date: string;
    description: string;
    recommendations: string;
    createdAt: string;
};

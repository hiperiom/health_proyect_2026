import type {
    AnatomyCategoryGroup,
    AnatomyPartId,
    AnatomyRegionMeta,
    ObservationSeverity,
    ObservationType,
} from '@/types/interactive_anatomy';

export const ANATOMY_REGIONS: Record<AnatomyPartId, AnatomyRegionMeta> = {
    cabeza: {
        id: 'cabeza',
        name: 'Cabeza',
        shortName: 'Cabeza',
        categoryKey: 'cabeza-cuello',
        categoryLabel: 'Cabeza y Cuello',
        icon: 'brain',
        description:
            'Región cefálica que contiene el encéfalo, los órganos de los sentidos y las estructuras craneofaciales.',
        muscles: 'Músculos faciales, temporales, maseteros, occipitofrontal',
    },
    cuello: {
        id: 'cuello',
        name: 'Cuello',
        shortName: 'Cuello',
        categoryKey: 'cabeza-cuello',
        categoryLabel: 'Cabeza y Cuello',
        icon: 'neck',
        description:
            'Región cervical que conecta la cabeza con el tronco. Contiene vértebras cervicales, tráquea, esófago, tiroides y vasos principales.',
        muscles: 'Esternocleidomastoideo, trapecio superior, escalenos',
    },
    'pecho-derecho-izquierdo': {
        id: 'pecho-derecho-izquierdo',
        name: 'Pecho / Tórax',
        shortName: 'Pecho / Tórax',
        categoryKey: 'tronco',
        categoryLabel: 'Tronco',
        icon: 'chest',
        description:
            'Región torácica anterior y pectoral que protege la cavidad cardiopulmonar, la caja costal y el esternón.',
        muscles: 'Pectoral mayor, pectoral menor, intercostales, serrato anterior',
    },
    'abdomen-medio': {
        id: 'abdomen-medio',
        name: 'Abdomen Medio',
        shortName: 'Abdomen Medio',
        categoryKey: 'tronco',
        categoryLabel: 'Tronco',
        icon: 'abdomen',
        description:
            'Región abdominal superior y media (epigastrio, mesogastrio y flancos). Incluye estómago, hígado, intestino delgado y colon transverso.',
        muscles:
            'Recto abdominal (porción superior y media), oblicuos externos e internos',
    },
    'abdomen-inferior': {
        id: 'abdomen-inferior',
        name: 'Abdomen Inferior / Pelvis',
        shortName: 'Abdomen Inferior / Pelvis',
        categoryKey: 'tronco',
        categoryLabel: 'Tronco',
        icon: 'pelvis',
        description:
            'Región abdominal inferior (hipogastrio y fosas ilíacas). Contiene vejiga, asas intestinales y estructuras pélvicas.',
        muscles: 'Recto abdominal inferior, piramidal, transverso del abdomen',
    },
    'brazo-derecho': {
        id: 'brazo-derecho',
        name: 'Brazo Derecho',
        shortName: 'Brazo Derecho',
        categoryKey: 'extremidades-superiores',
        categoryLabel: 'Extremidades Superiores',
        icon: 'arm',
        description:
            'Extremidad superior derecha completa. Incluye articulación glenohumeral, hombro, brazo, codo, antebrazo, muñeca y mano.',
        muscles:
            'Deltoides, bíceps braquial, tríceps, flexores y extensores del antebrazo',
    },
    'brazo-izquierdo': {
        id: 'brazo-izquierdo',
        name: 'Brazo Izquierdo',
        shortName: 'Brazo Izquierdo',
        categoryKey: 'extremidades-superiores',
        categoryLabel: 'Extremidades Superiores',
        icon: 'arm',
        description:
            'Extremidad superior izquierda completa. Incluye articulación glenohumeral, hombro, brazo, codo, antebrazo, muñeca y mano.',
        muscles:
            'Deltoides, bíceps braquial, tríceps, flexores y extensores del antebrazo',
    },
    'pie-derecho': {
        id: 'pie-derecho',
        name: 'Extremidad Inferior Derecha',
        shortName: 'Pierna y Pie Derecho',
        categoryKey: 'extremidades-inferiores',
        categoryLabel: 'Extremidades Inferiores',
        icon: 'leg',
        description:
            'Extremidad inferior derecha completa. Comprende cadera, muslo, articulación de la rodilla, pierna, tobillo y pie.',
        muscles: 'Cuádriceps femoral, aductores, isquiotibiales, gemelos, tibial anterior',
    },
    'pie-izquierdo': {
        id: 'pie-izquierdo',
        name: 'Extremidad Inferior Izquierda',
        shortName: 'Pierna y Pie Izquierdo',
        categoryKey: 'extremidades-inferiores',
        categoryLabel: 'Extremidades Inferiores',
        icon: 'leg',
        description:
            'Extremidad inferior izquierda completa. Comprende cadera, muslo, articulación de la rodilla, pierna, tobillo y pie.',
        muscles: 'Cuádriceps femoral, aductores, isquiotibiales, gemelos, tibial anterior',
    },
};

export const ANATOMY_CATEGORIES: AnatomyCategoryGroup[] = [
    {
        key: 'cabeza-cuello',
        label: 'Cabeza y Cuello',
        icon: 'brain',
        regions: [ANATOMY_REGIONS.cabeza, ANATOMY_REGIONS.cuello],
    },
    {
        key: 'tronco',
        label: 'Tronco',
        icon: 'chest',
        regions: [
            ANATOMY_REGIONS['pecho-derecho-izquierdo'],
            ANATOMY_REGIONS['abdomen-medio'],
            ANATOMY_REGIONS['abdomen-inferior'],
        ],
    },
    {
        key: 'extremidades-superiores',
        label: 'Extremidades Superiores',
        icon: 'arm',
        regions: [
            ANATOMY_REGIONS['brazo-derecho'],
            ANATOMY_REGIONS['brazo-izquierdo'],
        ],
    },
    {
        key: 'extremidades-inferiores',
        label: 'Extremidades Inferiores',
        icon: 'leg',
        regions: [
            ANATOMY_REGIONS['pie-derecho'],
            ANATOMY_REGIONS['pie-izquierdo'],
        ],
    },
];

export const OBSERVATION_TYPE_OPTIONS: {
    value: ObservationType;
    label: string;
}[] = [
    { value: 'dolor', label: 'Dolor / Molestia' },
    { value: 'lesion', label: 'Lesión / Trauma' },
    { value: 'inflamacion', label: 'Inflamación' },
    { value: 'movilidad', label: 'Limitación de movilidad' },
    { value: 'piel', label: 'Condición de piel' },
    { value: 'neurologico', label: 'Evaluación neurológica' },
    { value: 'normal', label: 'Examen normal' },
    { value: 'otro', label: 'Otro' },
];

export const OBSERVATION_SEVERITY_OPTIONS: {
    value: Exclude<ObservationSeverity, ''>;
    label: string;
}[] = [
    { value: 'leve', label: 'Leve' },
    { value: 'moderado', label: 'Moderado' },
    { value: 'severo', label: 'Severo' },
];

export function observationTypeLabel(type: ObservationType): string {
    return (
        OBSERVATION_TYPE_OPTIONS.find((item) => item.value === type)?.label ??
        type
    );
}

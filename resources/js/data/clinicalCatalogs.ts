export type ClinicalStudyCatalogItem = {
    name: string;
    category: 'Laboratorio' | 'Imagenología' | 'Cardiología';
};

export const STUDY_CATALOG: ClinicalStudyCatalogItem[] = [
    { name: 'Hematología completa', category: 'Laboratorio' },
    { name: 'Perfil lipídico completo', category: 'Laboratorio' },
    { name: 'Glicemia basal y HbA1c', category: 'Laboratorio' },
    { name: 'Perfil renal (Urea y Creatinina)', category: 'Laboratorio' },
    { name: 'Perfil hepático (TGO, TGP, Bilirrubina)', category: 'Laboratorio' },
    { name: 'Uroanálisis completo', category: 'Laboratorio' },
    { name: 'Electrolitos séricos (Na, K, Cl)', category: 'Laboratorio' },
    { name: 'Perfil tiroideo (TSH y T4 libre)', category: 'Laboratorio' },
    { name: 'Proteína C Reactiva (PCR) y VSG', category: 'Laboratorio' },
    { name: 'Rayos X de tórax PA', category: 'Imagenología' },
    { name: 'Ecografía abdominal total', category: 'Imagenología' },
    { name: 'Electrocardiograma (12 derivaciones)', category: 'Cardiología' },
    { name: 'Ecocardiograma transtorácico', category: 'Cardiología' },
    { name: 'Tomografía computarizada', category: 'Imagenología' },
];

export function checkCrossAllergyWarning(
    allergies: string[],
    drugNames: string[],
): string | null {
    if (allergies.length === 0) {
        return null;
    }

    const haystack = drugNames.join(' ').toLowerCase();

    if (!haystack.trim()) {
        return null;
    }

    for (const allergy of allergies) {
        const normalized = allergy.trim().toLowerCase();

        if (!normalized) {
            continue;
        }

        const terms = [normalized];

        if (normalized.includes('penicilina')) {
            terms.push(
                'amoxicilina',
                'ampicilina',
                'sultamicilina',
                'augmentin',
                'penicilina',
            );
        }

        if (normalized.includes('ibuprofeno') || normalized.includes('aine')) {
            terms.push(
                'ibuprofeno',
                'diclofenac',
                'naproxeno',
                'ketoprofeno',
                'ketorolac',
                'aspirina',
            );
        }

        if (normalized.includes('sulfa')) {
            terms.push('sulfametoxazol', 'trimetoprim', 'bactrim');
        }

        if (terms.some((term) => haystack.includes(term))) {
            return allergy;
        }
    }

    return null;
}

import type {
    ConsultationResourceKey,
    ConsultationResourceMeta,
    HistoricalConsultation,
} from '@/types/medical_consultation';

export const CONSULTATION_PATIENT = {
    name: 'Ana Rita Chacon',
    recordNumber: '4700188',
    age: 56,
    bloodType: 'O+',
};

export const INITIAL_HISTORICAL_CONSULTATIONS: HistoricalConsultation[] = [
    {
        id: 1,
        date: '2026-01-21',
        day: '21',
        month: 'ENE',
        year: '2026',
        doctor: 'Dra. Laura Cristina Díaz',
        spec: 'Medicina General',
        badge: 'Control',
        vitals: {
            peso: '78',
            talla: '1.65',
            temp: '36.5',
            spo2: '98',
            fc: '78',
            fr: '16',
            glic: '110',
            taSis: '145',
            taDia: '90',
        },
        motivo: 'Actualización de medicamentos para hipertensión y diabetes tipo 2.',
        enfermedad:
            'Paciente refiere ligera cefalea matutina y mareo ocasional al levantarse. Niega dolor torácico o disnea.',
        examen: 'TA: 145/90 mmHg. FC: 78 lpm. Peso: 78 kg. IMC: 29.4. Abdomen blando, depresible, no doloroso. Extremidades sin edema.',
        diag: [
            {
                id: 'hist-1-d1',
                name: 'Hipertensión esencial',
                code: 'BA00',
                desc: 'Presión arterial elevada sin causa secundaria identificada',
            },
            {
                id: 'hist-1-d2',
                name: 'Diabetes mellitus tipo 2',
                code: '5A11',
                desc: 'Resistencia a la insulina con hiperglucemia',
            },
        ],
        plan: 'Ajustar dosis de Losartán a 100mg/día. Continuar Metformina 850mg c/12h. Dieta hiposódica y baja en carbohidratos. Control en 30 días.',
    },
    {
        id: 2,
        date: '2025-11-15',
        day: '15',
        month: 'NOV',
        year: '2025',
        doctor: 'Dr. Luis E. Giménez',
        spec: 'Cardiología',
        badge: 'Especialidad',
        vitals: {
            peso: '76',
            talla: '1.65',
            temp: '36.6',
            spo2: '99',
            fc: '72',
            fr: '14',
            glic: '95',
            taSis: '120',
            taDia: '80',
        },
        motivo: 'Evaluación cardiológica de rutina por antecedente familiar.',
        enfermedad:
            'Asintomático cardiovascularmente. Niega palpitaciones, síncope o dolor precordial.',
        examen: 'Rítmico, normocárdico, sin soplos. Pulsos periféricos presentes y simétricos. ECG: Ritmo sinusal normal.',
        diag: [
            {
                id: 'hist-2-d1',
                name: 'Riesgo cardiovascular bajo',
                code: 'BD1Z',
                desc: 'Sin factores de riesgo mayores modificables',
            },
        ],
        plan: 'Mantener estilo de vida saludable. Ejercicio aeróbico 150 min/semana. Control anual.',
    },
    {
        id: 3,
        date: '2025-08-10',
        day: '10',
        month: 'AGO',
        year: '2025',
        doctor: 'Dra. Mariana Michell',
        spec: 'Traumatología',
        badge: 'Urgencia',
        vitals: {
            peso: '75',
            talla: '1.65',
            temp: '36.8',
            spo2: '97',
            fc: '88',
            fr: '18',
            glic: '105',
            taSis: '130',
            taDia: '85',
        },
        motivo: 'Dolor agudo en hombro derecho tras caída.',
        enfermedad:
            'Traumatismo directo en hombro derecho. Dolor intenso a la movilización activa y pasiva. Limitación funcional.',
        examen: 'Edema leve en región acromial. Dolor a la palpación en manguito rotador. Prueba de Jobe positiva.',
        diag: [
            {
                id: 'hist-3-d1',
                name: 'Lesión del manguito rotador',
                code: 'FB40',
                desc: 'Desgarro parcial de tendón supraespinoso',
            },
        ],
        plan: 'Reposo relativo, cabestrillo por 2 semanas. AINEs por 7 días. Fisioterapia iniciada. Control en 15 días.',
    },
];

export const CONSULTATION_RESOURCES: ConsultationResourceMeta[] = [
    {
        key: 'recipes',
        label: 'Récipes',
        title: 'Récipes Médicos',
        summary:
            'En esta sección podrá gestionar todas las recetas médicas del paciente, incluyendo prescripciones actuales, histórico de recetas y medicamentos activos. Aquí podrá agregar, modificar o archivar recetas según sea necesario.',
        showCount: true,
    },
    {
        key: 'estudios',
        label: 'Estudios',
        title: 'Estudios Diagnósticos',
        summary:
            'Aquí podrá ver y gestionar todos los estudios diagnósticos solicitados para el paciente, incluyendo laboratorios, imágenes y otros exámenes especializados. También podrá ver resultados y generar solicitudes nuevas.',
        showCount: true,
    },
    {
        key: 'fotos',
        label: 'Fotografías',
        title: 'Fotografías Clínicas',
        summary:
            'En esta sección podrá adjuntar y visualizar fotografías clínicas del paciente, útiles para documentar hallazgos dermatológicos, evolución de heridas y otros hallazgos visuales relevantes para el diagnóstico.',
        showCount: true,
    },
    {
        key: 'imagenes',
        label: 'Imágenes',
        title: 'Imágenes Médicas',
        summary:
            'Aquí podrá gestionar imágenes médicas del paciente como radiografías, tomografías, resonancias magnéticas y ecografías. Podrá adjuntar archivos DICOM, ver reportes y compartir con otros especialistas.',
        showCount: true,
    },
    {
        key: 'archivos',
        label: 'Archivos',
        title: 'Otros Archivos',
        summary:
            'En esta sección podrá adjuntar documentos adicionales del paciente como consentimientos informados, referencias externas, resultados de otros centros médicos y cualquier documentación relevante al expediente.',
        showCount: true,
    },
    {
        key: 'constancias',
        label: 'Constancias',
        title: 'Constancias Médicas',
        summary:
            'Aquí podrá generar constancias médicas para el paciente, incluyendo constancias de salud, incapacidades laborales, certificados de atención y otros documentos oficiales requeridos.',
        showCount: false,
    },
];

export const CONSULTATION_RESOURCES_MAP: Record<
    ConsultationResourceKey,
    ConsultationResourceMeta
> = CONSULTATION_RESOURCES.reduce(
    (acc, item) => {
        acc[item.key] = item;
        return acc;
    },
    {} as Record<ConsultationResourceKey, ConsultationResourceMeta>,
);

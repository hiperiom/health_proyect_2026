import type {
    GeneralSearchCategory,
    GeneralSearchRecord,
} from '@/types/general_search';

export const GENERAL_SEARCH_AREAS: string[] = [
    'Emergencia',
    'UCI',
    'Hospitalización',
    'Consulta Externa',
    'Laboratorio',
    'Pediatría',
];

export const GENERAL_SEARCH_STATUSES: string[] = [
    'Activo',
    'En espera',
    'Pendiente',
    'Completado',
];

export const GENERAL_SEARCH_CATEGORIES: Array<{
    key: GeneralSearchCategory;
    label: string;
}> = [
    { key: 'all', label: 'Todos' },
    { key: 'patient', label: 'Pacientes' },
    { key: 'exam', label: 'Exámenes' },
    { key: 'doctor', label: 'Doctores' },
    { key: 'appointment', label: 'Citas' },
];

export const GENERAL_SEARCH_RECORDS: GeneralSearchRecord[] = [
    {
        id: 'rec-1',
        category: 'patient',
        title: 'Goncalves, Antonio',
        subtitle: 'V-1.761.308 • 49 años • Masculino',
        document: 'V-1.761.308',
        area: 'Emergencia',
        gender: 'Masculino',
        status: 'Activo',
        date: '2026-12-10',
        updatedLabel: 'Hace 5 min',
        metaValue: 'EA CUB. 2',
        metaLabel: 'Ubicación',
        tags: [
            { label: 'Paciente', variant: 'purple' },
            { label: 'Activo', variant: 'primary' },
            { label: 'Hace 5 min', variant: 'neutral' },
        ],
        details:
            'Ingreso por observación clínica en Emergencia Adultos. Signos vitales estables, en espera de resultados de perfil bioquímico.',
    },
    {
        id: 'rec-2',
        category: 'patient',
        title: 'Chacon de Aliano, Ana Rita',
        subtitle: 'V-4.700.188 • 56 años • Femenino',
        document: 'V-4.700.188',
        area: 'Hospitalización',
        gender: 'Femenino',
        status: 'Activo',
        date: '2026-12-10',
        updatedLabel: 'Hace 12 min',
        metaValue: 'HB HAB. 301',
        metaLabel: 'Ubicación',
        tags: [
            { label: 'Paciente', variant: 'purple' },
            { label: 'Activo', variant: 'primary' },
            { label: 'Control HTA', variant: 'neutral' },
        ],
        details:
            'Paciente en seguimiento por hipertensión arterial y diabetes mellitus tipo 2. Última evolución registrada por Medicina Interna.',
    },
    {
        id: 'rec-3',
        category: 'exam',
        title: 'Hemograma Completo + Química Sanguínea',
        subtitle: 'Paciente: Pérez, Carlos (V-8.765.432) • Orden #LAB-4821',
        document: 'V-8.765.432',
        area: 'Laboratorio',
        gender: 'Masculino',
        status: 'Completado',
        date: '2026-12-09',
        updatedLabel: 'Hace 25 min',
        metaValue: 'LAB-4821',
        metaLabel: 'Laboratorio',
        tags: [
            { label: 'Laboratorio', variant: 'purple' },
            { label: 'Completado', variant: 'primary' },
            { label: 'Hace 25 min', variant: 'neutral' },
        ],
        details:
            'Resultados validados por bioanalista de guardia. Hemoglobina 13.8 g/dL, leucocitos 8.200/mm³, glicemia basal 104 mg/dL.',
    },
    {
        id: 'rec-4',
        category: 'patient',
        title: 'Pérez, Carlos',
        subtitle: 'V-8.765.432 • 62 años • Masculino',
        document: 'V-8.765.432',
        area: 'UCI',
        gender: 'Masculino',
        status: 'Activo',
        date: '2026-12-10',
        updatedLabel: 'Hace 8 min',
        metaValue: 'UCI CAMA 5',
        metaLabel: 'Ubicación',
        tags: [
            { label: 'Paciente', variant: 'purple' },
            { label: 'Activo', variant: 'primary' },
            { label: 'Alto Riesgo', variant: 'neutral' },
        ],
        details:
            'Monitoreo continuo en Unidad de Cuidados Intensivos. Evaluación cardiológica programada para turno vespertino.',
    },
    {
        id: 'rec-5',
        category: 'doctor',
        title: 'Dr. Alejandro José Vargas Mendoza',
        subtitle: 'MPPS-847291 • Cardiología Clínica y Medicina Interna',
        document: 'V-16.842.910',
        area: 'Consulta Externa',
        gender: 'Masculino',
        status: 'Activo',
        date: '2026-12-10',
        updatedLabel: 'En turno',
        metaValue: 'CON-201',
        metaLabel: 'Consultorio',
        tags: [
            { label: 'Doctor', variant: 'purple' },
            { label: 'Activo', variant: 'primary' },
            { label: 'Cardiología', variant: 'neutral' },
        ],
        details:
            'Especialista en Cardiología Clínica y Medicina Interna con disponibilidad activa en agenda matutina y vespertina.',
    },
    {
        id: 'rec-6',
        category: 'exam',
        title: 'Ecocardiograma Transtorácico Doppler',
        subtitle: 'Paciente: Rodríguez, María (V-2.345.678) • Orden #IMG-1109',
        document: 'V-2.345.678',
        area: 'Consulta Externa',
        gender: 'Femenino',
        status: 'Pendiente',
        date: '2026-12-10',
        updatedLabel: 'Hace 1 hora',
        metaValue: 'IMG-1109',
        metaLabel: 'Estudio',
        tags: [
            { label: 'Imagenología', variant: 'purple' },
            { label: 'Pendiente', variant: 'neutral' },
        ],
        details:
            'Estudio solicitado por Cardiología para evaluación de función ventricular izquierda y válvulas cardíacas.',
    },
    {
        id: 'rec-7',
        category: 'patient',
        title: 'Martínez, Ana',
        subtitle: 'V-15.234.567 • 8 años • Femenino',
        document: 'V-15.234.567',
        area: 'Pediatría',
        gender: 'Femenino',
        status: 'En espera',
        date: '2026-12-10',
        updatedLabel: 'Hace 18 min',
        metaValue: 'PED CUB. 4',
        metaLabel: 'Ubicación',
        tags: [
            { label: 'Paciente', variant: 'purple' },
            { label: 'En espera', variant: 'neutral' },
            { label: 'Pediatría', variant: 'primary' },
        ],
        details:
            'Paciente pediátrica en observación por cuadro febril leve. Triaje completado, en espera de reevaluación.',
    },
    {
        id: 'rec-8',
        category: 'appointment',
        title: 'Control Post-Operatorio Traumatología',
        subtitle: 'Paciente: Hernández, José (V-10.987.654) • Dra. Mariana Michell',
        document: 'V-10.987.654',
        area: 'Consulta Externa',
        gender: 'Masculino',
        status: 'En espera',
        date: '2026-12-11',
        updatedLabel: 'Mañana 10:00 AM',
        metaValue: 'CON-104',
        metaLabel: 'Consultorio',
        tags: [
            { label: 'Cita Médica', variant: 'purple' },
            { label: 'Confirmada', variant: 'primary' },
            { label: 'Mañana 10:00 AM', variant: 'neutral' },
        ],
        details:
            'Cita de control a 15 días de lesión del manguito rotador. Incluye revisión de movilidad articular y plan de fisioterapia.',
    },
    {
        id: 'rec-9',
        category: 'doctor',
        title: 'Dra. Laura Cristina Díaz',
        subtitle: 'MPPS-731204 • Medicina General y Preventiva',
        document: 'V-18.430.112',
        area: 'Consulta Externa',
        gender: 'Femenino',
        status: 'Activo',
        date: '2026-12-10',
        updatedLabel: 'Disponible',
        metaValue: 'CON-102',
        metaLabel: 'Consultorio',
        tags: [
            { label: 'Doctor', variant: 'purple' },
            { label: 'Activo', variant: 'primary' },
            { label: 'Medicina General', variant: 'neutral' },
        ],
        details:
            'Médico tratante en consulta ambulatoria de control crónico, chequeos preventivos y medicina familiar.',
    },
];

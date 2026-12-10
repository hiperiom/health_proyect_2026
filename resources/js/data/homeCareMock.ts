import type {
    HomeCareEpisode,
    HomeCareStageMeta,
    HomeCareVitals,
    News2Result,
} from '@/types/home_care';

export const HOME_CARE_STAGES: HomeCareStageMeta[] = [
    {
        key: 'intake',
        title: 'Triaje / Admisión',
        subtitle: 'Solicitudes recientes por evaluar',
    },
    {
        key: 'active_chat',
        title: 'En Evaluación (Chat)',
        subtitle: 'Consulta domiciliaria activa',
    },
    {
        key: 'escalation',
        title: 'Alerta / Seguimiento',
        subtitle: 'Banderas rojas o visita en curso',
        wipLimit: 3,
    },
    {
        key: 'discharged',
        title: 'Alta Domiciliaria',
        subtitle: 'Plan terapéutico y récipe entregados',
    },
];

export const HOME_CARE_CHAT_MACROS: Array<{
    id: string;
    label: string;
    text: string;
}> = [
    {
        id: 'vitals',
        label: 'Solicitar vitales',
        text: 'Por favor realice una nueva toma de saturación de oxígeno (SpO2), tensión arterial y temperatura en reposo (5 min) y compártala por este chat.',
    },
    {
        id: 'red-flags',
        label: 'Signos de alarma',
        text: 'Signos de alarma inmediatos: dificultad respiratoria en reposo, SpO2 menor a 92%, dolor torácico opresivo o confusión súbita. Ante cualquiera de ellos, avise aquí o acuda a emergencia.',
    },
    {
        id: 'meds',
        label: 'Verificar medicación',
        text: '¿Ha podido tomar las dosis indicadas en el horario pautado y presenta buena tolerancia gástrica sin reacciones adversas?',
    },
    {
        id: 'visit',
        label: 'Coordinar visita',
        text: 'Estamos coordinando visita de enfermería domiciliaria para valoración presencial y toma de muestra. Confirme si el cuidador estará disponible en el domicilio.',
    },
];

export const COMMON_CIE11_DIAGNOSES: Array<{
    code: string;
    name: string;
}> = [
    { code: 'BA00', name: 'Hipertensión esencial descompensada' },
    { code: 'CA40', name: 'Neumonía adquirida en la comunidad leve' },
    { code: 'CA22', name: 'Exacerbación de EPOC' },
    { code: '5A11', name: 'Diabetes mellitus tipo 2 con hiperglucemia' },
    { code: 'GC08', name: 'Infección de vías urinarias no complicada' },
    { code: 'BD10', name: 'Insuficiencia cardíaca congestiva compensada' },
    { code: '1B70', name: 'Celulitis bacteriana de extremidad inferior' },
];

/**
 * Computes clinical National Early Warning Score 2 (NEWS2) from home telemetry.
 */
export function calculateNews2(vitals: HomeCareVitals): News2Result {
    let score = 0;
    let hasSingleExtreme = false;
    const triggers: string[] = [];

    // 1. Respiratory Rate
    const rr = vitals.respiratoryRate;
    if (rr <= 8 || rr >= 25) {
        score += 3;
        hasSingleExtreme = true;
        triggers.push(`FR crítica (${rr} rpm)`);
    } else if (rr >= 21) {
        score += 2;
        triggers.push(`Taquipnea (${rr} rpm)`);
    } else if (rr <= 11) {
        score += 1;
    }

    // 2. SpO2 (Scale 1)
    const spo2 = vitals.spo2;
    if (spo2 <= 91) {
        score += 3;
        hasSingleExtreme = true;
        triggers.push(`Hipoxemia SpO2 ${spo2}%`);
    } else if (spo2 <= 93) {
        score += 2;
        triggers.push(`SpO2 limítrofe (${spo2}%)`);
    } else if (spo2 <= 95) {
        score += 1;
    }

    // 3. Systolic BP
    const sbp = vitals.systolicBp;
    if (sbp <= 90 || sbp >= 220) {
        score += 3;
        hasSingleExtreme = true;
        triggers.push(`TA sistólica crítica (${sbp} mmHg)`);
    } else if (sbp <= 100) {
        score += 2;
        triggers.push(`Hipotensión relativa (${sbp} mmHg)`);
    } else if (sbp <= 110) {
        score += 1;
    } else if (sbp >= 170) {
        score += 2;
        triggers.push(`Crisis hipertensiva (${sbp}/${vitals.diastolicBp} mmHg)`);
    }

    // 4. Heart Rate
    const hr = vitals.heartRate;
    if (hr <= 40 || hr >= 131) {
        score += 3;
        hasSingleExtreme = true;
        triggers.push(`FC crítica (${hr} lpm)`);
    } else if (hr >= 111) {
        score += 2;
        triggers.push(`Taquicardia (${hr} lpm)`);
    } else if (hr <= 50 || hr >= 91) {
        score += 1;
    }

    // 5. Temperature
    const temp = vitals.temperature;
    if (temp <= 35.0) {
        score += 3;
        hasSingleExtreme = true;
        triggers.push(`Hipotermia (${temp.toFixed(1)} °C)`);
    } else if (temp >= 39.1) {
        score += 2;
        triggers.push(`Fiebre alta (${temp.toFixed(1)} °C)`);
    } else if (temp <= 36.0 || temp >= 38.1) {
        score += 1;
        if (temp >= 38.1) {
            triggers.push(`Febrícula/Fiebre (${temp.toFixed(1)} °C)`);
        }
    }

    // 6. Consciousness (ACVPU)
    if (vitals.consciousness !== 'A') {
        score += 3;
        hasSingleExtreme = true;
        triggers.push(`Alteración de conciencia (${vitals.consciousness})`);
    }

    if (score >= 5 || hasSingleExtreme) {
        return { score, acuity: 'high', label: 'Alerta', triggers };
    }
    if (score >= 3) {
        return { score, acuity: 'medium', label: 'Moderado', triggers };
    }
    return { score, acuity: 'low', label: 'Estable', triggers };
}

export const INITIAL_HOME_CARE_EPISODES: HomeCareEpisode[] = [
    {
        id: 'hc-201',
        code: 'DOM-201',
        stage: 'intake',
        patientName: 'Carmen Teresa Blanco',
        documentId: 'V-6.412.890',
        age: 68,
        gender: 'Femenino',
        bloodType: 'O+',
        address: 'Av. Los Próceres, Res. El Parque, Piso 3, Apto 3B',
        parish: 'Chacao, Miranda',
        caregiverName: 'Laura Blanco (Hija)',
        caregiverPhone: '+58 414-322-8910',
        assignedClinician: 'Dr. Alejandro Vargas',
        chiefComplaint: 'Cefalea occipital y cifras tensionales elevadas en casa',
        lastActivityLabel: 'Hace 6 min',
        unreadCount: 2,
        homeVisitDispatched: false,
        allergies: ['Penicilina'],
        chronicConditions: [
            'Hipertensión arterial esencial (12 años)',
            'Dislipidemia mixta',
        ],
        surgicalHistory: ['Colecistectomía laparoscópica (2017)'],
        dailyMedications: [
            'Losartán 50 mg VO cada 12h',
            'Atorvastatina 20 mg VO noche',
        ],
        vitals: {
            systolicBp: 162,
            diastolicBp: 96,
            heartRate: 88,
            respiratoryRate: 18,
            spo2: 97,
            temperature: 36.6,
            glycemia: 112,
            consciousness: 'A',
            recordedAt: '12:38 PM',
        },
        messages: [
            {
                id: 'm-201-1',
                sender: 'caregiver',
                senderName: 'Laura Blanco (Cuidadora)',
                text: 'Buenas tardes doctor, mamá amaneció con dolor de cabeza detrás de la nuca. Le tomamos la tensión hace 10 minutos y marcó 162/96.',
                timestamp: '12:38 PM',
            },
            {
                id: 'm-201-2',
                sender: 'caregiver',
                senderName: 'Laura Blanco (Cuidadora)',
                text: 'Ayer olvidó tomar la dosis nocturna de Losartán. No tiene dolor de pecho ni visión borrosa.',
                timestamp: '12:40 PM',
            },
        ],
        diagnoses: [],
        prescriptions: [],
        medicalHistory: [
            {
                id: 'h-201-1',
                date: '14 Oct 2026',
                type: 'Control Cardiología',
                summary:
                    'TA controlada 128/80 mmHg. Se mantuvo Losartán 50 mg BID y dieta hiposódica.',
                clinician: 'Dr. Alejandro Vargas',
            },
            {
                id: 'h-201-2',
                date: '02 Ago 2026',
                type: 'Laboratorio',
                summary:
                    'Creatinina 0.88 mg/dL, Potasio 4.2 mEq/L, Perfil lipídico en meta.',
                clinician: 'Laboratorio Central',
            },
        ],
    },
    {
        id: 'hc-202',
        code: 'DOM-202',
        stage: 'intake',
        patientName: 'Miguel Ángel Paredes',
        documentId: 'V-14.890.331',
        age: 44,
        gender: 'Masculino',
        bloodType: 'A+',
        address: 'Calle Élice, Edif. Altamira Sur, Apto 7A',
        parish: 'Chacao, Miranda',
        caregiverName: 'Andrea Paredes (Esposa)',
        caregiverPhone: '+58 412-655-0192',
        assignedClinician: 'Dra. Elena Silva',
        chiefComplaint: 'Fiebre vespertina y disuria de 48 horas de evolución',
        lastActivityLabel: 'Hace 14 min',
        unreadCount: 1,
        homeVisitDispatched: false,
        allergies: ['Sulfonamidas'],
        chronicConditions: ['Litiasis renal previa (2022)'],
        surgicalHistory: ['Ninguna'],
        dailyMedications: ['Ninguna medicación fija'],
        vitals: {
            systolicBp: 124,
            diastolicBp: 78,
            heartRate: 96,
            respiratoryRate: 18,
            spo2: 98,
            temperature: 38.4,
            glycemia: 98,
            consciousness: 'A',
            recordedAt: '12:30 PM',
        },
        messages: [
            {
                id: 'm-202-1',
                sender: 'patient',
                senderName: 'Miguel Ángel Paredes',
                text: 'Hola, tengo ardor al orinar desde el martes y hoy el termómetro marcó 38.4 °C con escalofríos leves.',
                timestamp: '12:30 PM',
            },
        ],
        diagnoses: [],
        prescriptions: [],
        medicalHistory: [
            {
                id: 'h-202-1',
                date: '19 May 2026',
                type: 'Consulta Medicina Interna',
                summary:
                    'Chequeo anual normal. Ecografía renal sin cálculos obstructivos.',
                clinician: 'Dra. Elena Silva',
            },
        ],
    },
    {
        id: 'hc-203',
        code: 'DOM-203',
        stage: 'active_chat',
        patientName: 'Ana Rita Chacón',
        documentId: 'V-4.700.188',
        age: 56,
        gender: 'Femenino',
        bloodType: 'O+',
        address: 'Urb. Los Palos Grandes, 3ra Transversal, Qta. Rosamar',
        parish: 'Chacao, Miranda',
        caregiverName: 'Carlos Aliano (Esposo)',
        caregiverPhone: '+58 412-548-3323',
        assignedClinician: 'Dr. Alejandro Vargas',
        chiefComplaint: 'Seguimiento post-egreso apendicectomía y control de herida',
        lastActivityLabel: 'Hace 4 min',
        unreadCount: 1,
        homeVisitDispatched: false,
        allergies: ['Penicilina', 'Ibuprofeno'],
        chronicConditions: [
            'Hipertensión arterial',
            'Diabetes mellitus tipo 2',
        ],
        surgicalHistory: [
            'Apendicectomía laparoscópica (05 Dic 2026)',
            'Reparación manguito rotador (2015)',
        ],
        dailyMedications: [
            'Losartán 50 mg VO diario',
            'Metformina 850 mg VO con desayuno y cena',
        ],
        vitals: {
            systolicBp: 134,
            diastolicBp: 82,
            heartRate: 82,
            respiratoryRate: 17,
            spo2: 98,
            temperature: 37.1,
            glycemia: 138,
            consciousness: 'A',
            recordedAt: '12:41 PM',
        },
        messages: [
            {
                id: 'm-203-1',
                sender: 'clinician',
                senderName: 'Dr. Alejandro Vargas',
                tag: 'clinico',
                text: 'Buenas tardes Sra. Ana Rita. ¿Cómo ha evolucionado el dolor en la zona de los puntos y la glicemia capilar de hoy?',
                timestamp: '12:25 PM',
            },
            {
                id: 'm-203-2',
                sender: 'patient',
                senderName: 'Ana Rita Chacón',
                text: 'Mucho mejor doctor, el dolor bajó a 2/10. La herida está seca sin enrojecimiento y la glicemia dio 138 mg/dL tras el desayuno.',
                timestamp: '12:41 PM',
                attachmentLabel: 'foto_herida_dia5.jpg',
            },
        ],
        diagnoses: [
            {
                id: 'd-203-1',
                name: 'Evolución postoperatoria favorable de apendicectomía',
                cie11Code: 'QA02',
                certainty: 'definitivo',
                notes: 'Herida quirúrgica limpia, sin signos de dehiscencia ni infección local.',
                createdAt: '12:28 PM',
                author: 'Dr. Alejandro Vargas',
            },
        ],
        prescriptions: [],
        medicalHistory: [
            {
                id: 'h-203-1',
                date: '05 Dic 2026',
                type: 'Egreso Hospitalario',
                summary:
                    'Apendicectomía laparoscópica sin complicaciones. Alta a programa de atención domiciliaria.',
                clinician: 'Dr. Carlos Ramírez',
            },
            {
                id: 'h-203-2',
                date: '20 Nov 2026',
                type: 'Control Endocrinología',
                summary: 'HbA1c 6.9%. Continúa Metformina 850 mg BID.',
                clinician: 'Dr. Miles',
            },
        ],
    },
    {
        id: 'hc-204',
        code: 'DOM-204',
        stage: 'active_chat',
        patientName: 'José Gregorio Hernández',
        documentId: 'V-10.907.654',
        age: 55,
        gender: 'Masculino',
        bloodType: 'B+',
        address: 'Av. Principal de El Cafetal, Res. Santa Marta, Apto 11C',
        parish: 'Baruta, Miranda',
        caregiverName: 'Rosa de Hernández (Esposa)',
        caregiverPhone: '+58 416-710-4451',
        assignedClinician: 'Dr. Alejandro Vargas',
        chiefComplaint: 'Edema maleolar vespertino y control de diurético oral',
        lastActivityLabel: 'Hace 19 min',
        unreadCount: 0,
        homeVisitDispatched: false,
        allergies: [],
        chronicConditions: ['Insuficiencia cardíaca NYHA II', 'HTA crónica'],
        surgicalHistory: ['Angioplastia coronaria (2023)'],
        dailyMedications: [
            'Furosemida 40 mg VO mañana',
            'Bisoprolol 5 mg VO diario',
            'Enalapril 10 mg VO cada 12h',
        ],
        vitals: {
            systolicBp: 128,
            diastolicBp: 76,
            heartRate: 74,
            respiratoryRate: 19,
            spo2: 95,
            temperature: 36.5,
            glycemia: 104,
            consciousness: 'A',
            recordedAt: '12:22 PM',
        },
        messages: [
            {
                id: 'm-204-1',
                sender: 'patient',
                senderName: 'José Gregorio Hernández',
                text: 'Hoy me pesé en ayunas: 78.9 kg (subí 0.9 kg respecto al lunes) y noto los tobillos algo hinchados.',
                timestamp: '12:10 PM',
            },
            {
                id: 'm-204-2',
                sender: 'clinician',
                senderName: 'Dr. Alejandro Vargas',
                tag: 'indicaciones',
                text: 'Recibido Sr. José. Restrinja líquidos a 1.5 L/día hoy y envíeme control de saturación y peso mañana a las 7:00 AM para ajustar diurético.',
                timestamp: '12:22 PM',
            },
        ],
        diagnoses: [
            {
                id: 'd-204-1',
                name: 'Insuficiencia cardíaca congestiva leve en ajuste',
                cie11Code: 'BD10',
                certainty: 'definitivo',
                notes: 'Retención hídrica leve sin ortopnea ni crepitantes reportados.',
                createdAt: '12:20 PM',
                author: 'Dr. Alejandro Vargas',
            },
        ],
        prescriptions: [],
        medicalHistory: [
            {
                id: 'h-204-1',
                date: '28 Nov 2026',
                type: 'Ecocardiograma',
                summary: 'FEVI 44%, disfunción diastólica grado II estable.',
                clinician: 'Dr. Alejandro Vargas',
            },
        ],
    },
    {
        id: 'hc-205',
        code: 'DOM-205',
        stage: 'escalation',
        patientName: 'Carlos Eduardo Pérez',
        documentId: 'V-8.765.432',
        age: 72,
        gender: 'Masculino',
        bloodType: 'A-',
        address: 'Av. San Juan Bosco, Res. La Castellana, Apto 5D',
        parish: 'Chacao, Miranda',
        caregiverName: 'Sofía Pérez (Hija)',
        caregiverPhone: '+58 424-219-8874',
        assignedClinician: 'Dr. Alejandro Vargas',
        chiefComplaint: 'Disnea progresiva y caída de SpO2 a 90% en paciente EPOC',
        lastActivityLabel: 'Hace 2 min',
        unreadCount: 3,
        homeVisitDispatched: true,
        allergies: ['Ácido acetilsalicílico (AAS)'],
        chronicConditions: ['EPOC estadio GOLD III', 'Hipertensión arterial'],
        surgicalHistory: ['Hernioplastia inguinal (2018)'],
        dailyMedications: [
            'Tiotropio 18 mcg inhalado diario',
            'Budesonida/Formoterol 160/4.5 mcg BID',
            'Amlodipina 5 mg VO diario',
        ],
        vitals: {
            systolicBp: 146,
            diastolicBp: 88,
            heartRate: 114,
            respiratoryRate: 24,
            spo2: 90,
            temperature: 38.2,
            glycemia: 126,
            consciousness: 'A',
            recordedAt: '12:43 PM',
        },
        messages: [
            {
                id: 'm-205-1',
                sender: 'system',
                senderName: 'Alerta Clínica NEWS2',
                tag: 'alerta',
                text: 'Score NEWS2 = 8 (Alerta crítica). Disparadores: Hipoxemia SpO2 90%, Taquipnea 24 rpm, Taquicardia 114 lpm, Fiebre 38.2 °C.',
                timestamp: '12:43 PM',
            },
            {
                id: 'm-205-2',
                sender: 'caregiver',
                senderName: 'Sofía Pérez (Cuidadora)',
                text: 'Doctor, papá tiene mucha fatiga al hablar, la tos ahora tiene flema verdosa y el oxímetro bajó a 90%.',
                timestamp: '12:44 PM',
            },
        ],
        diagnoses: [
            {
                id: 'd-205-1',
                name: 'Exacerbación infecciosa de EPOC con hipoxemia',
                cie11Code: 'CA22',
                certainty: 'presuntivo',
                notes: 'Requiere valoración presencial inmediata, oxigenoterapia controlada y eventual traslado.',
                createdAt: '12:45 PM',
                author: 'Dr. Alejandro Vargas',
            },
        ],
        prescriptions: [],
        medicalHistory: [
            {
                id: 'h-205-1',
                date: '10 Sep 2026',
                type: 'Neumonología',
                summary:
                    'Espirometría FEV1 46%. Uso correcto de inhaladores; saturación basal 94% aire ambiente.',
                clinician: 'Dra. Laura Ortiz',
            },
        ],
    },
    {
        id: 'hc-206',
        code: 'DOM-206',
        stage: 'escalation',
        patientName: 'Beatriz Elena Morales',
        documentId: 'V-5.109.442',
        age: 76,
        gender: 'Femenino',
        bloodType: 'O-',
        address: 'Calle Los Laboratorios, Res. Los Cortijos, Torre B, 2A',
        parish: 'Sucre, Miranda',
        caregiverName: 'Andrés Morales (Hijo)',
        caregiverPhone: '+58 414-900-1123',
        assignedClinician: 'Dra. Elena Silva',
        chiefComplaint: 'Pico hipertensivo 182/104 mmHg con mareo leve',
        lastActivityLabel: 'Hace 9 min',
        unreadCount: 1,
        homeVisitDispatched: false,
        allergies: ['Amoxicilina'],
        chronicConditions: ['Hipertensión arterial', 'Hipotiroidismo'],
        surgicalHistory: ['Catarata bilateral (2021)'],
        dailyMedications: [
            'Valsartán 160 mg VO diario',
            'Levotiroxina 75 mcg VO en ayunas',
        ],
        vitals: {
            systolicBp: 182,
            diastolicBp: 104,
            heartRate: 98,
            respiratoryRate: 20,
            spo2: 96,
            temperature: 36.7,
            glycemia: 108,
            consciousness: 'A',
            recordedAt: '12:35 PM',
        },
        messages: [
            {
                id: 'm-206-1',
                sender: 'caregiver',
                senderName: 'Andrés Morales (Cuidador)',
                text: 'La tensión volvió a subir a 182/104 tras 20 minutos en reposo. Siente mareo leve al incorporarse.',
                timestamp: '12:35 PM',
            },
        ],
        diagnoses: [
            {
                id: 'd-206-1',
                name: 'Urgencia hipertensiva sin daño agudo evidente',
                cie11Code: 'BA00',
                certainty: 'presuntivo',
                notes: 'Monitorizar cada 30 min; descartar síntomas neurológicos o anginosos.',
                createdAt: '12:37 PM',
                author: 'Dra. Elena Silva',
            },
        ],
        prescriptions: [],
        medicalHistory: [
            {
                id: 'h-206-1',
                date: '04 Nov 2026',
                type: 'Medicina Interna',
                summary:
                    'TSH en rango (2.1 mUI/L). TA promedio 136/84 mmHg en consulta.',
                clinician: 'Dra. Elena Silva',
            },
        ],
    },
    {
        id: 'hc-207',
        code: 'DOM-207',
        stage: 'discharged',
        patientName: 'Valentina Martínez',
        documentId: 'V-15.234.567',
        age: 31,
        gender: 'Femenino',
        bloodType: 'AB+',
        address: 'Av. Río de Janeiro, Edif. Las Mercedes, Piso 4, Apto 4C',
        parish: 'Baruta, Miranda',
        caregiverName: 'Autónoma (Contacto: Luis Martínez)',
        caregiverPhone: '+58 412-881-5400',
        assignedClinician: 'Dra. Elena Silva',
        chiefComplaint: 'Faringoamigdalitis aguda viral con odinofagia resuelta',
        lastActivityLabel: 'Hace 38 min',
        unreadCount: 0,
        homeVisitDispatched: false,
        allergies: [],
        chronicConditions: ['Ninguna'],
        surgicalHistory: ['Ninguna'],
        dailyMedications: ['Ninguna'],
        vitals: {
            systolicBp: 116,
            diastolicBp: 74,
            heartRate: 76,
            respiratoryRate: 16,
            spo2: 99,
            temperature: 36.8,
            glycemia: 92,
            consciousness: 'A',
            recordedAt: '11:58 AM',
        },
        messages: [
            {
                id: 'm-207-1',
                sender: 'clinician',
                senderName: 'Dra. Elena Silva',
                tag: 'recipe',
                text: 'Récipe RX-2026-089 emitido (Entrega a domicilio): Acetaminofén 500 mg cada 8h x 3 días + hidratación oral.',
                timestamp: '12:04 PM',
            },
            {
                id: 'm-207-2',
                sender: 'patient',
                senderName: 'Valentina Martínez',
                text: 'Muchas gracias doctora, ya confirmaron el despacho de farmacia. Excelente atención.',
                timestamp: '12:07 PM',
            },
        ],
        diagnoses: [
            {
                id: 'd-207-1',
                name: 'Faringitis aguda viral no complicada',
                cie11Code: 'CA02',
                certainty: 'definitivo',
                notes: 'Sin exudado purulento ni adenopatías cervicales dolorosas. Manejo sintomático.',
                createdAt: '12:02 PM',
                author: 'Dra. Elena Silva',
            },
        ],
        prescriptions: [
            {
                id: 'rx-207-1',
                code: 'RX-2026-089',
                issuedAt: '12:04 PM',
                author: 'Dra. Elena Silva',
                deliveryMode: 'domicilio',
                deliveryAddress:
                    'Av. Río de Janeiro, Edif. Las Mercedes, Piso 4, Apto 4C',
                notes: 'Mantener hidratación tibia y reposo vocal. Reconsultar si persiste fiebre > 72h.',
                items: [
                    {
                        id: 'rxi-1',
                        drug: 'Acetaminofén 500 mg',
                        dosage: '1 tableta',
                        route: 'Vía oral',
                        frequency: 'Cada 8 horas',
                        duration: '3 días',
                        instructions: 'Tomar en caso de dolor o fiebre > 38 °C.',
                    },
                ],
            },
        ],
        medicalHistory: [
            {
                id: 'h-207-1',
                date: '11 Feb 2026',
                type: 'Medicina General',
                summary: 'Evaluación preventiva anual sin hallazgos patológicos.',
                clinician: 'Dra. Elena Silva',
            },
        ],
    },
];

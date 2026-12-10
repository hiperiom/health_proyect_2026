import type {
    EvolutionEpisode,
    EvolutionPatientBanner,
} from '@/types/patient_evolution';

export const EVOLUTION_PATIENT_BANNER: EvolutionPatientBanner = {
    fullName: 'Ana Rita Chacón de Aliano',
    documentId: 'V-15483323',
    age: 56,
    gender: 'Femenino',
    birthDate: '15/03/1968',
    bloodType: 'O+',
    lastVisit: '28/04/2024',
};

export const INITIAL_EVOLUTION_EPISODES: EvolutionEpisode[] = [
    {
        id: 1,
        title: 'Hospitalización por Apendicitis Aguda',
        type: 'hospitalization',
        dateStart: '2024-04-27',
        dateEnd: '2024-04-28',
        status: 'open',
        days: [
            {
                date: '2024-04-27',
                dayName: 'Sábado',
                entries: [
                    {
                        id: 101,
                        type: 'historia_inicial',
                        typeLabel: 'Historia Médica Inicial',
                        author: 'Dr. Carlos Ramírez',
                        role: 'doctor',
                        roleLabel: 'Médico General',
                        date: '27 Abr 2024',
                        time: '09:15 AM',
                        content: {
                            signosVitales: {
                                ta: '140/90',
                                fc: '82 lpm',
                                temp: '36.8 °C',
                                spo2: '96%',
                                peso: '78 kg',
                                talla: '1.65 m',
                            },
                            motivoConsulta:
                                'Paciente femenina de 56 años acude por dolor abdominal intermitente en fosa iliaca derecha de 3 días de evolución, asociado a náuseas.',
                            antecedentes:
                                'Hipertensión arterial diagnosticada hace 10 años en tratamiento con Losartán 50 mg. Diabetes mellitus tipo 2 diagnosticada hace 5 años. Antecedentes quirúrgicos: Colecistectomía laparoscópica (2018).',
                            enfermedadActual:
                                'Inicio súbito de dolor abdominal tipo cólico que irradia a región lumbar derecha. Escala visual análoga 7/10. No responde a analgésicos comunes. Presenta náuseas sin vómitos. Niega fiebre o escalofríos.',
                            examenFisico:
                                'Paciente consciente, orientada en tiempo, espacio y persona. Hemodinámicamente estable. Abdomen blando, depresible, doloroso a la palpación profunda en FID. Blumberg positivo. Ruidos hidroaéreos presentes. No se palpan masas.',
                            problemaIngreso:
                                'Dolor abdominal agudo / Sospecha de apendicitis aguda vs. cólico nefrítico.',
                        },
                    },
                    {
                        id: 102,
                        type: 'laboratorio',
                        typeLabel: 'Laboratorio',
                        author: 'Lab. Central',
                        role: 'doctor',
                        roleLabel: 'Tecnólogo Médico',
                        date: '27 Abr 2024',
                        time: '11:30 AM',
                        content: {
                            attachments: [
                                { name: 'Hemograma_Completo.pdf', size: '245 KB' },
                                { name: 'Quimica_Sanguinea.pdf', size: '180 KB' },
                                { name: 'Perfil_Inflamatorio.pdf', size: '120 KB' },
                            ],
                            summary:
                                'Leucocitos: 14,500/mm³ (elevado). Neutrófilos: 85%. Hemoglobina: 12.5 g/dL. Creatinina: 0.9 mg/dL. PCR: 45 mg/L. Sugerente de proceso inflamatorio/infeccioso agudo.',
                        },
                    },
                    {
                        id: 103,
                        type: 'imagenes',
                        typeLabel: 'Imágenes',
                        author: 'Dr. Luis Herrera',
                        role: 'doctor',
                        roleLabel: 'Radiólogo',
                        date: '27 Abr 2024',
                        time: '02:15 PM',
                        content: {
                            attachments: [
                                { name: 'USG_Abdominal.pdf', size: '1.2 MB' },
                                { name: 'Radiografia_Torax.pdf', size: '890 KB' },
                            ],
                            summary:
                                'Ecografía abdominal: Apéndice vermiforme aumentado de tamaño (9 mm), con líquido periapendicular libre. Compatible con apendicitis aguda. No se observan cálculos renales.',
                        },
                    },
                    {
                        id: 104,
                        type: 'evolucion',
                        typeLabel: 'Evolución Médica',
                        author: 'Dra. María Fernández',
                        role: 'doctor',
                        roleLabel: 'Cirujana General',
                        date: '27 Abr 2024',
                        time: '04:30 PM',
                        content: {
                            text: 'Paciente evaluada por cirugía. Confirmado diagnóstico de apendicitis aguda complicada. Se indica ayuno, hidratación IV, antibioticoterapia profiláctica y preparación para quirófano. Riesgo quirúrgico bajo (ASA II). Se obtiene consentimiento informado firmado.',
                        },
                    },
                ],
            },
            {
                date: '2024-04-28',
                dayName: 'Domingo',
                entries: [
                    {
                        id: 105,
                        type: 'evolucion',
                        typeLabel: 'Evolución Enfermería',
                        author: 'Lic. Pedro Gómez',
                        role: 'enfermeria',
                        roleLabel: 'Enfermería',
                        date: '28 Abr 2024',
                        time: '06:30 AM',
                        content: {
                            signosVitales: {
                                ta: '130/85',
                                fc: '78 lpm',
                                temp: '36.6 °C',
                                spo2: '97%',
                                peso: '78 kg',
                                talla: '1.65 m',
                            },
                            text: 'Paciente ingresa a piso con signos vitales estables. Se verifica ayuno. Vía periférica permeable en MSD. Se administra premedicación según indicación. Paciente refiere disminución del dolor abdominal (EVA 3/10). Lista para quirófano.',
                        },
                    },
                    {
                        id: 106,
                        type: 'plan',
                        typeLabel: 'Plan Quirúrgico',
                        author: 'Dra. María Fernández',
                        role: 'doctor',
                        roleLabel: 'Cirujana General',
                        date: '28 Abr 2024',
                        time: '07:00 AM',
                        content: {
                            text: '1. Ingreso a sala de cirugía para apendicectomía laparoscópica programada para hoy 09:00 AM.\n2. Continuar hidratación IV con SSN 0.9% a 80 cc/h.\n3. Cefazolina 2 g IV 30 min antes de cirugía.\n4. Ayuno absoluto hasta nuevo aviso.\n5. Control de signos vitales cada 4 horas.',
                        },
                    },
                    {
                        id: 107,
                        type: 'receta',
                        typeLabel: 'Récipe',
                        author: 'Dra. María Fernández',
                        role: 'doctor',
                        roleLabel: 'Cirujana General',
                        date: '28 Abr 2024',
                        time: '10:30 AM',
                        content: {
                            attachments: [
                                {
                                    name: 'Receta_PostOperatoria.pdf',
                                    size: '150 KB',
                                },
                            ],
                            summary:
                                'Post-apendicectomía laparoscópica sin complicaciones. Indicaciones: Diclofenaco 75 mg IM cada 12 h x 2 días, luego Paracetamol 500 mg VO cada 8 h por 5 días. Ciprofloxacino 500 mg VO cada 12 h x 5 días. Curación diaria con solución salina. Control en 7 días.',
                        },
                    },
                    {
                        id: 108,
                        type: 'evolucion',
                        typeLabel: 'Observación Post-Op',
                        author: 'Lic. María Torres',
                        role: 'enfermeria',
                        roleLabel: 'Enfermería',
                        date: '28 Abr 2024',
                        time: '02:00 PM',
                        content: {
                            text: 'Paciente regresa de recuperación con vendaje abdominal limpio y seco. Tolerando dieta líquida sin náuseas. Dolor controlado con analgesia. Se indica alta médica para mañana con controles ambulatorios.',
                        },
                    },
                ],
            },
        ],
    },
    {
        id: 2,
        title: 'Consulta Ambulatoria de Control',
        type: 'consultation',
        dateStart: '2024-03-15',
        dateEnd: '2024-03-15',
        status: 'closed',
        days: [
            {
                date: '2024-03-15',
                dayName: 'Viernes',
                entries: [
                    {
                        id: 201,
                        type: 'evolucion',
                        typeLabel: 'Nota de Consulta',
                        author: 'Dr. Carlos Ramírez',
                        role: 'doctor',
                        roleLabel: 'Médico General',
                        date: '15 Mar 2024',
                        time: '09:30 AM',
                        content: {
                            text: 'Paciente acude a control rutinario de hipertensión y diabetes. Signos vitales dentro de parámetros aceptables. Se ajusta dosis de Losartán a 100 mg. Se solicitan laboratorios de control para próxima cita en 3 meses. Paciente refiere buena adherencia al tratamiento.',
                        },
                    },
                ],
            },
        ],
    },
    {
        id: 3,
        title: 'Consulta por Dolor Lumbar',
        type: 'consultation',
        dateStart: '2024-01-10',
        dateEnd: '2024-01-10',
        status: 'closed',
        days: [
            {
                date: '2024-01-10',
                dayName: 'Miércoles',
                entries: [
                    {
                        id: 301,
                        type: 'evolucion',
                        typeLabel: 'Nota de Consulta',
                        author: 'Dr. Carlos Ramírez',
                        role: 'doctor',
                        roleLabel: 'Médico General',
                        date: '10 Ene 2024',
                        time: '09:45 AM',
                        content: {
                            text: 'Paciente refiere dolor lumbar de 2 semanas de evolución, de tipo mecánico. Examen físico: contractura paravertebral lumbar, sin signos de irritación radicular. Se indica terapia física, relajante muscular y control en 2 semanas.',
                        },
                    },
                ],
            },
        ],
    },
];

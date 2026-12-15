import type { DriveStep } from 'driver.js';
import type { AppointmentModalityValue } from '@/types/new_appointment';

export interface NewAppointmentTourStepNumbers {
    healthCenter: number | null;
    branch: number | null;
    specialty: number | null;
    doctor: number | null;
    date: number;
    reason: number;
}

export interface NewAppointmentTourContext {
    showHealthCenterStep: boolean;
    showBranchStep: boolean;
    showSpecialtyStep: boolean;
    showDoctorStep: boolean;
    hasPreassignedSummary?: boolean;
    stepNumbers: NewAppointmentTourStepNumbers;
    modality: AppointmentModalityValue;
    modalityLabel: string;
    hasDraftData: boolean;
    maxFileSizeMb?: number;
}

/**
 * Construye los pasos ordenados del recorrido guiado (driver.js)
 * explicando cada campo visible del formulario de nueva cita.
 */
export function buildNewAppointmentTourSteps(
    context: NewAppointmentTourContext,
): DriveStep[] {
    let modalityDescription = `Aquí ves el tipo de cita seleccionado (${context.modalityLabel}) y su modalidad de atención por orden de llegada.`;

    if (context.modality === 'video') {
        modalityDescription =
            'Aquí ves la modalidad elegida (Videollamada) bajo atención por orden de llegada. Antes de agendar, te recomendamos pulsar «Leer normas del servicio» para revisar los requisitos técnicos y de privacidad.';
    } else if (context.modality === 'laboratory') {
        modalityDescription =
            'Aquí ves la modalidad elegida (Entrega de Laboratorio) bajo atención por orden de llegada. Te recomendamos pulsar «Leer normas del servicio» para verificar requisitos de ayuno, orden médica y muestras.';
    }

    if (context.hasPreassignedSummary) {
        modalityDescription +=
            ' También resume los datos asignados automáticamente al existir una única opción disponible.';
    }

    const steps: DriveStep[] = [
        {
            popover: {
                title: '¿Cómo agendar tu nueva cita?',
                description:
                    'Este recorrido te explica paso a paso cada campo del formulario. Puedes avanzar con las flechas del teclado o presionar Escape para salir en cualquier momento.',
            },
        },
        {
            element: '#tour-modality-card',
            popover: {
                title: 'Tipo de cita seleccionado',
                description: modalityDescription,
                side: 'bottom',
                align: 'center',
            },
        },
    ];

    if (
        context.showHealthCenterStep &&
        context.stepNumbers.healthCenter !== null
    ) {
        steps.push({
            element: '#step-centro-salud',
            popover: {
                title: `${context.stepNumbers.healthCenter}. Centro de Salud`,
                description:
                    'Elige el centro de salud donde deseas recibir atención. Puedes desplazarte por las tarjetas o usar el buscador superior para filtrar por nombre.',
                side: 'bottom',
                align: 'center',
            },
        });
    }

    if (context.showBranchStep && context.stepNumbers.branch !== null) {
        steps.push({
            element: '#step-sucursal',
            popover: {
                title: `${context.stepNumbers.branch}. Sucursal`,
                description: context.showHealthCenterStep
                    ? 'Selecciona la sede o sucursal del centro de salud elegido. Si hay varias sedes, utiliza el campo de búsqueda para encontrarla más rápido.'
                    : 'Selecciona la sede o sucursal donde deseas asistir. Puedes usar el campo de búsqueda para filtrarla rápidamente.',
                side: 'bottom',
                align: 'center',
            },
        });
    }

    if (
        context.showSpecialtyStep &&
        context.stepNumbers.specialty !== null
    ) {
        steps.push({
            element: '#step-especialidad',
            popover: {
                title: `${context.stepNumbers.specialty}. Especialidad`,
                description:
                    'Escoge la especialidad médica que necesitas. Solo se muestran especialidades con médicos y agendas disponibles para esta sede y tipo de cita; también puedes filtrarlas por nombre.',
                side: 'bottom',
                align: 'center',
            },
        });
    }

    if (context.showDoctorStep && context.stepNumbers.doctor !== null) {
        steps.push({
            element: '#step-medico',
            popover: {
                title: `${context.stepNumbers.doctor}. Médico`,
                description:
                    'Selecciona al profesional de tu preferencia entre los médicos disponibles para la especialidad elegida. Cada tarjeta muestra su calificación de pacientes y cuentas con un buscador por nombre.',
                side: 'top',
                align: 'center',
            },
        });
    }

    steps.push(
        {
            element: '#step-horario',
            popover: {
                title: `${context.stepNumbers.date}. Fecha de la Cita`,
                description:
                    'Al elegir un médico se cargará su calendario de disponibilidad. Navega entre meses y haz clic en un día con cupos disponibles para reservar tu turno por orden de llegada.',
                side: 'top',
                align: 'center',
            },
        },
        {
            element: '#step-motivo',
            popover: {
                title: `${context.stepNumbers.reason}. Motivo de Consulta`,
                description:
                    'Indica el motivo de tu cita haciendo clic en una de las sugerencias frecuentes de la especialidad o escribiendo tu propio motivo (mínimo 3 caracteres) con ayuda del autocompletado.',
                side: 'top',
                align: 'center',
            },
        },
        {
            element: '#step-documentos',
            popover: {
                title: 'Informes o Documentos PDF (Opcional)',
                description:
                    `Si lo deseas, adjunta hasta 3 informes en formato PDF (máximo ${context.maxFileSizeMb ?? 5} MB cada uno) indicando su descripción y fecha. Luego podrás consultarlos en Mis documentos desde el Dashboard de Pacientes.`,
                side: 'top',
                align: 'center',
            },
        },
    );

    if (context.hasDraftData) {
        steps.push({
            element: '#tour-reset-btn',
            popover: {
                title: 'Limpiar formulario',
                description:
                    'Si deseas comenzar desde cero en cualquier momento, este botón reinicia todas las selecciones realizadas en el formulario.',
                side: 'bottom',
                align: 'end',
            },
        });
    }

    steps.push({
        element: '#tour-confirm-btn',
        popover: {
            title: 'Confirmar Cita',
            description:
                'Cuando completes todos los pasos obligatorios este botón se habilitará. Al pulsarlo verás un resumen completo para revisar y confirmar definitivamente tu cita.',
            side: 'top',
            align: 'center',
        },
    });

    return steps;
}

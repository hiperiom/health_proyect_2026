import type { DriveStep } from 'driver.js';

export interface PatientDashboardTourContext {
    isDesktop: boolean;
    hasActiveAppointments: boolean;
    completedCount: number;
    hasPromotions: boolean;
    promotionsEnabled?: boolean;
    hasManagedRelatives: boolean;
    hasClinicalTimeline?: boolean;
    documentsCount: number;
    relativesCount: number;
}

/**
 * Construye los pasos ordenados del recorrido guiado (driver.js)
 * explicando las secciones principales del Dashboard de Pacientes (/patient-dashboard).
 */
export function buildPatientDashboardTourSteps(
    context: PatientDashboardTourContext,
): DriveStep[] {
    const showPromotions = context.promotionsEnabled !== false;
    const bookingExtra = context.hasManagedRelatives
        ? ' Al pulsar cualquiera de ellas podrás elegir si la cita es para ti o para un familiar bajo tu gestión.'
        : '';

    const introDescription = showPromotions
        ? 'Desde aquí puedes agendar nuevas citas, hacer seguimiento a tus consultas activas o finalizadas, gestionar a tus familiares, consultar tus informes PDF y revisar promociones vigentes. Usa las flechas del teclado para avanzar o Escape para salir.'
        : 'Desde aquí puedes agendar nuevas citas, hacer seguimiento a tus consultas activas o finalizadas, gestionar a tus familiares y consultar tus informes PDF. Usa las flechas del teclado para avanzar o Escape para salir.';

    const steps: DriveStep[] = [
        {
            popover: {
                title: '¿Cómo funciona tu Dashboard de Paciente?',
                description: introDescription,
            },
        },
        {
            element: '#tour-patient-booking-banner',
            popover: {
                title: 'Agendar Nueva Cita',
                description: `Elige rápidamente entre consulta Presencial, Videoconsulta o Laboratorio para iniciar tu reserva en pocos pasos.${bookingExtra}`,
                side: 'bottom',
                align: 'center',
            },
        },
        {
            element: '#tour-patient-appointments',
            popover: {
                title: 'Tus Citas Activas',
                description: context.hasActiveAppointments
                    ? 'Consulta tu número de turno por orden de llegada, dirección o enlace de videollamada, indicaciones previas y opciones para reprogramar o cancelar cada cita.'
                    : 'Cuando agendes una cita aparecerá aquí con tu turno, ubicación o enlace de videollamada, indicaciones y acciones de gestión.',
                side: 'top',
                align: 'center',
            },
        },
    ];

    if (context.completedCount > 0) {
        steps.push({
            element: '#patient-completed-consultations-btn',
            popover: {
                title: 'Consultas Finalizadas',
                description:
                    'Alterna a esta vista para revisar tu historial de atenciones completadas y calificar la atención médica o de laboratorio recibida.',
                side: 'bottom',
                align: 'end',
            },
        });
    }

    if (context.isDesktop) {
        if (context.hasClinicalTimeline !== false) {
            steps.push({
                element: '#patient-clinical-timeline-link-btn',
                popover: {
                    title: 'Mi Historia Clínica',
                    description:
                        'Consulta la línea de tiempo completa de tu historia clínica, incluyendo consultas, signos vitales, diagnósticos, recetas y estudios.',
                    side: 'right',
                    align: 'start',
                },
            });
        }

        steps.push(
            {
                element: '#patient-medical-history-link-btn',
                popover: {
                    title: 'Mis Antecedentes',
                    description:
                        'Registra y actualiza tus alergias, enfermedades crónicas, cirugías, hospitalizaciones y medicamentos habituales.',
                    side: 'right',
                    align: 'start',
                },
            },
            {
                element: '#patient-documents-link-btn',
                popover: {
                    title: 'Mis documentos',
                    description: `Accede a tu bóveda privada de informes en PDF (${context.documentsCount} actualmente) para subir, previsualizar, descargar y reutilizar estudios en nuevas citas.`,
                    side: 'right',
                    align: 'start',
                },
            },
            {
                element: '#patient-relatives-link-btn',
                popover: {
                    title: 'Familiares',
                    description: `Registra y gestiona a tu padre, madre e hijos (${context.relativesCount} actualmente), visualiza tu árbol genealógico y agenda citas para tus dependientes.`,
                    side: 'right',
                    align: 'start',
                },
            },
        );

        if (showPromotions) {
            steps.push({
                element: '#tour-patient-promotions',
                popover: {
                    title: 'Promociones y Destacados',
                    description: context.hasPromotions
                        ? 'Revisa las campañas y descuentos vigentes. Pulsa cualquier promoción para ver sus detalles, condiciones o agendarla.'
                        : 'Cuando existan campañas o descuentos vigentes aparecerán destacados en esta columna.',
                    side: 'left',
                    align: 'start',
                },
            });
        }
    } else {
        steps.push({
            element: '.patient-mobile-bottom-nav',
            popover: {
                title: 'Accesos rápidos',
                description: showPromotions
                    ? 'Usa esta barra inferior para moverte rápidamente entre Inicio, Familiares, Documentos, Promociones y el Menú completo.'
                    : 'Usa esta barra inferior para moverte rápidamente entre Inicio, Familiares, Documentos y el Menú completo.',
                side: 'top',
                align: 'center',
            },
        });
    }

    return steps;
}

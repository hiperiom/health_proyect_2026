import type { DriveStep } from 'driver.js';

export interface PatientDocumentsTourContext {
    hasDocuments: boolean;
    totalDocuments: number;
    maxFileSizeMb: number;
    quotaMb: number | null;
    hasActiveFilters: boolean;
}

/**
 * Construye los pasos ordenados del recorrido guiado (driver.js)
 * explicando el funcionamiento completo de Mis Documentos (/patient-dashboard/documents).
 */
export function buildPatientDocumentsTourSteps(
    context: PatientDocumentsTourContext,
): DriveStep[] {
    const quotaDetail = context.quotaMb
        ? `Tu espacio privado tiene una cuota máxima de ${context.quotaMb} MB.`
        : 'Aquí ves el espacio total ocupado por tus archivos privados.';

    const steps: DriveStep[] = [
        {
            popover: {
                title: '¿Cómo funciona Mis Documentos?',
                description:
                    'Esta es tu bóveda privada de informes médicos en PDF. Aquí puedes subir, organizar, previsualizar, descargar y reutilizar tus estudios en futuras citas. Puedes avanzar con las flechas del teclado o presionar Escape para salir.',
            },
        },
        {
            element: '#patient-docs-upload-btn',
            popover: {
                title: 'Subir informe PDF',
                description: `Pulsa este botón para cargar un nuevo informe en formato PDF (hasta ${context.maxFileSizeMb} MB), indicando una descripción clara y la fecha de emisión. Luego podrás reutilizarlo al agendar nuevas citas sin volver a subirlo.`,
                side: 'bottom',
                align: 'end',
            },
        },
        {
            element: '#tour-docs-stats',
            popover: {
                title: 'Resumen de tus documentos',
                description:
                    'Consulta el total de informes guardados y cuántos provienen de citas agendadas frente a los que subiste directamente desde este módulo.',
                side: 'bottom',
                align: 'center',
            },
        },
        {
            element: '#tour-docs-quota',
            popover: {
                title: 'Cuota de almacenamiento privado',
                description: `${quotaDetail} Si necesitas liberar espacio, elimina los informes que ya no requieras conservar.`,
                side: 'bottom',
                align: 'end',
            },
        },
        {
            element: '#patient-docs-search',
            popover: {
                title: 'Búsqueda rápida',
                description:
                    'Escribe una palabra clave para encontrar documentos al instante por descripción, nombre de archivo, médico o código de cita.',
                side: 'bottom',
                align: 'start',
            },
        },
        {
            element: '#patient-docs-filters-btn',
            popover: {
                title: 'Filtros y ordenamiento',
                description:
                    'Abre este menú con ícono de filtro para filtrar por origen (Todos los orígenes, Adjuntos en citas o Carga directa) y ordenar tus informes por fecha de subida o fecha de emisión.',
                side: 'bottom',
                align: 'end',
            },
        },
        {
            element: '#tour-docs-list',
            popover: {
                title: 'Bandeja de informes PDF',
                description: context.hasDocuments
                    ? 'Cada tarjeta muestra el origen del documento (cita asociada o carga directa), tamaño del archivo, fecha del informe y la especialidad o médico vinculado.'
                    : 'Cuando subas un informe aquí o adjuntes documentos al agendar una cita, aparecerán organizados en esta bandeja por fecha.',
                side: 'top',
                align: 'center',
            },
        },
    ];

    if (context.hasDocuments) {
        steps.push({
            element: '#tour-docs-first-card-actions',
            popover: {
                title: 'Acciones sobre cada documento',
                description:
                    'Desde cada tarjeta puedes pulsar Ver (vista previa PDF e inspector de datos), Descargar (copia privada segura), Editar (cambiar descripción o fecha) o Eliminar (borrado permanente que libera cuota).',
                side: 'top',
                align: 'center',
            },
        });
    }

    return steps;
}

export interface PatientDocumentUploadTourContext {
    maxFileSizeMb: number;
    quotaMb: number | null;
    hasSelectedFile: boolean;
}

/**
 * Construye los pasos ordenados del recorrido guiado (driver.js)
 * explicando cada campo del formulario para subir un informe médico PDF.
 */
export function buildPatientDocumentUploadTourSteps(
    context: PatientDocumentUploadTourContext,
): DriveStep[] {
    const quotaNote = context.quotaMb
        ? ` Además, el archivo debe caber dentro de tu cuota privada de ${context.quotaMb} MB.`
        : '';
    const selectedNote = context.hasSelectedFile
        ? ' Ya tienes un archivo seleccionado listo para guardarse junto con los demás datos.'
        : '';

    return [
        {
            popover: {
                title: '¿Cómo subir un informe médico?',
                description:
                    'Este recorrido te explica qué completar en cada campo para guardar un informe PDF en tu bóveda privada. Puedes avanzar con las flechas del teclado o presionar Escape para salir sin cerrar el formulario.',
            },
        },
        {
            element: '#tour-upload-doc-file',
            popover: {
                title: '1. Archivo PDF',
                description: `Selecciona un archivo únicamente en formato PDF de hasta ${context.maxFileSizeMb} MB.${quotaNote}${selectedNote}`,
                side: 'left',
                align: 'start',
            },
        },
        {
            element: '#tour-upload-doc-description',
            popover: {
                title: '2. Descripción del informe',
                description:
                    'Escribe un título claro de entre 3 y 255 caracteres (por ejemplo, «Perfil lipídico» o «Resonancia cerebral») para encontrarlo fácilmente y reutilizarlo al agendar tus citas.',
                side: 'left',
                align: 'start',
            },
        },
        {
            element: '#tour-upload-doc-date',
            popover: {
                title: '3. Fecha del informe',
                description:
                    'Indica la fecha de emisión del estudio. No puede ser una fecha futura y se utiliza para ordenar cronológicamente tus informes médicos.',
                side: 'left',
                align: 'start',
            },
        },
        {
            element: '#tour-upload-doc-footer',
            popover: {
                title: 'Guardar informe',
                description:
                    'Cuando completes los 3 campos obligatorios (*), pulsa «Guardar informe» para almacenarlo de forma privada en tu cuenta, o «Cancelar» para cerrar sin guardar.',
                side: 'top',
                align: 'center',
            },
        },
    ];
}

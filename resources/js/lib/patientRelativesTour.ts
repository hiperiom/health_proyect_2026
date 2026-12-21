import type { DriveStep } from 'driver.js';

export interface PatientRelativesTourContext {
    hasRelatives: boolean;
    totalRelatives: number;
    parentsCount: number;
    childrenCount: number;
    hasActiveFilter: boolean;
}

/**
 * Construye los pasos ordenados del recorrido guiado (driver.js)
 * explicando el funcionamiento completo de Mis Familiares (/patient-dashboard/relatives).
 */
export function buildPatientRelativesTourSteps(
    context: PatientRelativesTourContext,
): DriveStep[] {
    const steps: DriveStep[] = [
        {
            popover: {
                title: '¿Cómo funciona Mis Familiares?',
                description:
                    'Desde aquí puedes registrar y gestionar a tu padre, madre e hijos, activar la gestión delegada de citas cuando corresponda y consultar tu árbol genealógico. Puedes avanzar con las flechas del teclado o presionar Escape para salir.',
            },
        },
        {
            element: '#open-register-relative-btn',
            popover: {
                title: 'Registrar familiar',
                description:
                    'Pulsa este botón para añadir a tu padre, madre o hijos. Los menores de edad quedan vinculados automáticamente bajo tu gestión y los adultos reciben una contraseña temporal para su primer ingreso.',
                side: 'bottom',
                align: 'end',
            },
        },
        {
            element: '#go-to-family-tree-btn',
            popover: {
                title: 'Ver árbol genealógico',
                description:
                    'Abre la vista visual de tu grupo familiar organizado por generaciones: padres, titular e hijos.',
                side: 'bottom',
                align: 'center',
            },
        },
        {
            element: '#tour-relatives-kpis',
            popover: {
                title: 'Resumen del grupo familiar',
                description: `Aquí ves el total de familiares vinculados (${context.totalRelatives}), cuántos padres has registrado (${context.parentsCount} de 2) y el total de hijos (${context.childrenCount}).`,
                side: 'bottom',
                align: 'center',
            },
        },
        {
            element: '#tour-relatives-filters',
            popover: {
                title: 'Filtrar y buscar familiares',
                description:
                    'Usa los botones rápidos por parentesco (Todos, Padre, Madre, Hijos) o el buscador por nombre, cédula o correo electrónico.',
                side: 'bottom',
                align: 'center',
            },
        },
        {
            element: '#tour-relatives-list',
            popover: {
                title: 'Listado de familiares',
                description: context.hasRelatives
                    ? 'Cada tarjeta muestra parentesco, estado de gestión (menor tutelado o delegación activa), documento de identidad, edad, contacto y ubicación.'
                    : 'Cuando registres a tus familiares aparecerán aquí como tarjetas con sus datos principales y acciones de gestión.',
                side: 'top',
                align: 'center',
            },
        },
    ];

    if (context.hasRelatives) {
        steps.push({
            element: '#tour-relatives-first-card-actions',
            popover: {
                title: 'Gestión delegada y desvinculación',
                description:
                    'En familiares adultos puedes activar o revocar la gestión delegada de citas médicas. El botón Desvincular separa al familiar de tu grupo sin eliminar su cuenta ni su historial clínico.',
                side: 'top',
                align: 'center',
            },
        });
    }

    return steps;
}

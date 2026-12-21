import type { DriveStep } from 'driver.js';

export interface PatientFamilyTreeTourContext {
    totalRelatives: number;
    hasFather: boolean;
    hasMother: boolean;
    childrenCount: number;
}

/**
 * Construye los pasos ordenados del recorrido guiado (driver.js)
 * explicando el funcionamiento completo del Árbol Genealógico Familiar.
 */
export function buildPatientFamilyTreeTourSteps(
    context: PatientFamilyTreeTourContext,
): DriveStep[] {
    const relativesCountLabel =
        context.totalRelatives === 1
            ? '1 familiar registrado'
            : `${context.totalRelatives} familiares registrados`;

    let parentsDescription =
        'Aquí aparecerán tu padre y tu madre. Haz clic en «Registrar Padre» o «Registrar Madre» para abrir el formulario con el parentesco ya seleccionado.';

    if (context.hasFather && context.hasMother) {
        parentsDescription =
            'Muestra las fichas de tu padre y tu madre vinculados con sus datos de identificación y edad.';
    } else if (context.hasFather || context.hasMother) {
        parentsDescription =
            'Muestra al progenitor ya registrado junto con el espacio pendiente para vincular al otro progenitor con el parentesco preseleccionado.';
    }

    const childrenDescription =
        context.childrenCount > 0
            ? `Muestra ${context.childrenCount === 1 ? '1 hijo registrado' : `${context.childrenCount} hijos registrados`} junto con la tarjeta «Agregar hijo / hija» para registrar descendientes adicionales.`
            : 'Aquí aparecerán tus hijos registrados. Haz clic en «Agregar hijo / hija» para abrir el formulario con «Hijo» preseleccionado (si es menor de 18 años se creará automáticamente una cuenta tutelada).';

    return [
        {
            popover: {
                title: '¿Cómo funciona el Árbol Genealógico?',
                description:
                    'Esta vista organiza visualmente a tu núcleo familiar en 3 generaciones: progenitores, titular y descendientes. También puedes registrar familiares directamente desde los espacios pendientes. Puedes avanzar con las flechas del teclado o presionar Escape para salir.',
            },
        },
        {
            element: '#tree-register-relative-btn',
            popover: {
                title: 'Registrar familiar',
                description:
                    'Pulsa este botón para abrir el formulario de registro y añadir a tu padre, madre o hijos. Al guardarlo, se ubicará automáticamente en la generación correspondiente del árbol.',
                side: 'bottom',
                align: 'end',
            },
        },
        {
            element: '#tree-manage-list-btn',
            popover: {
                title: 'Gestionar lista de familiares',
                description: `Actualmente tienes ${relativesCountLabel}. Pulsa este botón para volver a Mis Familiares y buscar, filtrar por parentesco, gestionar citas delegadas o desvincular familiares.`,
                side: 'bottom',
                align: 'center',
            },
        },
        {
            element: '#tour-family-tree-parents',
            popover: {
                title: 'Generación I · Progenitores',
                description: parentsDescription,
                side: 'bottom',
                align: 'center',
            },
        },
        {
            element: '#tour-family-tree-self',
            popover: {
                title: 'Generación II · Titular de la cuenta',
                description:
                    'Es el nodo central del árbol con tus datos principales como titular (documento, edad y teléfono). Desde aquí se conectan tus progenitores arriba y tus descendientes abajo.',
                side: 'top',
                align: 'center',
            },
        },
        {
            element: '#tour-family-tree-children',
            popover: {
                title: 'Generación III · Descendientes',
                description: childrenDescription,
                side: 'top',
                align: 'center',
            },
        },
    ];
}

import type { DriveStep } from 'driver.js';
import type { FamilyRelationshipValue } from '@/types/patient_relatives';

export interface RelativeFormTourContext {
    relationshipType: FamilyRelationshipValue;
    isMinorChild: boolean;
    calculatedAge: number | null;
    hasFather: boolean;
    hasMother: boolean;
    enableDelegation: boolean;
    hasTitularPhone: boolean;
    canSubmit: boolean;
}

/**
 * Construye los pasos ordenados del recorrido guiado (driver.js)
 * explicando cada sección del formulario de registro de familiar.
 */
export function buildRelativeFormTourSteps(
    context: RelativeFormTourContext,
): DriveStep[] {
    const takenParents: string[] = [];

    if (context.hasFather) {
        takenParents.push('Padre');
    }

    if (context.hasMother) {
        takenParents.push('Madre');
    }

    const parentsStatusNote =
        takenParents.length > 0
            ? ` Actualmente ya tienes registrado: ${takenParents.join(' y ')}, por lo que aparece deshabilitado.`
            : '';

    const identityDescription =
        'Ingresa nombres, apellidos, nacionalidad, cédula/documento (solo dígitos), fecha de nacimiento y género. La fecha de nacimiento ajusta el formulario automáticamente: si el parentesco es Hijo y tiene menos de 18 años, la cédula y el correo pasan a ser opcionales y la cuenta queda tutelada; para adultos la cédula es obligatoria y única.';

    const steps: DriveStep[] = [
        {
            popover: {
                title: '¿Cómo llenar el registro de familiar?',
                description:
                    'Este recorrido te guía paso a paso para completar la ficha de tu familiar según su parentesco y edad. Puedes avanzar con las flechas del teclado o presionar Escape para salir sin cerrar el formulario.',
            },
        },
        {
            element: '#tour-relative-relationship',
            popover: {
                title: '1. Selecciona el parentesco',
                description: `Elige Padre, Madre o Hijo. Solo puedes registrar un Padre y una Madre (los ya registrados aparecen marcados como «Registrado» y deshabilitados), mientras que puedes registrar varios Hijos. Al elegir Padre o Madre se preselecciona automáticamente el género correspondiente.${parentsStatusNote}`,
                side: 'left',
                align: 'start',
            },
        },
        {
            element: '#tour-relative-identity',
            popover: {
                title: '2. Datos de identificación',
                description: identityDescription,
                side: 'left',
                align: 'start',
            },
        },
    ];

    if (context.isMinorChild) {
        const ageLabel =
            context.calculatedAge !== null
                ? `${context.calculatedAge} años`
                : 'menor de 18 años';

        steps.push({
            element: '#tour-relative-minor-notice',
            popover: {
                title: 'Cuenta tutelada para menor de edad',
                description: `Al detectarse un hijo menor de edad (${ageLabel}), la cédula y el correo electrónico son opcionales y el teléfono puede heredarse del representante. Sus citas se gestionarán directamente desde tu cuenta sin credenciales de acceso independientes hasta su mayoría de edad.`,
                side: 'left',
                align: 'start',
            },
        });
    }

    const contactDescription = context.isMinorChild
        ? context.hasTitularPhone
            ? 'Para un hijo menor, el correo electrónico es opcional, el teléfono móvil es opcional y se hereda automáticamente del titular si lo dejas vacío, y el teléfono fijo siempre es opcional.'
            : 'Para un hijo menor, el correo electrónico es opcional, el teléfono móvil puede heredarse del representante si lo dejas vacío y el teléfono fijo siempre es opcional.'
        : 'Indica un correo electrónico único (allí se enviarán sus credenciales temporales de acceso) y un teléfono móvil obligatorio. El teléfono fijo es opcional.';

    steps.push(
        {
            element: '#tour-relative-contact',
            popover: {
                title: '3. Acceso y contacto',
                description: contactDescription,
                side: 'left',
                align: 'start',
            },
        },
        {
            element: '#tour-relative-address',
            popover: {
                title: '4. Dirección residencial (opcional)',
                description:
                    'Selecciona el Estado y luego el Municipio (se habilita al elegir un estado), y agrega una dirección detallada si lo deseas. Estos campos son opcionales: si se dejan vacíos, el sistema hereda automáticamente la dirección registrada del titular.',
                side: 'left',
                align: 'start',
            },
        },
    );

    if (!context.isMinorChild) {
        const delegationDescription = context.enableDelegation
            ? 'La gestión delegada está activa para este familiar adulto, por lo que podrás solicitar y administrar citas en su nombre completando el motivo y la declaración jurada.'
            : 'Activa este interruptor si tu familiar adulto es persona mayor o presenta alguna limitación o incapacidad para autogestionar sus citas. Requerirá indicar el motivo, aceptar la declaración jurada y, de forma opcional, adjuntar un documento de respaldo (PDF, JPG o PNG, máx. 5 MB).';

        steps.push({
            element: '#tour-relative-delegation',
            popover: {
                title: '5. Gestión delegada de citas (opcional)',
                description: delegationDescription,
                side: 'left',
                align: 'start',
            },
        });

        if (context.enableDelegation) {
            steps.push({
                element: '#tour-relative-delegation-fields',
                popover: {
                    title: 'Requisitos de la gestión delegada',
                    description:
                        'Selecciona el motivo obligatorio de la delegación, añade observaciones opcionales si lo consideras necesario, adjunta opcionalmente un documento de respaldo (PDF, JPG o PNG, máx. 5 MB) y marca la declaración jurada obligatoria.',
                    side: 'left',
                    align: 'start',
                },
            });
        }
    }

    let footerOutcomeDescription =
        'Se creará una cuenta de Paciente con una contraseña temporal segura para el acceso de tu familiar.';

    if (context.isMinorChild) {
        footerOutcomeDescription =
            'El menor quedará registrado con cuenta tutelada de Paciente vinculada a tu grupo familiar.';
    } else if (context.enableDelegation) {
        footerOutcomeDescription =
            'Se creará la cuenta de Paciente con contraseña temporal y quedará activa la gestión delegada de sus citas.';
    }

    const footerLead = context.canSubmit
        ? 'Ya completaste los campos obligatorios y el botón «Guardar familiar» está listo para enviar.'
        : 'El botón «Guardar familiar» se habilitará en cuanto completes todos los campos obligatorios.';

    steps.push({
        element: '#tour-relative-form-footer',
        popover: {
            title: 'Guardar familiar',
            description: `${footerLead} ${footerOutcomeDescription}`,
            side: 'top',
            align: 'center',
        },
    });

    return steps;
}

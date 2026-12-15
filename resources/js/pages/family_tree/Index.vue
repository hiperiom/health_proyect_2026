<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Download, Filter, Link2, Minus, Plus, UsersRound } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import { dashboard } from '@/routes';
import { index as familyTreeIndex } from '@/routes/arbol-familiar';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Árbol Familiar', href: familyTreeIndex().url },
        ],
    }),
});

type FamilyMember = {
    name: string;
    relationship: string;
    status: string;
    initials: string;
    highlighted?: boolean;
};

const generations: FamilyMember[][] = [
    [
        {
            name: 'Carlos Mendoza',
            relationship: 'Padre / Titular',
            status: 'Cuenta vinculada',
            initials: 'CM',
        },
        {
            name: 'Elena Rostova de Mendoza',
            relationship: 'Madre',
            status: 'Cuenta vinculada',
            initials: 'ER',
        },
    ],
    [
        {
            name: 'Dr. Lucas Mendoza',
            relationship: 'Tú (Titular principal)',
            status: 'Superusuario / Administrador',
            initials: 'LM',
            highlighted: true,
        },
        {
            name: 'Sofía Martínez',
            relationship: 'Cónyuge',
            status: 'Cuenta vinculada',
            initials: 'SM',
        },
        {
            name: 'Mariana Mendoza',
            relationship: 'Hermana',
            status: 'Cuenta vinculada',
            initials: 'MM',
        },
    ],
    [
        {
            name: 'Mateo Mendoza Martínez',
            relationship: 'Hijo (menor de edad)',
            status: 'Tutoría activa',
            initials: 'MM',
        },
        {
            name: 'Valentina Mendoza Martínez',
            relationship: 'Hija (menor de edad)',
            status: 'Tutoría activa',
            initials: 'VM',
        },
        {
            name: 'Camila Mendoza Martínez',
            relationship: 'Hija',
            status: 'Cuenta vinculada',
            initials: 'CM',
        },
    ],
];

const recentLinks = [
    {
        name: 'Mateo Mendoza Martínez',
        initials: 'MM',
        relationship: 'Hijo (menor)',
        access: 'Acceso total - Tutor',
        state: 'Última actividad: Hoy, 09:15 AM',
    },
    {
        name: 'Elena Rostova',
        initials: 'ER',
        relationship: 'Madre',
        access: 'Acceso a citas y recetas',
        state: 'Estado: Autorización firmada',
    },
    {
        name: 'Carlos Mendoza',
        initials: 'CM',
        relationship: 'Padre',
        access: 'Lectura de historial',
        state: 'Estado: Pendiente de confirmación',
    },
];
</script>

<template>
    <div
        class="mx-auto flex w-full max-w-7xl flex-col gap-6 px-4 py-6 sm:px-6 lg:py-8"
    >
        <Head title="Árbol Familiar" />
        <Heading
            variant="page"
            title="Árbol Familiar y Cuentas Vinculadas"
            description="Visualiza las relaciones de tu grupo familiar y gestiona los accesos y cuentas vinculadas."
        />

        <div
            role="note"
            class="rounded-lg border border-primary/25 bg-primary/5 px-4 py-3 text-sm text-foreground"
        >
            <strong>Vista previa:</strong> las personas, relaciones y permisos
            mostrados son ejemplos. La gestión de cuentas aún no está
            disponible.
        </div>

        <section
            aria-labelledby="family-tree-title"
            class="overflow-hidden rounded-xl border border-border bg-card shadow-2xs"
        >
            <div
                class="flex flex-wrap items-center justify-between gap-3 border-b border-border px-4 py-3 sm:px-5"
            >
                <h2
                    id="family-tree-title"
                    class="flex items-center gap-2 text-sm font-semibold text-foreground"
                >
                    <UsersRound
                        class="size-4 text-primary"
                        aria-hidden="true"
                    />
                    Árbol familiar de ejemplo
                </h2>
                <div
                    class="flex flex-wrap items-center gap-2"
                    aria-label="Herramientas no disponibles en la vista previa"
                >
                    <button
                        type="button"
                        disabled
                        aria-label="Reducir zoom (no disponible)"
                        class="rounded-md border border-border p-2 text-muted-foreground opacity-50"
                    >
                        <Minus class="size-4" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        disabled
                        aria-label="Aumentar zoom (no disponible)"
                        class="rounded-md border border-border p-2 text-muted-foreground opacity-50"
                    >
                        <Plus class="size-4" aria-hidden="true" />
                    </button>
                    <button
                        type="button"
                        disabled
                        class="inline-flex items-center gap-1.5 rounded-md border border-border px-3 py-2 text-xs text-muted-foreground opacity-50"
                    >
                        <Filter class="size-4" aria-hidden="true" /> Filtrar
                        relaciones
                    </button>
                    <button
                        type="button"
                        disabled
                        class="inline-flex items-center gap-1.5 rounded-md border border-border px-3 py-2 text-xs text-muted-foreground opacity-50"
                    >
                        <Download class="size-4" aria-hidden="true" /> Exportar
                        árbol
                    </button>
                </div>
            </div>

            <div class="overflow-x-auto px-4 py-8">
                <div
                    class="relative mx-auto flex w-[704px] flex-col items-center gap-6"
                >
                    <svg
                        viewBox="0 0 704 384"
                        class="pointer-events-none absolute inset-0 h-full w-full text-primary/40"
                        fill="none"
                        stroke="currentColor"
                        stroke-width="2"
                        aria-hidden="true"
                    >
                        <path
                            d="M232 56H472M352 56V124H112V136M352 124H592V136M112 192H352M232 192V260H112V272M232 260H592V272M352 260V272"
                        />
                    </svg>
                    <template
                        v-for="(generation, index) in generations"
                        :key="index"
                    >
                        <div class="relative flex justify-center gap-4">
                            <article
                                v-for="member in generation"
                                :key="member.name"
                                class="flex h-28 w-56 items-start gap-3 rounded-lg border bg-background px-3 py-3 shadow-2xs"
                                :class="
                                    member.highlighted
                                        ? 'border-primary bg-primary/5'
                                        : 'border-border'
                                "
                            >
                                <span
                                    class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
                                >
                                    {{ member.initials }}
                                </span>
                                <div class="min-w-0">
                                    <h3
                                        class="text-xs leading-4 font-semibold text-foreground"
                                    >
                                        {{ member.name }}
                                    </h3>
                                    <p
                                        class="mt-1 text-xs text-muted-foreground"
                                    >
                                        {{ member.relationship }}
                                    </p>
                                    <span
                                        class="mt-2 inline-flex items-center gap-1 rounded-full bg-primary/10 px-2 py-1 text-[10px] leading-3 font-medium text-primary"
                                    >
                                        <Link2
                                            class="size-3 shrink-0"
                                            aria-hidden="true"
                                        />
                                        {{ member.status }}
                                    </span>
                                </div>
                            </article>
                        </div>
                    </template>
                </div>
            </div>
            <p
                class="border-t border-border px-4 py-3 text-xs text-muted-foreground sm:px-5"
            >
                Desplázate horizontalmente para ver el árbol completo en
                pantallas pequeñas.
            </p>
        </section>

        <section aria-labelledby="recent-links-title" class="space-y-4 pb-6">
            <div>
                <h2
                    id="recent-links-title"
                    class="text-lg font-semibold tracking-tight text-foreground"
                >
                    Vínculos Recientes y Permisos
                </h2>
                <p class="mt-1 text-sm text-muted-foreground">
                    Ejemplos de relaciones y niveles de acceso.
                </p>
            </div>
            <div class="grid gap-4 md:grid-cols-3">
                <article
                    v-for="link in recentLinks"
                    :key="link.name"
                    class="rounded-xl border border-border bg-card p-4 shadow-2xs"
                >
                    <div class="flex items-center gap-3">
                        <span
                            class="flex size-10 shrink-0 items-center justify-center rounded-full bg-primary/10 text-xs font-semibold text-primary"
                            >{{ link.initials }}</span
                        >
                        <div>
                            <h3 class="text-sm font-semibold text-foreground">
                                {{ link.name }}
                            </h3>
                            <p class="text-xs text-muted-foreground">
                                Relación: {{ link.relationship }}
                            </p>
                        </div>
                    </div>
                    <p class="mt-4 text-xs leading-5 text-foreground">
                        Nivel de acceso: {{ link.access }}
                    </p>
                    <p class="mt-1 text-xs text-muted-foreground">
                        {{ link.state }}
                    </p>
                </article>
            </div>
        </section>
    </div>
</template>

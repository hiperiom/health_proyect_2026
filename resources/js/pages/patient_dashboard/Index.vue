<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import {
    ArrowRight,
    CalendarDays,
    HeartHandshake,
    ShieldCheck,
    UserRound,
} from '@lucide/vue';
import { computed } from 'vue';
import { dashboard } from '@/routes';
import { index as newAppointmentIndex } from '@/routes/new-appointment';
import { index as patientDashboardIndex } from '@/routes/patient-dashboard';
import { index as patientHomeCareIndex } from '@/routes/patient-dashboard/home-care';
import { edit as editProfile } from '@/routes/profile';
import { edit as editSecurity } from '@/routes/security';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Pacientes',
                href: patientDashboardIndex().url,
            },
        ],
    }),
});

type PatientPageProps = {
    auth?: {
        user?: {
            name?: string | null;
            email?: string | null;
        } | null;
        accessibleModules?: string[];
    };
};

const page = usePage<PatientPageProps>();
const firstName = computed(
    () => page.props.auth?.user?.name?.trim().split(/\s+/)[0],
);
const canBookAppointment = computed(() =>
    (page.props.auth?.accessibleModules ?? []).includes('new-appointment'),
);
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 py-4 py-lg-5">
        <Head title="Panel del paciente" />

        <div class="d-flex flex-column gap-4 gap-lg-5">
            <!-- Cabecera principal -->
            <header
                class="d-flex flex-column flex-sm-row align-items-sm-end justify-content-sm-between gap-3 pb-4 border-bottom border-secondary-subtle"
            >
                <div class="d-flex flex-column gap-1">
                    <h1 class="clinic-text-hero fw-semibold text-body mb-0">
                        {{
                            firstName
                                ? `Hola, ${firstName}`
                                : 'Tu panel de salud'
                        }}
                    </h1>
                    <p
                        class="clinic-text-base text-body-secondary mb-0"
                        style="max-width: 44rem"
                    >
                        Un espacio para gestionar tu atención y acceder a tu
                        cuenta.
                    </p>
                </div>

                <Link
                    v-if="canBookAppointment"
                    :href="newAppointmentIndex()"
                    class="btn btn-primary d-inline-flex align-items-center justify-content-center gap-2 px-4 py-2 fw-semibold flex-shrink-0"
                >
                    <CalendarDays :size="16" aria-hidden="true" />
                    <span>Agendar cita</span>
                    <ArrowRight :size="16" aria-hidden="true" />
                </Link>
            </header>

            <!-- Distribución Maestro-Detalle (7 / 5 en escritorio) -->
            <div class="row g-4 g-lg-5 align-items-start">
                <!-- Columna principal: Tu atención -->
                <section
                    aria-labelledby="patient-care-title"
                    class="col-12 col-lg-7 d-flex flex-column gap-3"
                >
                    <div>
                        <h2
                            id="patient-care-title"
                            class="clinic-text-section fw-semibold text-body mb-1"
                        >
                            Tu atención
                        </h2>
                        <p class="clinic-text-sm text-body-secondary mb-0">
                            Accede a los servicios disponibles para ti.
                        </p>
                    </div>

                    <div class="card overflow-hidden">
                        <div class="list-group list-group-flush">
                            <Link
                                v-if="canBookAppointment"
                                :href="newAppointmentIndex()"
                                class="list-group-item list-group-item-action patient-action-row d-flex align-items-center gap-3 px-4 py-3 bg-transparent"
                            >
                                <span class="patient-action-icon">
                                    <CalendarDays
                                        :size="20"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span class="flex-grow-1 min-w-0">
                                    <span
                                        class="d-block clinic-text-base fw-semibold text-body"
                                    >
                                        Agendar una cita
                                    </span>
                                    <span
                                        class="d-block clinic-text-sm text-body-secondary mt-1"
                                    >
                                        Elige un centro, especialista y horario
                                        disponible.
                                    </span>
                                </span>
                                <ArrowRight
                                    :size="16"
                                    class="patient-action-arrow flex-shrink-0 text-body-secondary"
                                    aria-hidden="true"
                                />
                            </Link>

                            <Link
                                :href="patientHomeCareIndex()"
                                class="list-group-item list-group-item-action patient-action-row d-flex align-items-center gap-3 px-4 py-3 bg-transparent"
                            >
                                <span class="patient-action-icon">
                                    <HeartHandshake
                                        :size="20"
                                        aria-hidden="true"
                                    />
                                </span>
                                <span class="flex-grow-1 min-w-0">
                                    <span
                                        class="d-block clinic-text-base fw-semibold text-body"
                                    >
                                        Atención domiciliaria
                                    </span>
                                    <span
                                        class="d-block clinic-text-sm text-body-secondary mt-1"
                                    >
                                        Consulta tus conversaciones de
                                        seguimiento.
                                    </span>
                                </span>
                                <ArrowRight
                                    :size="16"
                                    class="patient-action-arrow flex-shrink-0 text-body-secondary"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    </div>

                    <!-- Estado vacío / informativo siguiendo clinic-ui -->
                    <div
                        class="rounded-3 border border-secondary-subtle clinic-border-dashed bg-body-secondary p-4"
                    >
                        <h3 class="clinic-text-base fw-semibold text-body mb-2">
                            Resumen de salud
                        </h3>
                        <p
                            class="clinic-text-sm text-body-secondary mb-0"
                            style="max-width: 38rem"
                        >
                            El resumen de citas y datos clínicos todavía no está
                            disponible en este panel.
                        </p>
                    </div>
                </section>

                <!-- Panel lateral inspector: Tu cuenta -->
                <section
                    aria-labelledby="patient-account-title"
                    class="col-12 col-lg-5 d-flex flex-column gap-3 sticky-lg-top"
                    style="top: calc(var(--clinic-header-height) + 1.25rem)"
                >
                    <div>
                        <h2
                            id="patient-account-title"
                            class="clinic-text-section fw-semibold text-body mb-1"
                        >
                            Tu cuenta
                        </h2>
                        <p class="clinic-text-sm text-body-secondary mb-0">
                            Administra tus datos personales y tu seguridad.
                        </p>
                    </div>

                    <div class="card overflow-hidden">
                        <div class="list-group list-group-flush">
                            <Link
                                :href="editProfile()"
                                class="list-group-item list-group-item-action patient-action-row d-flex align-items-center gap-3 px-4 py-3 bg-transparent"
                            >
                                <UserRound
                                    :size="20"
                                    class="flex-shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                                <span class="flex-grow-1 min-w-0">
                                    <span
                                        class="d-block clinic-text-base fw-semibold text-body"
                                    >
                                        Perfil
                                    </span>
                                    <span
                                        v-if="page.props.auth?.user?.email"
                                        class="d-block clinic-text-sm text-body-secondary text-break mt-1"
                                    >
                                        {{ page.props.auth.user.email }}
                                    </span>
                                    <span
                                        v-else
                                        class="d-block clinic-text-sm text-body-secondary mt-1"
                                    >
                                        Consulta y actualiza tus datos.
                                    </span>
                                </span>
                                <ArrowRight
                                    :size="16"
                                    class="patient-action-arrow flex-shrink-0 text-body-secondary"
                                    aria-hidden="true"
                                />
                            </Link>

                            <Link
                                :href="editSecurity()"
                                class="list-group-item list-group-item-action patient-action-row d-flex align-items-center gap-3 px-4 py-3 bg-transparent"
                            >
                                <ShieldCheck
                                    :size="20"
                                    class="flex-shrink-0 text-primary"
                                    aria-hidden="true"
                                />
                                <span class="flex-grow-1 min-w-0">
                                    <span
                                        class="d-block clinic-text-base fw-semibold text-body"
                                    >
                                        Seguridad
                                    </span>
                                    <span
                                        class="d-block clinic-text-sm text-body-secondary mt-1"
                                    >
                                        Gestiona tu contraseña y métodos de
                                        acceso.
                                    </span>
                                </span>
                                <ArrowRight
                                    :size="16"
                                    class="patient-action-arrow flex-shrink-0 text-body-secondary"
                                    aria-hidden="true"
                                />
                            </Link>
                        </div>
                    </div>
                </section>
            </div>
        </div>
    </div>
</template>

<style scoped>
.patient-action-icon {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    width: 2.75rem;
    height: 2.75rem;
    flex-shrink: 0;
    border-radius: var(--bs-border-radius);
    background-color: var(--bs-primary-bg-subtle);
    color: var(--bs-primary-text-emphasis);
}

.patient-action-row {
    border-color: var(--bs-border-color);
}

.patient-action-row:focus-visible {
    outline: 0;
    box-shadow: inset 0 0 0 2px var(--bs-primary);
}

.patient-action-arrow {
    transition: transform var(--clinic-duration-fast) var(--clinic-ease-out);
}

.patient-action-row:hover .patient-action-arrow {
    transform: translateX(4px);
}

@media (prefers-reduced-motion: reduce) {
    .patient-action-arrow {
        transition: none;
    }

    .patient-action-row:hover .patient-action-arrow {
        transform: none;
    }
}
</style>

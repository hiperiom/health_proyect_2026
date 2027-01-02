<script setup lang="ts">
import type { TimelineActiveAppointment } from '@/types/clinical_timeline';
import { Link } from '@inertiajs/vue3';
import {
    CalendarCheck2,
    Clock,
    FlaskConical,
    MapPin,
    Stethoscope,
    UserRound,
    Video,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';

const props = defineProps<{
    appointments: TimelineActiveAppointment[];
    selectedEventId: string | null;
    isPatientView: boolean;
}>();

const emit = defineEmits<{
    select: [eventId: string];
}>();

const dashboardUrl = computed(
    () => props.appointments.find((item) => item.dashboard_url)?.dashboard_url ?? null,
);

function modalityIcon(modality: string): Component {
    switch (modality) {
        case 'video':
            return Video;
        case 'laboratory':
            return FlaskConical;
        default:
            return Stethoscope;
    }
}

function statusBadgeClass(tone: string): string {
    switch (tone) {
        case 'success':
            return 'bg-success-subtle text-success-emphasis border border-success-subtle';
        case 'warning':
            return 'bg-warning-subtle text-warning-emphasis border border-warning-subtle';
        case 'info':
            return 'bg-info-subtle text-info-emphasis border border-info-subtle';
        case 'danger':
            return 'bg-danger-subtle text-danger-emphasis border border-danger-subtle';
        case 'secondary':
            return 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle';
        default:
            return 'bg-primary-subtle text-primary-emphasis border border-primary-subtle';
    }
}
</script>

<template>
    <section
        class="card clinic-glass-surface border"
        aria-label="Citas activas del paciente"
    >
        <div class="card-body p-3 d-flex flex-column gap-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div class="min-w-0">
                    <div class="d-flex align-items-center gap-2">
                        <CalendarCheck2 :size="17" class="text-primary flex-shrink-0" aria-hidden="true" />
                        <h2 class="mb-0 clinic-text-title fw-bold text-body">
                            Citas activas
                        </h2>
                        <span class="badge rounded-pill bg-primary-subtle text-primary-emphasis border border-primary-subtle clinic-tabular">
                            {{ appointments.length }}
                        </span>
                    </div>
                    <p class="mb-0 clinic-text-xs text-body-secondary mt-1">
                        Encuentros programados o en curso vinculados a esta historia clínica. Selecciona uno para ver su detalle.
                    </p>
                </div>

                <Link
                    v-if="isPatientView && dashboardUrl"
                    :href="dashboardUrl"
                    class="btn btn-outline-primary btn-sm ct-touch-btn"
                >
                    <CalendarCheck2 :size="15" aria-hidden="true" />
                    <span>Gestionar citas</span>
                </Link>
            </div>

            <div class="row g-2">
                <div
                    v-for="appt in appointments"
                    :key="appt.id"
                    class="col-12 col-md-6 col-xl-4 d-flex"
                >
                    <button
                        type="button"
                        class="ct-active-appt-card flex-grow-1"
                        :class="{ 'is-selected': selectedEventId === appt.event_id }"
                        @click="emit('select', appt.event_id)"
                    >
                        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                            <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle d-inline-flex align-items-center gap-1">
                                <component :is="modalityIcon(appt.modality)" :size="12" aria-hidden="true" />
                                {{ appt.modality_label }}
                            </span>
                            <span class="badge" :class="statusBadgeClass(appt.status_tone)">
                                {{ appt.status_label }}
                            </span>
                        </div>

                        <div class="fw-bold clinic-text-sm text-body mb-1">
                            {{ appt.specialty_name }}
                        </div>

                        <div class="d-flex flex-wrap align-items-center gap-2 clinic-text-xs text-body-secondary font-monospace mb-2">
                            <span>{{ appt.code }}</span>
                            <span v-if="appt.episode_code">· {{ appt.episode_code }}</span>
                        </div>

                        <div class="d-flex flex-column gap-1 clinic-text-xs text-body-secondary">
                            <div class="d-flex align-items-center gap-1">
                                <Clock :size="13" class="flex-shrink-0" aria-hidden="true" />
                                <span>{{ appt.date_time_label }}</span>
                            </div>
                            <div v-if="appt.doctor_name" class="d-flex align-items-center gap-1">
                                <UserRound :size="13" class="flex-shrink-0" aria-hidden="true" />
                                <span class="text-truncate">{{ appt.doctor_name }}</span>
                            </div>
                            <div v-if="appt.location" class="d-flex align-items-center gap-1">
                                <MapPin :size="13" class="flex-shrink-0" aria-hidden="true" />
                                <span class="text-truncate">{{ appt.location }}</span>
                            </div>
                        </div>

                        <div v-if="appt.can_join_video_room && appt.video_room_url" class="mt-2 pt-2 border-top">
                            <a
                                :href="appt.video_room_url"
                                class="btn btn-primary btn-sm ct-touch-btn w-100"
                                @click.stop
                            >
                                <Video :size="15" aria-hidden="true" />
                                <span>Entrar a videoconsulta</span>
                            </a>
                        </div>
                    </button>
                </div>
            </div>
        </div>
    </section>
</template>

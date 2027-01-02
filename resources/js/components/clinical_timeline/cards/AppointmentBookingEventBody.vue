<script setup lang="ts">
import type { TimelineEventItem } from '@/types/clinical_timeline';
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
import { computed } from 'vue';

const props = defineProps<{
    event: TimelineEventItem;
    expanded?: boolean;
}>();

const modalityIcon = computed(() => {
    switch (props.event.payload.modality) {
        case 'video':
            return Video;
        case 'laboratory':
            return FlaskConical;
        default:
            return Stethoscope;
    }
});

const statusBadgeClass = computed(() => {
    switch (props.event.payload.status_tone) {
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
});
</script>

<template>
    <div class="d-flex flex-column gap-2">
        <div class="d-flex flex-wrap align-items-center gap-2 clinic-text-xs">
            <span class="badge bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle d-inline-flex align-items-center gap-1">
                <component :is="modalityIcon" :size="12" aria-hidden="true" />
                {{ event.payload.modality_label || 'Consulta' }}
            </span>

            <span v-if="event.payload.date_time_label" class="d-inline-flex align-items-center gap-1 text-body-secondary">
                <Clock :size="13" aria-hidden="true" />
                {{ event.payload.date_time_label }}
            </span>

            <span v-if="!expanded && event.payload.location" class="d-inline-flex align-items-center gap-1 text-body-secondary">
                <MapPin :size="13" aria-hidden="true" />
                {{ event.payload.location }}
            </span>
        </div>

        <template v-if="expanded">
            <div class="p-2 rounded bg-body-secondary bg-opacity-50 d-flex flex-column gap-2 clinic-text-sm">
                <div class="d-flex align-items-center justify-content-between gap-2">
                    <span class="clinic-text-xs fw-semibold text-body-secondary">Estado operativo</span>
                    <span class="badge" :class="statusBadgeClass">{{ event.status_label }}</span>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2">
                    <span class="clinic-text-xs fw-semibold text-body-secondary">Modalidad:</span>
                    <span class="clinic-text-sm text-body">{{ event.payload.modality_label || 'Consulta' }}</span>
                </div>

                <div v-if="event.payload.date_time_label" class="d-flex flex-wrap align-items-center gap-2">
                    <span class="clinic-text-xs fw-semibold text-body-secondary">Fecha y hora:</span>
                    <span class="clinic-text-sm text-body">{{ event.payload.date_time_label }}</span>
                </div>

                <div v-if="event.payload.doctor_name" class="d-flex flex-wrap align-items-center gap-2">
                    <span class="clinic-text-xs fw-semibold text-body-secondary d-inline-flex align-items-center gap-1">
                        <UserRound :size="13" aria-hidden="true" />
                        Profesional:
                    </span>
                    <span class="clinic-text-sm text-body">{{ event.payload.doctor_name }}</span>
                </div>

                <div v-if="event.payload.location" class="d-flex flex-wrap align-items-center gap-2">
                    <span class="clinic-text-xs fw-semibold text-body-secondary d-inline-flex align-items-center gap-1">
                        <MapPin :size="13" aria-hidden="true" />
                        Sede / Consultorio:
                    </span>
                    <span class="clinic-text-sm text-body">{{ event.payload.location }}</span>
                </div>
            </div>

            <div v-if="event.payload.consultation_reason" class="p-2 rounded bg-primary-subtle bg-opacity-50">
                <div class="clinic-text-xs fw-semibold text-primary-emphasis mb-1">Motivo de consulta</div>
                <p class="mb-0 clinic-text-sm text-body">{{ event.payload.consultation_reason }}</p>
            </div>

            <div
                v-if="(event.payload.can_join_video_room && event.payload.video_room_url) || event.payload.dashboard_url"
                class="d-flex flex-wrap gap-2"
            >
                <a
                    v-if="event.payload.can_join_video_room && event.payload.video_room_url"
                    :href="event.payload.video_room_url"
                    class="btn btn-primary btn-sm ct-touch-btn"
                >
                    <Video :size="15" aria-hidden="true" />
                    <span>Entrar a videoconsulta</span>
                </a>

                <Link
                    v-if="event.payload.dashboard_url"
                    :href="event.payload.dashboard_url"
                    class="btn btn-outline-primary btn-sm ct-touch-btn"
                >
                    <CalendarCheck2 :size="15" aria-hidden="true" />
                    <span>Ver en Dashboard Pacientes</span>
                </Link>
            </div>
        </template>

        <p v-else-if="event.payload.consultation_reason" class="mb-0 clinic-text-sm text-body-secondary text-truncate">
            {{ event.payload.consultation_reason }}
        </p>
    </div>
</template>

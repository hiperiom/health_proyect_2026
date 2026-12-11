<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { CalendarDays, MapPin } from '@lucide/vue';
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import type { DoctorModel } from '@/types/doctors';

const props = defineProps<{
    item: DoctorModel;
    selected: boolean;
    selectionHref: string;
    appointmentHref?: string;
    canCreateAppointment: boolean;
}>();

const dayLabels = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];

function initials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}

const displayName = computed<string>(() => {
    const name = props.item.name
        .trim()
        .replace(/^(?:dr\.?|dra\.?)\s+/i, '')
        .split(/\s+/)
        .slice(0, 2)
        .join(' ');

    return name || 'Médico';
});

const attentionDayLabels = computed<string[]>(() =>
    props.item.attentionDays
        .map((day) => dayLabels[day - 1])
        .filter((day): day is string => Boolean(day)),
);

const specialtyNames = computed<string>(
    () =>
        props.item.specialties.map((specialty) => specialty.name).join(' · ') ||
        'Medicina General',
);

const practiceLocation = computed(
    () => props.item.practiceLocations[0] ?? null,
);
</script>

<template>
    <article
        class="flex min-h-64 flex-col items-center rounded-xl border border-border bg-card p-4 text-center shadow-xs transition-all hover:-translate-y-0.5 hover:border-primary/40 hover:shadow-md"
    >
        <Avatar class="mb-3 size-14 border-2 border-border bg-muted/30">
            <AvatarImage
                v-if="item.photoUrl"
                :src="item.photoUrl"
                :alt="item.name"
            />
            <AvatarFallback
                class="bg-primary/10 text-sm font-semibold text-primary"
            >
                {{ initials(displayName) }}
            </AvatarFallback>
        </Avatar>

        <h3
            class="max-w-full truncate text-sm font-semibold tracking-tight text-foreground"
        >
            Dr. {{ displayName }}
        </h3>

        <p class="mt-1 min-h-5 text-xs text-muted-foreground">
            {{ specialtyNames }}
        </p>

        <div
            class="mt-3 flex w-full flex-col gap-2 border-t border-border/70 pt-3 text-xs text-muted-foreground"
        >
            <p
                v-if="practiceLocation"
                class="flex items-start justify-center gap-1.5"
            >
                <MapPin class="mt-0.5 size-3.5 shrink-0 text-primary" />
                <span class="line-clamp-2">
                    {{ practiceLocation.healthCenterName }} ·
                    {{ practiceLocation.name }}
                </span>
            </p>
            <p
                v-if="attentionDayLabels.length > 0"
                class="flex items-center justify-center gap-1.5"
            >
                <CalendarDays class="size-3.5 shrink-0 text-primary" />
                <span>{{ attentionDayLabels.join(' · ') }}</span>
            </p>
        </div>

        <div class="mt-auto w-full pt-4">
            <Button
                v-if="!selected"
                as-child
                variant="outline"
                size="sm"
                class="w-full"
            >
                <Link :href="selectionHref">Ver médico</Link>
            </Button>
            <Button
                v-else-if="
                    item.hasAgenda && canCreateAppointment && appointmentHref
                "
                as-child
                size="sm"
                class="w-full"
            >
                <Link :href="appointmentHref">Agendar cita</Link>
            </Button>
            <Button
                v-else
                type="button"
                size="sm"
                class="w-full"
                disabled
                :title="
                    !canCreateAppointment
                        ? 'No tienes permiso para crear citas'
                        : 'Este médico no tiene una agenda pública disponible'
                "
            >
                Agendar cita
            </Button>
            <p
                v-if="selected && !item.hasAgenda"
                class="mt-2 text-xs text-muted-foreground"
            >
                No hay horarios disponibles para agendar.
            </p>
        </div>
    </article>
</template>

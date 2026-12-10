<script setup lang="ts">
import { Award, CalendarDays, MapPin, Phone } from '@lucide/vue';
import { computed } from 'vue';
import { Avatar, AvatarFallback, AvatarImage } from '@/components/ui/avatar';
import { Button } from '@/components/ui/button';
import type { DoctorModel } from '@/types/doctors';

const props = defineProps<{
    item: DoctorModel;
}>();

const emit = defineEmits<{
    view: [item: DoctorModel];
}>();

function initials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .map((part) => part[0])
        .join('')
        .slice(0, 2)
        .toUpperCase();
}

function formatDate(isoDate: string | null): string {
    if (!isoDate) {
        return 'No registrada';
    }

    const parts = isoDate.split('-');
    if (parts.length !== 3) {
        return isoDate;
    }

    return `${parts[2]}/${parts[1]}/${parts[0]}`;
}

const locationSummary = computed<string>(() => {
    const parts = [
        props.item.municipalityName,
        props.item.stateName,
    ].filter((part): part is string => Boolean(part && part.length > 0));

    return parts.length > 0 ? parts.join(', ') : 'Ubicación no registrada';
});

const credentialSummary = computed<string>(() => {
    const parts: string[] = [];

    if (props.item.licenseNumber) {
        parts.push(props.item.licenseNumber);
    }

    if (props.item.titlesCount > 0) {
        const suffix =
            props.item.verifiedTitlesCount > 0
                ? ` (${props.item.verifiedTitlesCount} verif.)`
                : '';
        parts.push(`${props.item.titlesCount} título(s)${suffix}`);
    }

    return parts.length > 0 ? parts.join(' · ') : 'Credenciales en validación';
});
</script>

<template>
    <article
        class="relative flex flex-col rounded-xl border border-border bg-card p-5 shadow-xs transition-colors hover:border-primary/40"
    >
        <!-- Pill de disponibilidad en la esquina superior derecha -->
        <span
            class="absolute top-4 right-4 inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium"
            :class="
                item.isActive
                    ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400'
                    : 'bg-muted text-muted-foreground'
            "
        >
            <span
                class="size-1.5 rounded-full"
                :class="
                    item.isActive ? 'bg-emerald-500' : 'bg-muted-foreground'
                "
            />
            {{ item.isActive ? 'Disponible' : 'No disponible' }}
        </span>

        <!-- Avatar circular grande centrado -->
        <Avatar
            class="mx-auto mt-2 mb-4 size-24 border-2 border-border bg-muted/30"
        >
            <AvatarImage
                v-if="item.photoUrl"
                :src="item.photoUrl"
                :alt="item.name"
            />
            <AvatarFallback
                class="bg-primary/10 text-xl font-semibold text-primary"
            >
                {{ initials(item.name || 'DR') }}
            </AvatarFallback>
        </Avatar>

        <!-- Nombre y especialidades -->
        <h3
            class="truncate text-base font-semibold tracking-tight text-foreground"
        >
            {{ item.name }}
        </h3>

        <div class="mt-1.5 flex min-h-6 flex-wrap items-center gap-1.5">
            <span
                v-for="spec in item.specialties.slice(0, 2)"
                :key="spec.id"
                class="inline-flex items-center rounded-md bg-primary/10 px-2.5 py-0.5 text-xs font-medium text-primary"
            >
                {{ spec.name }}
            </span>
            <span
                v-if="item.specialties.length > 2"
                class="inline-flex items-center rounded-md bg-muted px-2 py-0.5 text-xs font-medium text-muted-foreground tabular-nums"
            >
                +{{ item.specialties.length - 2 }}
            </span>
            <span
                v-if="item.specialties.length === 0"
                class="text-xs text-muted-foreground"
            >
                Medicina General
            </span>
        </div>

        <!-- Metadatos clínicos reales -->
        <div
            class="mt-4 space-y-1.5 border-t border-border/70 pt-3 text-xs text-muted-foreground"
        >
            <p class="flex items-center gap-2 tabular-nums">
                <Award class="size-3.5 shrink-0 text-muted-foreground" />
                <span class="truncate">{{ credentialSummary }}</span>
            </p>
            <p class="flex items-center gap-2">
                <MapPin class="size-3.5 shrink-0 text-muted-foreground" />
                <span class="truncate">{{ locationSummary }}</span>
            </p>
            <p
                v-if="item.phoneMobile"
                class="flex items-center gap-2 tabular-nums"
            >
                <Phone class="size-3.5 shrink-0 text-muted-foreground" />
                <span class="truncate">{{ item.phoneMobile }}</span>
            </p>
            <p
                v-else-if="item.hireDate"
                class="flex items-center gap-2 tabular-nums"
            >
                <CalendarDays
                    class="size-3.5 shrink-0 text-muted-foreground"
                />
                <span class="truncate">
                    Ingreso: {{ formatDate(item.hireDate) }}
                </span>
            </p>
        </div>

        <!-- Botón de acción -->
        <div class="mt-auto pt-4">
            <Button
                type="button"
                variant="outline"
                class="w-full bg-card"
                @click="emit('view', item)"
            >
                Ver Perfil
            </Button>
        </div>
    </article>
</template>

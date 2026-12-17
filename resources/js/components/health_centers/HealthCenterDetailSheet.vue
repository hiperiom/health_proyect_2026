<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import {
    Building2,
    ExternalLink,
    Hospital,
    Mail,
    MapPin,
    Pencil,
    Phone,
} from '@lucide/vue';
import { computed } from 'vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { RichTextContent } from '@/components/ui/rich-text';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetFooter,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import {
    resolveGoogleMapsEmbedUrl,
    resolveGoogleMapsExternalUrl,
} from '@/lib/googleMaps';
import type { HealthCenter } from '@/types/health_centers';

const props = defineProps<{
    open: boolean;
    healthCenter: HealthCenter | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    edit: [healthCenter: HealthCenter];
}>();

const embedUrl = computed(() =>
    resolveGoogleMapsEmbedUrl(props.healthCenter?.google_maps_url),
);
const externalMapUrl = computed(() =>
    resolveGoogleMapsExternalUrl(props.healthCenter?.google_maps_url),
);

function formatDate(iso: string | null | undefined): string {
    if (!iso) {
        return '—';
    }
    try {
        return new Date(iso).toLocaleDateString('es-VE', {
            year: 'numeric',
            month: 'long',
            day: 'numeric',
        });
    } catch {
        return iso;
    }
}
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="flex w-full flex-col sm:max-w-lg">
            <SheetHeader class="border-b border-border pb-4">
                <div class="flex flex-wrap items-center gap-2">
                    <SheetTitle class="text-base font-semibold text-foreground">
                        Detalles del Centro de Salud
                    </SheetTitle>
                    <Badge variant="secondary" class="text-[11px]">
                        Solo lectura
                    </Badge>
                </div>
                <SheetDescription class="text-xs text-muted-foreground">
                    Perfil institucional, sucursales asociadas y ubicación
                    geográfica registrada.
                </SheetDescription>
            </SheetHeader>

            <div
                v-if="healthCenter"
                class="flex-1 space-y-5 overflow-y-auto px-1 py-4"
            >
                <!-- Fotografía referencial -->
                <div
                    class="overflow-hidden rounded-xl border border-border bg-muted/30"
                >
                    <img
                        v-if="healthCenter.imageUrl"
                        :src="healthCenter.imageUrl"
                        :alt="healthCenter.name"
                        class="aspect-video w-full object-cover"
                    />
                    <div
                        v-else
                        class="flex h-28 w-full flex-col items-center justify-center gap-1.5 text-muted-foreground"
                    >
                        <Hospital class="size-7 opacity-40" />
                        <span class="text-xs">
                            Sin fotografía referencial cargada
                        </span>
                    </div>
                </div>

                <!-- Encabezado y estado -->
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <span
                                class="rounded-md bg-muted/60 px-2 py-0.5 text-[11px] font-medium text-foreground"
                            >
                                {{ healthCenter.centerTypeLabel }}
                            </span>
                            <span
                                v-if="healthCenter.tax_id"
                                class="font-mono text-[11px] text-muted-foreground tabular-nums"
                            >
                                {{ healthCenter.tax_id }}
                            </span>
                        </div>
                        <h3 class="mt-1.5 text-base font-semibold text-foreground">
                            {{ healthCenter.name }}
                        </h3>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Registrado el {{ formatDate(healthCenter.createdAt) }}
                        </p>
                    </div>

                    <span
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium"
                        :class="
                            healthCenter.is_active
                                ? 'bg-primary/12 text-primary'
                                : 'bg-muted text-muted-foreground'
                        "
                    >
                        <span
                            class="size-1.5 rounded-full"
                            :class="
                                healthCenter.is_active
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/60'
                            "
                        />
                        {{ healthCenter.is_active ? 'Activo' : 'Inactivo' }}
                    </span>
                </div>

                <!-- Contacto institucional -->
                <div
                    v-if="healthCenter.phone || healthCenter.email"
                    class="grid grid-cols-1 gap-2 rounded-lg bg-muted/35 p-3 text-xs sm:grid-cols-2"
                >
                    <div v-if="healthCenter.phone" class="flex items-center gap-2">
                        <Phone class="size-3.5 shrink-0 text-primary" />
                        <span class="text-foreground tabular-nums">
                            {{ healthCenter.phone }}
                        </span>
                    </div>
                    <div v-if="healthCenter.email" class="flex items-center gap-2 min-w-0">
                        <Mail class="size-3.5 shrink-0 text-primary" />
                        <span class="truncate text-foreground">
                            {{ healthCenter.email }}
                        </span>
                    </div>
                </div>

                <!-- Sucursales hijas -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <h4
                            class="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            <Building2 class="size-3.5 text-primary" />
                            Sucursales ({{ healthCenter.branchesCount }})
                        </h4>
                        <Link
                            v-if="healthCenter.branchesCount > 0"
                            :href="`/ambulatories?health_center_id=${healthCenter.id}`"
                            class="text-xs font-semibold text-primary hover:underline"
                        >
                            Ver en Sucursales
                        </Link>
                    </div>

                    <div
                        v-if="healthCenter.branches.length === 0"
                        class="rounded-lg bg-muted/30 px-3.5 py-3 text-xs text-muted-foreground"
                    >
                        Este centro opera como <strong>sede única</strong> (sin
                        sucursales hijas vinculadas).
                    </div>

                    <ul
                        v-else
                        class="divide-y divide-border overflow-hidden rounded-lg border border-border bg-card"
                    >
                        <li
                            v-for="branch in healthCenter.branches"
                            :key="branch.id"
                            class="flex items-center justify-between gap-2 px-3.5 py-2.5 text-xs"
                        >
                            <span class="font-medium text-foreground">
                                {{ branch.name }}
                            </span>
                            <span
                                class="shrink-0 rounded-full px-2 py-0.5 text-[10px] font-medium"
                                :class="
                                    branch.is_active
                                        ? 'bg-primary/12 text-primary'
                                        : 'bg-muted text-muted-foreground'
                                "
                            >
                                {{ branch.is_active ? 'Activa' : 'Inactiva' }}
                            </span>
                        </li>
                    </ul>
                </div>

                <!-- Descripción -->
                <div class="space-y-1.5">
                    <h4
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Descripción
                    </h4>
                    <div
                        class="rounded-lg bg-muted/30 p-3 text-sm leading-relaxed text-foreground"
                    >
                        <RichTextContent
                            :content="healthCenter.description"
                            empty-text="Sin descripción registrada."
                            compact
                        />
                    </div>
                </div>

                <!-- Ubicación en Google Maps -->
                <div class="space-y-2">
                    <div class="flex items-center justify-between gap-2">
                        <h4
                            class="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                        >
                            <MapPin class="size-3.5 text-primary" />
                            Ubicación en Google Maps
                        </h4>

                        <a
                            v-if="externalMapUrl"
                            :href="externalMapUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex items-center gap-1 text-xs font-semibold text-primary hover:underline"
                        >
                            Abrir en Google Maps
                            <ExternalLink class="size-3" />
                        </a>
                    </div>

                    <div
                        v-if="embedUrl"
                        class="overflow-hidden rounded-xl border border-border bg-muted/20"
                    >
                        <iframe
                            :src="embedUrl"
                            :title="`Mapa de ${healthCenter.name}`"
                            class="h-48 w-full border-0"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                        />
                    </div>

                    <div
                        v-else
                        class="rounded-lg bg-muted/25 px-4 py-5 text-center text-xs text-muted-foreground"
                    >
                        No se ha configurado una ubicación de Google Maps para
                        este centro de salud.
                    </div>
                </div>
            </div>

            <SheetFooter class="crud-sheet-footer">
                <SheetClose as-child>
                    <Button type="button" variant="outline">Cerrar</Button>
                </SheetClose>
                <Button
                    v-if="healthCenter"
                    type="button"
                    class="gap-1.5"
                    @click="emit('edit', healthCenter)"
                >
                    <Pencil class="size-4" />
                    Editar
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>

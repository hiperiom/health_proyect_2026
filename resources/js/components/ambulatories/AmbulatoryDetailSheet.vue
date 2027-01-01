<script setup lang="ts">
import {
    Building2,
    Clock,
    ExternalLink,
    MapPin,
    Pencil,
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
import type { Ambulatory } from '@/types/ambulatories';

const props = defineProps<{
    open: boolean;
    ambulatory: Ambulatory | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    edit: [ambulatory: Ambulatory];
}>();

const embedUrl = computed(() =>
    resolveGoogleMapsEmbedUrl(props.ambulatory?.google_maps_url),
);
const externalMapUrl = computed(() =>
    resolveGoogleMapsExternalUrl(props.ambulatory?.google_maps_url),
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
                        Detalles de la Sucursal
                    </SheetTitle>
                    <Badge variant="secondary" class="text-[11px]">
                        Solo lectura
                    </Badge>
                </div>
                <SheetDescription class="text-xs text-muted-foreground">
                    Información operativa, fotografía referencial y ubicación
                    geográfica registrada.
                </SheetDescription>
            </SheetHeader>

            <div
                v-if="ambulatory"
                class="flex-1 space-y-5 overflow-y-auto px-1 py-4"
            >
                <!-- Fotografía referencial -->
                <div
                    class="overflow-hidden rounded-xl border border-border bg-muted/30"
                >
                    <img
                        v-if="ambulatory.imageUrl"
                        :src="ambulatory.imageUrl"
                        :alt="ambulatory.name"
                        class="aspect-video w-full object-cover"
                    />
                    <div
                        v-else
                        class="flex h-28 w-full flex-col items-center justify-center gap-1.5 text-muted-foreground"
                    >
                        <Building2 class="size-7 opacity-40" />
                        <span class="text-xs">
                            Sin fotografía referencial cargada
                        </span>
                    </div>
                </div>

                <!-- Encabezado y estado -->
                <div class="flex items-start justify-between gap-3">
                    <div class="min-w-0">
                        <span
                            v-if="ambulatory.healthCenterName"
                            class="inline-flex rounded-md bg-muted/60 px-2 py-0.5 text-[11px] font-medium text-foreground"
                        >
                            Centro de Salud: {{ ambulatory.healthCenterName }}
                        </span>
                        <h3 class="mt-1 text-base font-semibold text-foreground">
                            {{ ambulatory.name }}
                        </h3>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            Registrada el {{ formatDate(ambulatory.createdAt) }}
                        </p>
                    </div>

                    <span
                        class="inline-flex shrink-0 items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-medium"
                        :class="
                            ambulatory.is_active
                                ? 'bg-primary/12 text-primary'
                                : 'bg-muted text-muted-foreground'
                        "
                    >
                        <span
                            class="size-1.5 rounded-full"
                            :class="
                                ambulatory.is_active
                                    ? 'bg-primary'
                                    : 'bg-muted-foreground/60'
                            "
                        />
                        {{ ambulatory.is_active ? 'Activo' : 'Inactivo' }}
                    </span>
                </div>

                <!-- Horario de atención -->
                <div class="space-y-1.5">
                    <h4
                        class="flex items-center gap-1.5 text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        <Clock class="size-3.5 text-primary" />
                        Horario de atención
                    </h4>
                    <div
                        class="rounded-lg border border-border bg-muted/25 p-3 text-sm font-medium text-foreground"
                    >
                        {{
                            ambulatory.operatingHoursLabel ??
                            'Sin horario registrado'
                        }}
                    </div>
                </div>

                <!-- Descripción -->
                <div class="space-y-1.5">
                    <h4
                        class="text-xs font-semibold tracking-wide text-muted-foreground uppercase"
                    >
                        Descripción
                    </h4>
                    <div
                        class="rounded-lg border border-border bg-muted/25 p-3 text-sm leading-relaxed text-foreground"
                    >
                        <RichTextContent
                            :content="ambulatory.description"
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
                            :title="`Mapa de ${ambulatory.name}`"
                            class="h-56 w-full border-0"
                            loading="lazy"
                            referrerpolicy="no-referrer-when-downgrade"
                        />
                    </div>

                    <div
                        v-else-if="externalMapUrl"
                        class="rounded-lg border border-border bg-muted/25 p-3 text-xs text-muted-foreground"
                    >
                        <p class="break-all text-foreground">
                            {{ externalMapUrl }}
                        </p>
                        <p class="mt-1">
                            Usa el enlace superior para abrir la ubicación
                            directamente en Google Maps.
                        </p>
                    </div>

                    <div
                        v-else
                        class="rounded-lg border border-dashed border-border bg-muted/20 px-4 py-6 text-center text-xs text-muted-foreground"
                    >
                        No se ha configurado una ubicación de Google Maps para
                        esta sucursal.
                    </div>
                </div>
            </div>

            <SheetFooter class="crud-sheet-footer">
                <SheetClose as-child>
                    <Button type="button" variant="outline">Cerrar</Button>
                </SheetClose>
                <Button
                    v-if="ambulatory"
                    type="button"
                    class="gap-1.5"
                    @click="emit('edit', ambulatory)"
                >
                    <Pencil class="size-4" />
                    Editar
                </Button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>

<script setup lang="ts">
import {
    ExternalLink,
    Hospital,
    Mail,
    MapPin,
    Pencil,
    Phone,
} from '@lucide/vue';
import { computed } from 'vue';
import InfrastructureStatusBadge from '@/components/health_centers/InfrastructureStatusBadge.vue';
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
import type { HealthCenterNode } from '@/types/health_centers';

const props = defineProps<{
    open: boolean;
    healthCenter: HealthCenterNode | null;
}>();

const emit = defineEmits<{
    'update:open': [value: boolean];
    edit: [healthCenter: HealthCenterNode];
}>();

const embedUrl = computed(() =>
    resolveGoogleMapsEmbedUrl(props.healthCenter?.google_maps_url),
);
const externalMapUrl = computed(() =>
    resolveGoogleMapsExternalUrl(props.healthCenter?.google_maps_url),
);
</script>

<template>
    <Sheet :open="open" @update:open="emit('update:open', $event)">
        <SheetContent class="hc-sheet-content">
            <SheetHeader class="p-3 p-md-4 border-bottom border-secondary-subtle">
                <SheetTitle class="clinic-text-title fw-semibold mb-1">
                    Detalles del Centro de Salud
                </SheetTitle>
                <SheetDescription class="clinic-text-sm text-body-secondary mb-0">
                    Perfil institucional, sucursales asociadas y ubicación.
                </SheetDescription>
            </SheetHeader>

            <div v-if="healthCenter" class="hc-sheet-body">
                <img
                    v-if="healthCenter.imageUrl"
                    :src="healthCenter.imageUrl"
                    :alt="healthCenter.name"
                    class="hc-image-preview"
                />
                <div
                    v-else
                    class="hc-subcard hc-empty"
                >
                    <Hospital :size="28" class="text-body-secondary" aria-hidden="true" />
                    <span class="clinic-text-xs">Sin fotografía referencial</span>
                </div>

                <div class="d-flex align-items-start justify-content-between gap-2">
                    <div class="d-flex flex-column gap-1">
                        <span class="clinic-text-xs text-body-secondary">
                            {{ healthCenter.centerTypeLabel }}
                            <template v-if="healthCenter.tax_id">
                                · {{ healthCenter.tax_id }}
                            </template>
                        </span>
                        <h3 class="clinic-text-section fw-semibold mb-0">
                            {{ healthCenter.name }}
                        </h3>
                    </div>
                    <InfrastructureStatusBadge
                        :effective-status="healthCenter.effectiveStatus"
                        :blocking-ancestor="healthCenter.blockingAncestor"
                    />
                </div>

                <div
                    v-if="healthCenter.phone || healthCenter.email"
                    class="hc-subcard d-flex flex-wrap gap-3 clinic-text-sm"
                >
                    <span v-if="healthCenter.phone" class="d-inline-flex align-items-center gap-1 clinic-tabular">
                        <Phone :size="14" class="text-primary" aria-hidden="true" />
                        {{ healthCenter.phone }}
                    </span>
                    <span v-if="healthCenter.email" class="d-inline-flex align-items-center gap-1">
                        <Mail :size="14" class="text-primary" aria-hidden="true" />
                        {{ healthCenter.email }}
                    </span>
                </div>

                <div class="hc-subcard">
                    <h4 class="clinic-text-xs fw-semibold text-uppercase text-body-secondary mb-2">
                        Descripción
                    </h4>
                    <RichTextContent
                        :content="healthCenter.description"
                        empty-text="Sin descripción registrada."
                        compact
                    />
                </div>

                <div v-if="externalMapUrl" class="hc-subcard d-flex flex-column gap-2">
                    <div class="d-flex align-items-center justify-content-between gap-2">
                        <span class="clinic-text-xs fw-semibold text-uppercase text-body-secondary d-inline-flex align-items-center gap-1">
                            <MapPin :size="14" class="text-primary" aria-hidden="true" />
                            Google Maps
                        </span>
                        <a
                            :href="externalMapUrl"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="clinic-text-xs fw-semibold d-inline-flex align-items-center gap-1"
                        >
                            Abrir <ExternalLink :size="12" aria-hidden="true" />
                        </a>
                    </div>
                    <iframe
                        v-if="embedUrl"
                        :src="embedUrl"
                        :title="`Mapa de ${healthCenter.name}`"
                        class="hc-map-frame"
                        loading="lazy"
                        referrerpolicy="no-referrer-when-downgrade"
                    />
                </div>
            </div>

            <SheetFooter class="hc-sheet-footer">
                <SheetClose as-child>
                    <button type="button" class="btn btn-outline-secondary">
                        Cerrar
                    </button>
                </SheetClose>
                <button
                    v-if="healthCenter"
                    type="button"
                    class="btn btn-primary d-inline-flex align-items-center gap-1"
                    @click="emit('edit', healthCenter)"
                >
                    <Pencil :size="15" aria-hidden="true" />
                    <span>Editar</span>
                </button>
            </SheetFooter>
        </SheetContent>
    </Sheet>
</template>

<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Beaker } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import type { SampleCodeOption } from '@/components/HealthScanner.vue';
import HealthScanner from '@/components/HealthScanner.vue';
import { Badge } from '@/components/ui/badge';
import { dashboard } from '@/routes';
import { index as healthScannerIndexRoute } from '@/routes/health-scanner';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Escáner Clínico',
                href: healthScannerIndexRoute().url,
            },
        ],
    }),
});

const props = withDefaults(
    defineProps<{
        sampleCodes?: SampleCodeOption[];
    }>(),
    {
        sampleCodes: () => [],
    },
);
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 py-4">
        <Head title="Escáner Clínico" />

        <div class="d-flex flex-column gap-4">
            <div
                class="d-flex flex-column flex-md-row align-items-md-center justify-content-md-between gap-2"
            >
                <Heading
                    title="Escáner Clínico Híbrido (Códigos de Barras / QR / GS1)"
                    description="Captura mediante lector físico HID o cámara trasera con validación de pacientes, insumos, vencimientos y muestras."
                />
                <Badge
                    variant="secondary"
                    class="d-inline-flex align-items-center gap-1 align-self-start align-self-md-center"
                >
                    <Beaker :size="14" aria-hidden="true" />
                    <span>Experimental · HID + GS1</span>
                </Badge>
            </div>

            <HealthScanner :sample-codes="props.sampleCodes" />
        </div>
    </div>
</template>

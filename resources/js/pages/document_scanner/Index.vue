<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { Beaker } from '@lucide/vue';
import type { OcrPresetOption } from '@/components/document_scanner/DocumentScanner.vue';
import DocumentScanner from '@/components/document_scanner/DocumentScanner.vue';
import Heading from '@/components/Heading.vue';
import { Badge } from '@/components/ui/badge';
import { dashboard } from '@/routes';
import { index as documentScannerIndexRoute } from '@/routes/document-scanner';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Escáner OCR',
                href: documentScannerIndexRoute().url,
            },
        ],
    }),
});

const props = withDefaults(
    defineProps<{
        presets?: OcrPresetOption[];
    }>(),
    {
        presets: () => [],
    },
);
</script>

<template>
    <div class="container-xxl px-3 px-sm-4 py-4">
        <Head title="Escáner OCR" />

        <div class="d-flex flex-column gap-4">
            <div
                class="d-flex flex-column flex-md-row align-items-md-center justify-content-md-between gap-2"
            >
                <Heading
                    title="Escáner OCR de Documentos"
                    description="Digitaliza órdenes médicas, cédulas y archivos PDF con configuraciones preestablecidas en español."
                />
                <Badge
                    variant="secondary"
                    class="d-inline-flex align-items-center gap-1 align-self-start align-self-md-center"
                >
                    <Beaker :size="14" aria-hidden="true" />
                    <span>Experimental · Tesseract OCR (spa)</span>
                </Badge>
            </div>

            <DocumentScanner :presets="props.presets" />
        </div>
    </div>
</template>

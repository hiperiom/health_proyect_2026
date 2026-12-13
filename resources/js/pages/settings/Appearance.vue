<script setup lang="ts">
import { Head, usePage } from '@inertiajs/vue3';
import { Palette } from '@lucide/vue';
import { computed } from 'vue';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { useClinicalTheme } from '@/composables/useClinicalTheme';
import { edit } from '@/routes/appearance';

const page = usePage();
const isSuperuser = computed<boolean>(() =>
    Boolean(
        (page.props.auth as { isSuperuser?: boolean } | undefined)?.isSuperuser,
    ),
);

const { activePrimaryHex, activeThemeName, openCustomizer } =
    useClinicalTheme();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Configuración de apariencia',
                href: edit(),
            },
        ],
    },
});
</script>

<template>
    <div class="space-y-6">
        <Head title="Configuración de apariencia" />

        <Heading
            variant="small"
            title="Configuración de apariencia"
            description="Actualiza la configuración de apariencia de tu cuenta"
        />
        <AppearanceTabs />

        <div v-if="isSuperuser" class="card mt-4">
            <div
                class="card-body d-flex align-items-center justify-content-between flex-wrap gap-3"
            >
                <div>
                    <div class="d-flex align-items-center gap-2">
                        <span
                            class="clinic-theme-swatch-dot"
                            :style="{ backgroundColor: activePrimaryHex }"
                            aria-hidden="true"
                        />
                        <span class="clinic-text-base fw-semibold">
                            Tema clínico activo: {{ activeThemeName }}
                        </span>
                    </div>
                    <p class="clinic-text-sm text-body-secondary mt-1 mb-0">
                        El selector Claro / Oscuro / Sistema aplica al tema
                        Clínico Turquesa por defecto. Puedes elegir otra paleta
                        hospitalaria o crear colores propios.
                    </p>
                </div>
                <button
                    type="button"
                    class="btn btn-outline-primary btn-sm d-inline-flex align-items-center gap-2"
                    @click="openCustomizer"
                >
                    <Palette :size="15" aria-hidden="true" />
                    <span>Personalizar tema clínico</span>
                </button>
            </div>
        </div>
    </div>
</template>

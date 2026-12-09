<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import AppearanceTabs from '@/components/AppearanceTabs.vue';
import Heading from '@/components/Heading.vue';
import { edit } from '@/routes/appearance';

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
    </div>
</template>

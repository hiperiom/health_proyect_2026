<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            { title: 'Laboratorio Clínico', href: '/clinical-laboratory' },
        ],
    }),
});
</script>

<template>
    <div class="flex flex-1 flex-col px-4 py-6 sm:px-6">
        <Head title="Laboratorio Clínico" />
        <h1 class="text-2xl font-semibold tracking-tight text-foreground">
            Laboratorio Clínico
        </h1>
    </div>
</template>

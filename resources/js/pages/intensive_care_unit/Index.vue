<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            { title: 'Unidad de Cuidados Intensivos (UCI)', href: '/intensive-care-unit' },
        ],
    }),
});
</script>

<template>
    <div class="flex flex-1 flex-col px-4 py-6 sm:px-6">
        <Head title="Unidad de Cuidados Intensivos (UCI)" />
        <h1 class="text-2xl font-semibold tracking-tight text-foreground">
            Unidad de Cuidados Intensivos (UCI)
        </h1>
    </div>
</template>

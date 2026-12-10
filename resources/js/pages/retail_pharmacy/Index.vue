<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            { title: 'Farmacia Venta al Público', href: '/retail-pharmacy' },
        ],
    }),
});
</script>

<template>
    <div class="flex flex-1 flex-col px-4 py-6 sm:px-6">
        <Head title="Farmacia Venta al Público" />
        <h1 class="text-2xl font-semibold tracking-tight text-foreground">
            Farmacia Venta al Público
        </h1>
    </div>
</template>

<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            { title: 'Auditoría de Cuentas Médicas', href: '/medical-billing-audit' },
        ],
    }),
});
</script>

<template>
    <div class="flex flex-1 flex-col px-4 py-6 sm:px-6">
        <Head title="Auditoría de Cuentas Médicas" />
        <h1 class="text-2xl font-semibold tracking-tight text-foreground">
            Auditoría de Cuentas Médicas
        </h1>
    </div>
</template>

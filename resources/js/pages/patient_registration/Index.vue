<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            { title: 'Registro de Pacientes', href: '/patient-registration' },
        ],
    }),
});
</script>

<template>
    <div class="flex flex-1 flex-col px-4 py-6 sm:px-6">
        <Head title="Registro de Pacientes" />
        <h1 class="text-2xl font-semibold tracking-tight text-foreground">
            Registro de Pacientes
        </h1>
    </div>
</template>

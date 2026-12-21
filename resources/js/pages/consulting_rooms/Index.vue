<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { index as healthCentersIndex } from '@/routes/health-centers';
</script>

<template>
    <div class="hc-workspace">
        <Head title="Consultorios — Centros de Salud" />
        <div class="hc-panel p-4">
            <h1 class="clinic-text-page fw-semibold mb-2">
                Módulo consolidado en Centros de Salud
            </h1>
            <p class="clinic-text-base text-body-secondary mb-3">
                La gestión de consultorios, cubículos y laboratorios ahora se
                realiza desde el módulo unificado de Centros de Salud.
            </p>
            <Link
                :href="`${healthCentersIndex().url}?tab=spaces&space_type=office`"
                class="btn btn-primary"
            >
                Ir a Centros de Salud
            </Link>
        </div>
    </div>
</template>

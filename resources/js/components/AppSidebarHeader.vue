<script setup lang="ts">
import type { BreadcrumbItem } from '@/types';
import Header from './Header.vue';

withDefaults(
    defineProps<{
        breadcrumbs?: BreadcrumbItem[];
    }>(),
    {
        breadcrumbs: () => [],
    },
);
</script>

<template>
    <Header :breadcrumbs="breadcrumbs" />
</template>

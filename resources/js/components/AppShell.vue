<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import AppBackground from '@/components/AppBackground.vue';
import { SidebarProvider } from '@/components/ui/sidebar';
import type { AppVariant } from '@/types';

type Props = {
    variant?: AppVariant;
};

withDefaults(defineProps<Props>(), {
    variant: 'sidebar',
});

const isOpen = usePage().props.sidebarOpen;
</script>

<template>
    <div class="position-relative min-vh-100 w-100">
        <AppBackground />

        <div
            v-if="variant === 'header'"
            class="clinic-shell-layer d-flex flex-column min-vh-100 w-100"
        >
            <slot />
        </div>
        <SidebarProvider
            v-else
            :default-open="isOpen"
            class="clinic-shell-layer"
        >
            <slot />
        </SidebarProvider>
    </div>
</template>

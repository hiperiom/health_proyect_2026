<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';

const page = usePage();
const appName = computed(() => (page.props.name as string) || 'MedicalApp');
</script>

<template>
    <div class="flex items-center gap-2.5 group-data-[collapsible=icon]:gap-0">
        <div
            class="flex size-8 shrink-0 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs"
        >
            <AppLogoIcon class="size-4.5" />
        </div>
        <span
            class="clinic-sidebar-collapsed-hide truncate text-base font-semibold tracking-tight text-foreground"
        >
            {{ appName }}
        </span>
    </div>
</template>

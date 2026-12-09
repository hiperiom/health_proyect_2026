<script setup lang="ts">
import PageTransition from '@/components/PageTransition.vue';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div class="min-h-svh w-full bg-[#f6fbfb]">
        <PageTransition :fill="false">
            <slot />
        </PageTransition>
    </div>
</template>

<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import PageTransition from '@/components/PageTransition.vue';
import { home } from '@/routes';

defineProps<{
    title?: string;
    description?: string;
}>();
</script>

<template>
    <div
        class="flex min-h-svh flex-col items-center justify-center gap-6 bg-background p-6 md:p-10"
    >
        <div class="w-full max-w-sm">
            <PageTransition :fill="false">
                <div class="flex flex-col gap-8">
                    <div class="flex flex-col items-center gap-4">
                        <Link
                            :href="home()"
                            class="inline-flex items-center font-medium"
                        >
                            <AppLogo variant="stacked" />
                        </Link>
                        <div class="space-y-1.5 text-center">
                            <h1 class="text-2xl font-semibold tracking-tight text-foreground">
                                {{ title }}
                            </h1>
                            <p class="text-center text-sm text-muted-foreground">
                                {{ description }}
                            </p>
                        </div>
                    </div>
                    <slot />
                </div>
            </PageTransition>
        </div>
    </div>
</template>

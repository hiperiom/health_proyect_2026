<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import PageTransition from '@/components/PageTransition.vue';
import { home } from '@/routes';

const page = usePage();
const appName = computed(() => (page.props.name as string) || 'MedicalApp');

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
                            class="inline-flex items-center gap-2.5 font-medium"
                        >
                            <span
                                class="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground shadow-xs"
                            >
                                <AppLogoIcon class="size-5" />
                            </span>
                            <span class="text-base font-semibold tracking-tight text-foreground">
                                {{ appName }}
                            </span>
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

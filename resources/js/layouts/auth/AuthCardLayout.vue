<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import PageTransition from '@/components/PageTransition.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
        <div class="page-enter flex w-full max-w-md flex-col gap-6">
            <Link
                :href="home()"
                class="inline-flex items-center gap-2.5 self-center font-medium"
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

            <div class="flex flex-col gap-6">
                <Card class="rounded-xl border-border bg-card shadow-sm">
                    <CardHeader class="px-8 pt-8 pb-0 text-center sm:px-10">
                        <CardTitle class="text-xl font-semibold tracking-tight text-foreground">
                            {{ title }}
                        </CardTitle>
                        <CardDescription class="text-muted-foreground">
                            {{ description }}
                        </CardDescription>
                    </CardHeader>
                    <CardContent class="px-8 py-8 sm:px-10">
                        <PageTransition :fill="false">
                            <slot />
                        </PageTransition>
                    </CardContent>
                </Card>
            </div>
        </div>
    </div>
</template>

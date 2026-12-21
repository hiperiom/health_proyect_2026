<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import AppLogo from '@/components/AppLogo.vue';
import PageTransition from '@/components/PageTransition.vue';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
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
        <div class="page-enter flex w-full max-w-md flex-col gap-6">
            <Link
                :href="home()"
                class="inline-flex items-center self-center font-medium"
            >
                <AppLogo variant="compact" />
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

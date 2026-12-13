<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { Calendar, HeartPulse, Users } from '@lucide/vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import PageTransition from '@/components/PageTransition.vue';
import { useAppName } from '@/composables/useAppName';
import { home } from '@/routes';

const { appName: name } = useAppName();

defineProps<{
    title?: string;
    description?: string;
    brandingTitle?: string;
    brandingSubtitle?: string;
}>();
</script>

<template>
    <div class="relative min-h-dvh bg-background">
        <div
            class="relative z-10 flex min-h-dvh items-center justify-center p-4 sm:p-6 lg:p-8"
        >
            <div
                class="page-enter flex w-full max-w-4xl overflow-hidden rounded-2xl border border-border bg-card shadow-lg"
            >
                <div
                    class="hidden w-5/12 flex-col justify-between bg-primary p-10 text-primary-foreground lg:flex"
                >
                    <div class="space-y-8">
                        <Link :href="home()" class="inline-flex items-center gap-2.5">
                            <span
                                class="flex size-9 items-center justify-center rounded-lg border border-primary-foreground/25 bg-primary-foreground/10"
                            >
                                <AppLogoIcon class="size-5" />
                            </span>
                            <span class="text-lg font-semibold tracking-tight">{{
                                name
                            }}</span>
                        </Link>

                        <div class="space-y-3">
                            <h2
                                class="text-2xl leading-snug font-semibold tracking-tight"
                            >
                                {{
                                    brandingTitle ||
                                    'Bienvenido a tu centro de salud digital'
                                }}
                            </h2>
                            <p class="text-sm leading-relaxed opacity-90">
                                {{
                                    brandingSubtitle ||
                                    'Gestiona usuarios, roles clínicos y el seguimiento asistencial desde una plataforma unificada.'
                                }}
                            </p>
                        </div>
                    </div>

                    <ul
                        class="space-y-3 border-t border-primary-foreground/20 pt-6 text-sm opacity-95"
                    >
                        <li class="flex items-center gap-3">
                            <Users class="size-4 shrink-0" />
                            <span>Gestión integral de personal y pacientes</span>
                        </li>
                        <li class="flex items-center gap-3">
                            <Calendar class="size-4 shrink-0" />
                            <span>Control de accesos y módulos por rol</span>
                        </li>
                        <li class="flex items-center gap-3">
                            <HeartPulse class="size-4 shrink-0" />
                            <span>Trazabilidad clínica y auditoría segura</span>
                        </li>
                    </ul>
                </div>

                <div class="w-full bg-card p-8 sm:p-10 lg:w-7/12">
                    <PageTransition :fill="false">
                        <div
                            class="mx-auto flex w-full max-w-sm flex-col justify-center"
                        >
                            <div class="mb-6 flex items-center gap-2.5 lg:hidden">
                                <span
                                    class="flex size-8 items-center justify-center rounded-lg bg-primary text-primary-foreground"
                                >
                                    <AppLogoIcon class="size-4" />
                                </span>
                                <span
                                    class="text-base font-semibold tracking-tight text-foreground"
                                >
                                    {{ name }}
                                </span>
                            </div>
                            <div v-if="title" class="mb-6 space-y-1">
                                <h1
                                    class="text-2xl font-semibold tracking-tight text-foreground"
                                >
                                    {{ title }}
                                </h1>
                                <p
                                    v-if="description"
                                    class="text-sm text-muted-foreground"
                                >
                                    {{ description }}
                                </p>
                            </div>
                            <slot />
                        </div>
                    </PageTransition>
                </div>
            </div>
        </div>
    </div>
</template>

<script setup lang="ts">
import { Head, Link, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import { Button } from '@/components/ui/button';
import { dashboard, login, register } from '@/routes';

const page = usePage();
const isAuthenticated = computed(() =>
    Boolean(
        (page.props.auth as { user?: { id?: number } | null } | undefined)
            ?.user,
    ),
);
</script>

<template>
    <div
        class="page-enter flex min-h-dvh flex-col items-center justify-center bg-background p-6 text-foreground"
    >
        <Head title="Inicio" />

        <div class="app-surface-card w-full max-w-md space-y-6 p-8 text-center">
            <div class="flex justify-center">
                <AppLogo variant="stacked" />
            </div>

            <div class="space-y-2">
                <h1 class="text-2xl font-semibold tracking-tight text-foreground">
                    Plataforma de gestión clínica
                </h1>
                <p class="text-sm text-muted-foreground">
                    Accede con tu cuenta para gestionar usuarios, roles y
                    operaciones del sistema.
                </p>
            </div>

            <div class="flex flex-col gap-3 sm:flex-row sm:justify-center">
                <Button v-if="isAuthenticated" as-child>
                    <Link :href="dashboard()">Ir al panel principal</Link>
                </Button>
                <template v-else>
                    <Button as-child>
                        <Link :href="login()">Iniciar sesión</Link>
                    </Button>
                    <Button variant="outline" as-child>
                        <Link :href="register()">Crear cuenta</Link>
                    </Button>
                </template>
            </div>
        </div>
    </div>
</template>

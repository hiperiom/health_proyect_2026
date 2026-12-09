<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import { Mail } from '@lucide/vue';
import InputError from '@/components/InputError.vue';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Spinner } from '@/components/ui/spinner';
import { login } from '@/routes';
import { email } from '@/routes/password';

defineOptions({
    layout: {
        title: 'Recuperar contraseña',
        description: 'Ingresa tu correo para recibir un enlace de restablecimiento',
        brandingTitle: 'Bienvenido a tu centro de salud digital',
        brandingSubtitle:
            'Gestiona usuarios, roles clínicos y el seguimiento asistencial desde una plataforma unificada.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <div class="space-y-6">
        <Head title="Recuperar contraseña" />

        <div
            v-if="status"
            class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-center text-sm font-medium text-emerald-700 dark:border-emerald-900/50 dark:bg-emerald-950/50 dark:text-emerald-300"
        >
            {{ status }}
        </div>

        <Form v-bind="email.form()" v-slot="{ errors, processing }">
            <div class="grid gap-2">
                <Label for="email">Correo electrónico</Label>
                <div class="relative">
                    <Mail
                        class="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="email"
                        type="email"
                        name="email"
                        autocomplete="email"
                        autofocus
                        placeholder="tu@correo.com"
                        class="pl-10"
                    />
                </div>
                <InputError :message="errors.email" />
            </div>

            <div class="my-6 flex items-center justify-start">
                <Button
                    class="w-full"
                    :disabled="processing"
                    data-test="email-password-reset-link-button"
                >
                    <Spinner v-if="processing" />
                    Enviar enlace de recuperación
                </Button>
            </div>
        </Form>

        <div class="text-center text-sm text-muted-foreground">
            <span>¿Ya recordaste tu contraseña? </span>
            <TextLink
                :href="login()"
                class="font-medium text-primary hover:text-primary/80"
            >
                Inicia sesión
            </TextLink>
        </div>
    </div>
</template>

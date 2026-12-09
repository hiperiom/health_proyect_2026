<script setup lang="ts">
import { Form, Head } from '@inertiajs/vue3';
import TextLink from '@/components/TextLink.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { logout } from '@/routes';
import { send } from '@/routes/verification';

defineOptions({
    layout: {
        title: 'Verifica tu correo electrónico',
        description:
            'Confirma tu dirección de correo haciendo clic en el enlace que te enviamos.',
    },
});

defineProps<{
    status?: string;
}>();
</script>

<template>
    <div>
        <Head title="Verificación de correo" />

        <div
            v-if="status === 'verification-link-sent'"
            class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-center text-sm font-medium text-emerald-700 dark:border-emerald-900/50 dark:bg-emerald-950/50 dark:text-emerald-300"
        >
            Se ha enviado un nuevo enlace de verificación a tu dirección de
            correo electrónico.
        </div>

        <Form
            v-bind="send.form()"
            class="space-y-6 text-center"
            v-slot="{ processing }"
        >
            <Button :disabled="processing" variant="outline" class="w-full">
                <Spinner v-if="processing" />
                Reenviar correo de verificación
            </Button>

            <TextLink
                :href="logout()"
                as="button"
                class="mx-auto block text-sm"
            >
                Cerrar sesión
            </TextLink>
        </Form>
    </div>
</template>

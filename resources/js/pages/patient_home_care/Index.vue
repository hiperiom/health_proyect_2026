<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { HeartPulse } from '@lucide/vue';
import Heading from '@/components/Heading.vue';
import HomeCareConversationCard from '@/components/home_care/HomeCareConversationCard.vue';
import { dashboard } from '@/routes';
import { index as patientDashboardIndexRoute } from '@/routes/patient-dashboard';
import { index as patientHomeCareIndexRoute } from '@/routes/patient-dashboard/home-care';
import type { HomeCareConversationSummary } from '@/types/home_care';

defineProps<{
    conversations: HomeCareConversationSummary[];
}>();

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            {
                title: 'Dashboard Pacientes',
                href: patientDashboardIndexRoute().url,
            },
            {
                title: 'Atención Domiciliaria',
                href: patientHomeCareIndexRoute().url,
            },
        ],
    }),
});
</script>

<template>
    <div class="crud-page space-y-5 pb-6">
        <Head title="Atención Domiciliaria" />

        <Heading
            variant="page"
            title="Atención Domiciliaria"
            description="Consulta el chat de seguimiento con el médico que activó tu atención domiciliaria."
        />

        <section
            v-if="conversations.length > 0"
            aria-label="Conversaciones domiciliarias activas"
            class="space-y-3"
        >
            <h2 class="text-sm font-semibold text-foreground">
                Conversaciones activas
            </h2>
            <HomeCareConversationCard
                v-for="conversation in conversations"
                :key="conversation.id"
                :conversation="conversation"
                viewer-role="patient"
            />
        </section>

        <section
            v-else
            class="app-surface-card flex flex-col items-center gap-3 px-6 py-12 text-center"
        >
            <span
                class="flex size-12 items-center justify-center rounded-full bg-primary/10 text-primary"
            >
                <HeartPulse class="size-6" />
            </span>
            <div class="max-w-lg space-y-1">
                <h2 class="text-base font-semibold text-foreground">
                    No tienes una atención domiciliaria activa
                </h2>
                <p class="text-sm leading-relaxed text-muted-foreground">
                    El chat aparecerá aquí cuando tu médico active el servicio.
                    No puedes iniciar ni activar una atención desde este módulo.
                </p>
            </div>
        </section>
    </div>
</template>

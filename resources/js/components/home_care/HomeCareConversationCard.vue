<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { ArrowRight, MessageSquare } from '@lucide/vue';
import { computed } from 'vue';
import { Button } from '@/components/ui/button';
import { show as showForDoctor } from '@/routes/home-care/conversations';
import { show as showForPatient } from '@/routes/patient-dashboard/home-care';
import type { HomeCareConversationSummary } from '@/types/home_care';

const props = defineProps<{
    conversation: HomeCareConversationSummary;
    viewerRole: 'patient' | 'doctor';
}>();

const contactName = computed(() =>
    props.viewerRole === 'patient'
        ? props.conversation.doctorName
        : props.conversation.patientName,
);

const conversationHref = computed(() =>
    props.viewerRole === 'patient'
        ? showForPatient.url({ conversation: props.conversation.id })
        : showForDoctor.url({ conversation: props.conversation.id }),
);
</script>

<template>
    <article
        class="app-surface-card flex flex-col gap-4 p-4 sm:flex-row sm:items-center sm:justify-between"
    >
        <div class="min-w-0 space-y-1">
            <h3 class="truncate text-sm font-semibold text-foreground">
                {{ contactName }}
            </h3>
            <p class="line-clamp-2 text-xs text-muted-foreground">
                <template v-if="conversation.latestMessage">
                    <span class="font-medium text-foreground/80">
                        {{ conversation.latestMessage.senderName }}:
                    </span>
                    {{ conversation.latestMessage.body }}
                </template>
                <span v-else>Chat activado. Aún no hay mensajes.</span>
            </p>
        </div>

        <Button as-child variant="outline" size="sm" class="shrink-0">
            <Link :href="conversationHref">
                Abrir chat
                <MessageSquare class="size-3.5" />
                <ArrowRight class="size-3.5" />
            </Link>
        </Button>
    </article>
</template>

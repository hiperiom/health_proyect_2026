<script setup lang="ts">
import { Head, Link, useForm, usePage, usePoll } from '@inertiajs/vue3';
import { ArrowLeft, Send } from '@lucide/vue';
import { computed, nextTick, onMounted, ref, watch } from 'vue';
import { Button } from '@/components/ui/button';
import { index as homeCareIndexRoute } from '@/routes/home-care';
import { store as storeDoctorMessage } from '@/routes/home-care/conversations/messages';
import { index as patientHomeCareIndexRoute } from '@/routes/patient-dashboard/home-care';
import { store as storePatientMessage } from '@/routes/patient-dashboard/home-care/messages';
import type { HomeCareConversationDetails } from '@/types/home_care';

const props = defineProps<{
    conversation: HomeCareConversationDetails;
    viewerRole: 'patient' | 'doctor';
}>();

type ChatPageProps = {
    auth?: {
        user?: {
            id?: number;
        } | null;
    };
};

const page = usePage<ChatPageProps>();
const messageList = ref<HTMLDivElement | null>(null);
const form = useForm({ body: '' });

const contactName = computed(() =>
    props.viewerRole === 'patient'
        ? props.conversation.doctorName
        : props.conversation.patientName,
);
const backHref = computed(() =>
    props.viewerRole === 'patient'
        ? patientHomeCareIndexRoute().url
        : homeCareIndexRoute().url,
);
const messageStoreHref = computed(() =>
    props.viewerRole === 'patient'
        ? storePatientMessage.url({ conversation: props.conversation.id })
        : storeDoctorMessage.url({ conversation: props.conversation.id }),
);
const isOpen = computed(() => props.conversation.status === 'active');

usePoll(5000, {
    only: ['conversation'],
});

function isOwnMessage(senderUserId: number): boolean {
    return senderUserId === page.props.auth?.user?.id;
}

function formatTimestamp(timestamp: string | null): string {
    if (!timestamp) {
        return '';
    }

    return new Intl.DateTimeFormat('es', {
        dateStyle: 'short',
        timeStyle: 'short',
    }).format(new Date(timestamp));
}

async function scrollToLatestMessage(): Promise<void> {
    await nextTick();
    if (messageList.value) {
        messageList.value.scrollTop = messageList.value.scrollHeight;
    }
}

function sendMessage(): void {
    form.post(messageStoreHref.value, {
        preserveScroll: true,
        onSuccess: () => form.reset('body'),
    });
}

watch(
    () => props.conversation.messages.length,
    () => scrollToLatestMessage(),
);

onMounted(() => {
    scrollToLatestMessage();
});
</script>

<template>
    <div class="crud-page space-y-5 pb-6">
        <Head :title="`Chat con ${contactName}`" />

        <div class="flex items-start gap-3">
            <Button as-child variant="outline" size="icon" aria-label="Volver">
                <Link :href="backHref">
                    <ArrowLeft class="size-4" />
                </Link>
            </Button>
            <div class="min-w-0">
                <h1 class="truncate text-lg font-semibold text-foreground">
                    Chat con {{ contactName }}
                </h1>
                <p class="text-sm text-muted-foreground">
                    Atención domiciliaria ·
                    {{ isOpen ? 'Activa' : 'Cerrada' }}
                </p>
            </div>
        </div>

        <section class="app-surface-card overflow-hidden">
            <div
                ref="messageList"
                role="log"
                aria-live="polite"
                aria-relevant="additions"
                class="flex max-h-[58vh] min-h-64 flex-col gap-3 overflow-y-auto p-4 sm:p-6"
            >
                <p
                    v-if="conversation.messages.length === 0"
                    class="m-auto text-sm text-muted-foreground"
                >
                    Aún no hay mensajes. Puedes escribirle al médico aquí.
                </p>

                <article
                    v-for="message in conversation.messages"
                    :key="message.id"
                    class="flex w-full"
                    :class="
                        isOwnMessage(message.senderUserId)
                            ? 'justify-end'
                            : 'justify-start'
                    "
                >
                    <div
                        class="max-w-[85%] space-y-1 rounded-xl px-4 py-3 sm:max-w-[70%]"
                        :class="
                            isOwnMessage(message.senderUserId)
                                ? 'bg-primary text-primary-foreground'
                                : 'bg-muted text-foreground'
                        "
                    >
                        <div class="flex items-center justify-between gap-4 text-[11px] opacity-80">
                            <span class="font-semibold">{{ message.senderName }}</span>
                            <time>{{ formatTimestamp(message.createdAt) }}</time>
                        </div>
                        <p class="whitespace-pre-wrap break-words text-sm leading-relaxed">
                            {{ message.body }}
                        </p>
                    </div>
                </article>
            </div>

            <form
                class="border-t border-border p-4 sm:p-5"
                @submit.prevent="sendMessage"
            >
                <p
                    v-if="!isOpen"
                    role="status"
                    class="text-sm text-muted-foreground"
                >
                    Esta conversación está cerrada y ya no admite mensajes.
                </p>
                <template v-else>
                    <label
                        for="home-care-message"
                        class="mb-2 block text-sm font-medium text-foreground"
                    >
                        Escribe un mensaje
                    </label>
                    <div class="flex items-end gap-3">
                        <textarea
                            id="home-care-message"
                            v-model="form.body"
                            rows="3"
                            maxlength="4000"
                            :disabled="form.processing"
                            placeholder="Escribe aquí tu mensaje..."
                            class="min-h-20 flex-1 resize-y rounded-lg border border-input bg-background px-3 py-2 text-sm text-foreground outline-none focus-visible:ring-2 focus-visible:ring-ring disabled:cursor-not-allowed disabled:opacity-60"
                        />
                        <Button
                            type="submit"
                            :disabled="form.processing || !form.body.trim()"
                            aria-label="Enviar mensaje"
                        >
                            <Send class="size-4" />
                            <span class="hidden sm:inline">Enviar</span>
                        </Button>
                    </div>
                    <p
                        v-if="form.errors.body"
                        role="alert"
                        class="mt-2 text-sm text-destructive"
                    >
                        {{ form.errors.body }}
                    </p>
                    <p class="mt-2 text-xs text-muted-foreground">
                        Este chat no sustituye la atención de una emergencia médica.
                    </p>
                </template>
            </form>
        </section>
    </div>
</template>

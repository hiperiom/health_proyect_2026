<script setup lang="ts">
import type { TimelineAddendumItem } from '@/types/clinical_timeline';
import { History, Lock } from '@lucide/vue';

defineProps<{
    addenda: TimelineAddendumItem[];
}>();

function formatDate(iso: string | null): string {
    if (!iso) {
        return '—';
    }
    try {
        return new Date(iso).toLocaleString('es-VE', {
            day: '2-digit',
            month: 'short',
            year: 'numeric',
            hour: '2-digit',
            minute: '2-digit',
        });
    } catch {
        return iso;
    }
}
</script>

<template>
    <div v-if="addenda.length > 0" class="d-flex flex-column gap-2 mt-3">
        <div class="d-flex align-items-center gap-2 clinic-text-xs fw-semibold text-warning-emphasis">
            <History :size="14" aria-hidden="true" />
            <span>Adendas / Enmiendas ({{ addenda.length }})</span>
        </div>

        <div
            v-for="item in addenda"
            :key="item.id"
            class="ct-addendum-item"
        >
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-1">
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">
                    {{ item.reason_label }} · {{ item.addendum_code }}
                </span>
                <span class="clinic-text-xs text-body-secondary">
                    {{ formatDate(item.signed_at) }}
                </span>
            </div>
            <p class="mb-1 clinic-text-sm text-body">{{ item.content }}</p>
            <div class="d-flex flex-wrap align-items-center gap-2 clinic-text-xs text-body-secondary">
                <Lock :size="12" aria-hidden="true" />
                <span>{{ item.author_name }} ({{ item.author_role }})</span>
                <span class="font-monospace">SHA: {{ item.signature_hash_short }}…</span>
            </div>
        </div>
    </div>
</template>

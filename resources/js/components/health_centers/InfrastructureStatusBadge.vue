<script setup lang="ts">
import { Ban, CheckCircle2, Lock, PauseCircle } from '@lucide/vue';
import { computed } from 'vue';
import type { BlockingAncestor, EffectiveStatus } from '@/types/health_centers';

const props = defineProps<{
    effectiveStatus: EffectiveStatus;
    blockingAncestor?: BlockingAncestor | null;
    compact?: boolean;
}>();

const label = computed<string>(() => {
    switch (props.effectiveStatus) {
        case 'active':
            return 'Activo';
        case 'inactive_self':
            return 'Inactivo';
        case 'blocked_by_parent':
            return props.compact
                ? 'Bloqueado por padre'
                : 'Inactivo por padre desactivado';
        case 'inactive_and_blocked':
            return props.compact
                ? 'Inactivo y bloqueado'
                : 'Inactivo (y padre desactivado)';
    }
});

const titleAttr = computed<string>(() => {
    if (!props.blockingAncestor) {
        return label.value;
    }

    const ancestorLabel =
        props.blockingAncestor.type === 'health_center'
            ? 'el centro de salud'
            : props.blockingAncestor.type === 'branch'
              ? 'la sucursal'
              : 'el piso';

    return `${label.value}: ${ancestorLabel} «${props.blockingAncestor.name}» está desactivado.`;
});
</script>

<template>
    <span
        class="hc-status-badge"
        :class="`hc-status-badge--${effectiveStatus}`"
        :title="titleAttr"
    >
        <CheckCircle2
            v-if="effectiveStatus === 'active'"
            :size="13"
            aria-hidden="true"
        />
        <PauseCircle
            v-else-if="effectiveStatus === 'inactive_self'"
            :size="13"
            aria-hidden="true"
        />
        <Lock
            v-else-if="effectiveStatus === 'blocked_by_parent'"
            :size="13"
            aria-hidden="true"
        />
        <Ban v-else :size="13" aria-hidden="true" />
        <span>{{ label }}</span>
    </span>
</template>

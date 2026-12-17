<script setup lang="ts">
import { computed } from 'vue';
import { sanitizeClientRichText } from '@/lib/richText';

const props = withDefaults(
    defineProps<{
        content?: string | null;
        emptyText?: string;
        compact?: boolean;
    }>(),
    {
        content: null,
        emptyText: '',
        compact: false,
    },
);

const sanitizedHtml = computed(() => sanitizeClientRichText(props.content));
</script>

<template>
    <div
        v-if="sanitizedHtml"
        class="clinic-richtext-content"
        :class="{ 'is-compact': compact }"
        v-html="sanitizedHtml"
    />
    <span v-else-if="emptyText" class="clinic-richtext-empty">{{
        emptyText
    }}</span>
</template>

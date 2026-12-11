<script setup lang="ts">
import { useSlots } from 'vue';

type Props = {
    title: string;
    description?: string;
    variant?: 'default' | 'small' | 'page';
    as?: 'h1' | 'h2' | 'h3';
};

withDefaults(defineProps<Props>(), {
    variant: 'default',
});

const slots = useSlots();
</script>

<template>
    <header
        :class="
            variant === 'small'
                ? 'd-flex flex-column gap-1'
                : variant === 'page'
                  ? 'd-flex flex-column gap-1'
                  : 'd-flex flex-column gap-1 mb-4'
        "
    >
        <div
            v-if="slots['title-aside']"
            class="d-flex flex-wrap align-items-center gap-2"
        >
            <component
                :is="as ?? (variant === 'page' ? 'h1' : 'h2')"
                :class="
                    variant === 'small'
                        ? 'clinic-text-title fw-semibold mb-0 text-body'
                        : variant === 'page'
                          ? 'clinic-text-page fw-semibold mb-0 text-body'
                          : 'clinic-text-section fw-semibold mb-0 text-body'
                "
            >
                {{ title }}
            </component>
            <slot name="title-aside" />
        </div>
        <component
            v-else
            :is="as ?? (variant === 'page' ? 'h1' : 'h2')"
            :class="
                variant === 'small'
                    ? 'clinic-text-title fw-semibold mb-0 text-body'
                    : variant === 'page'
                      ? 'clinic-text-page fw-semibold mb-0 text-body'
                      : 'clinic-text-section fw-semibold mb-0 text-body'
            "
        >
            {{ title }}
        </component>
        <p v-if="description" class="clinic-text-sm text-body-secondary mb-0">
            {{ description }}
        </p>
    </header>
</template>

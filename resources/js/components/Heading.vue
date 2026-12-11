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
                ? 'space-y-0.5'
                : variant === 'page'
                  ? 'space-y-1'
                  : 'mb-8 space-y-1'
        "
    >
        <div
            v-if="slots['title-aside']"
            class="flex flex-wrap items-center gap-2"
        >
            <component
                :is="as ?? (variant === 'page' ? 'h1' : 'h2')"
                :class="
                    variant === 'small'
                        ? 'text-base font-semibold tracking-tight text-foreground'
                        : variant === 'page'
                          ? 'text-2xl font-semibold tracking-tight text-foreground'
                          : 'text-xl font-semibold tracking-tight text-foreground'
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
                    ? 'text-base font-semibold tracking-tight text-foreground'
                    : variant === 'page'
                      ? 'text-2xl font-semibold tracking-tight text-foreground'
                      : 'text-xl font-semibold tracking-tight text-foreground'
            "
        >
            {{ title }}
        </component>
        <p v-if="description" class="text-sm text-muted-foreground">
            {{ description }}
        </p>
    </header>
</template>

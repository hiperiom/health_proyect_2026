<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import type { HTMLAttributes } from 'vue';
import { useAppBranding } from '@/composables/useAppBranding';
import type { AppLogoVariant } from '@/types/system_parameters';

defineOptions({
    inheritAttrs: false,
});

type Props = {
    className?: HTMLAttributes['class'];
    src?: string | null;
    variant?: AppLogoVariant | null;
    alt?: string;
    tone?: 'auto' | 'on-brand';
};

const props = withDefaults(defineProps<Props>(), {
    className: undefined,
    src: null,
    variant: null,
    alt: '',
    tone: 'auto',
});

const { branding } = useAppBranding();
const hasImageError = ref(false);

const effectiveVariant = computed<AppLogoVariant>(
    () => props.variant ?? branding.value.logo_variant,
);

const resolvedSrc = computed<string>(() => {
    if (typeof props.src === 'string' && props.src.trim() !== '') {
        return props.src.trim();
    }

    return effectiveVariant.value === 'mono'
        ? branding.value.logo_mono_url
        : branding.value.logo_color_url;
});

watch(resolvedSrc, () => {
    hasImageError.value = false;
});

const imgClasses = computed(() => [
    'clinic-brand-img',
    effectiveVariant.value === 'mono' ? 'clinic-brand-img--mono' : '',
    props.tone === 'on-brand' ? 'clinic-brand-img--on-brand' : '',
    props.className,
]);
</script>

<template>
    <img
        v-if="!hasImageError"
        :src="resolvedSrc"
        :alt="alt"
        :class="imgClasses"
        decoding="async"
        draggable="false"
        v-bind="$attrs"
        @error="hasImageError = true"
    />
    <svg
        v-else
        xmlns="http://www.w3.org/2000/svg"
        viewBox="0 0 64 64"
        fill="none"
        :class="imgClasses"
        aria-hidden="true"
        v-bind="$attrs"
    >
        <path
            d="M27 38C27 46 25 53 15 58C24 58 29 55 32 49C35 55 40 58 49 58C39 53 37 46 37 38H27Z"
            fill="currentColor"
            opacity="0.85"
        />
        <rect x="24" y="10" width="16" height="30" rx="4.5" fill="currentColor" />
        <rect x="17" y="17" width="30" height="16" rx="4.5" fill="currentColor" />
        <path
            d="M17.5 25H24.5L27.5 18.5L31.5 31.5L35.5 21L38 25H46.5"
            stroke="var(--bs-body-bg)"
            stroke-width="2.6"
            stroke-linecap="round"
            stroke-linejoin="round"
        />
    </svg>
</template>

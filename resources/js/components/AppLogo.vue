<script setup lang="ts">
import { computed } from 'vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import {
    resolveBrandingPayload,
    splitBrandTitle,
    useAppBranding,
} from '@/composables/useAppBranding';
import type { AppBranding } from '@/types/system_parameters';

type Props = {
    variant?: 'sidebar' | 'compact' | 'hero' | 'stacked';
    tone?: 'auto' | 'on-brand';
    showSubtitle?: boolean;
    collapsible?: boolean;
    brandingOverride?: Partial<AppBranding> | null;
};

const props = withDefaults(defineProps<Props>(), {
    variant: 'sidebar',
    tone: 'auto',
    showSubtitle: true,
    collapsible: false,
    brandingOverride: null,
});

const { branding: pageBranding } = useAppBranding();

const effectiveBranding = computed<AppBranding>(() => {
    if (props.brandingOverride) {
        return resolveBrandingPayload({
            ...pageBranding.value,
            ...props.brandingOverride,
        });
    }

    return pageBranding.value;
});

const titleParts = computed(() =>
    splitBrandTitle(
        effectiveBranding.value.app_name,
        effectiveBranding.value.title_accent_text,
    ),
);

const shouldShowSubtitle = computed<boolean>(
    () =>
        props.showSubtitle && effectiveBranding.value.subtitle.trim().length > 0,
);

const cssVars = computed<Record<string, string>>(() => ({
    '--clinic-brand-primary-color': effectiveBranding.value.title_primary_color,
    '--clinic-brand-accent-color': effectiveBranding.value.title_accent_color,
}));

const rootClasses = computed(() => [
    'clinic-brand',
    `clinic-brand--${props.variant}`,
    `clinic-brand--${props.tone}`,
    `clinic-brand--logo-${effectiveBranding.value.logo_variant}`,
]);

const copyClasses = computed(() => [
    'clinic-brand-copy',
    props.collapsible ? 'clinic-sidebar-collapsed-hide' : '',
]);
</script>

<template>
    <div :class="rootClasses" :style="cssVars">
        <span class="clinic-brand-emblem" aria-hidden="true">
            <AppLogoIcon
                :src="effectiveBranding.active_logo_url"
                :variant="effectiveBranding.logo_variant"
                :tone="tone"
                alt=""
            />
        </span>

        <span :class="copyClasses">
            <span class="clinic-brand-wordmark">
                <span v-if="titleParts.before" class="clinic-brand-word-primary">{{
                    titleParts.before
                }}</span>
                <span v-if="titleParts.accent" class="clinic-brand-word-accent">{{
                    titleParts.accent
                }}</span>
                <span v-if="titleParts.after" class="clinic-brand-word-primary">{{
                    titleParts.after
                }}</span>
            </span>
            <span v-if="shouldShowSubtitle" class="clinic-brand-subtitle">
                {{ effectiveBranding.subtitle }}
            </span>
        </span>
    </div>
</template>

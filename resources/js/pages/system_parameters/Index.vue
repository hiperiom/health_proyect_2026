<script setup lang="ts">
import { Head, useForm } from '@inertiajs/vue3';
import {
    AlertTriangle,
    AppWindow,
    CalendarCheck2,
    CheckCircle2,
    Clock,
    FileUp,
    HardDrive,
    ImagePlus,
    Info,
    Lock,
    Moon,
    Palette,
    PanelLeftClose,
    PanelLeftOpen,
    RotateCcw,
    Save,
    ShieldAlert,
    SlidersHorizontal,
    Sparkles,
    Sun,
    Trash2,
    UserCheck,
} from '@lucide/vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import AppLogoIcon from '@/components/AppLogoIcon.vue';
import Heading from '@/components/Heading.vue';
import { suggestAccentSegments } from '@/composables/useAppBranding';
import { index, update } from '@/routes/system-parameters';
import type {
    AppBranding,
    AppLogoVariant,
    SystemParametersPageProps,
} from '@/types';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: '/dashboard' },
            { title: 'Parámetros del Sistema', href: index().url },
        ],
    }),
});

const props = defineProps<SystemParametersPageProps>();

const MAX_LENGTH = 80;
const MIN_LENGTH = 2;
const SUBTITLE_MAX_LENGTH = 100;
const ACCENT_MAX_LENGTH = 80;
const LOGO_MAX_BYTES = 2 * 1024 * 1024;
const ALLOWED_PATTERN = /^[\p{L}\p{N}\s.\-_&/()+]+$/u;
const SUBTITLE_PATTERN = /^[\p{L}\p{N}\s.\-_&/()+·,:]*$/u;
const HEX_COLOR_PATTERN = /^#[0-9A-Fa-f]{6}$/;
const ALLOWED_LOGO_EXTENSIONS = ['png', 'jpg', 'jpeg', 'webp', 'svg'];
const FILE_SIZE_PRESETS_MB = [2, 5, 10, 15, 20];
const STORAGE_QUOTA_PRESETS_MB = [50, 100, 250, 500, 1024];
const BRAND_COLOR_PRESETS = [
    {
        label: 'Araguaney Original',
        primary: '#0F7682',
        accent: '#CE8514',
    },
    {
        label: 'Teal Clínico',
        primary: '#146C65',
        accent: '#299D8F',
    },
    {
        label: 'Azul Hospitalario',
        primary: '#075985',
        accent: '#0284C7',
    },
    {
        label: 'Esmeralda Quirúrgico',
        primary: '#0F766E',
        accent: '#D97706',
    },
];

const minFileSizeMb = computed<number>(
    () => props.parameters.min_appointment_max_file_size_mb ?? 1,
);
const maxFileSizeMb = computed<number>(
    () => props.parameters.max_appointment_max_file_size_mb ?? 20,
);
const minStorageQuotaMb = computed<number>(
    () => props.parameters.min_user_private_storage_quota_mb ?? 1,
);
const maxStorageQuotaMb = computed<number>(
    () => props.parameters.max_user_private_storage_quota_mb ?? 10240,
);

const form = useForm<{
    app_name: string;
    app_subtitle: string;
    app_title_accent_text: string;
    app_title_primary_color: string;
    app_title_accent_color: string;
    app_logo_variant: AppLogoVariant;
    logo_color: File | null;
    logo_mono: File | null;
    reset_logo_color: boolean;
    reset_logo_mono: boolean;
    appointment_max_file_size_mb: string;
    user_private_storage_quota_mb: string;
    auto_confirm_appointments: boolean;
    no_show_penalty_enabled: boolean;
}>({
    app_name: props.parameters.app_name,
    app_subtitle: props.parameters.app_subtitle,
    app_title_accent_text: props.parameters.app_title_accent_text,
    app_title_primary_color: props.parameters.app_title_primary_color,
    app_title_accent_color: props.parameters.app_title_accent_color,
    app_logo_variant: props.parameters.app_logo_variant,
    logo_color: null,
    logo_mono: null,
    reset_logo_color: false,
    reset_logo_mono: false,
    appointment_max_file_size_mb: String(
        props.parameters.appointment_max_file_size_mb,
    ),
    user_private_storage_quota_mb: String(
        props.parameters.user_private_storage_quota_mb,
    ),
    auto_confirm_appointments: props.parameters.auto_confirm_appointments,
    no_show_penalty_enabled: props.parameters.no_show_penalty_enabled,
});

const logoColorInputRef = ref<HTMLInputElement | null>(null);
const logoMonoInputRef = ref<HTMLInputElement | null>(null);
const logoColorObjectUrl = ref<string | null>(null);
const logoMonoObjectUrl = ref<string | null>(null);
const logoColorClientError = ref<string | null>(null);
const logoMonoClientError = ref<string | null>(null);
const previewThemeMode = ref<'light' | 'dark'>('light');
const previewSidebarCollapsed = ref<boolean>(false);

function revokeLogoObjectUrl(target: 'color' | 'mono'): void {
    const holder = target === 'color' ? logoColorObjectUrl : logoMonoObjectUrl;

    if (holder.value && typeof URL !== 'undefined') {
        URL.revokeObjectURL(holder.value);
    }

    holder.value = null;
}

onBeforeUnmount(() => {
    revokeLogoObjectUrl('color');
    revokeLogoObjectUrl('mono');
});

watch(
    () => [
        props.parameters.app_name,
        props.parameters.app_subtitle,
        props.parameters.app_title_accent_text,
        props.parameters.app_title_primary_color,
        props.parameters.app_title_accent_color,
        props.parameters.app_logo_variant,
        props.parameters.logo_color_url,
        props.parameters.logo_mono_url,
        props.parameters.appointment_max_file_size_mb,
        props.parameters.user_private_storage_quota_mb,
        props.parameters.auto_confirm_appointments,
        props.parameters.no_show_penalty_enabled,
    ],
    () => {
        const nextSizeString = String(
            props.parameters.appointment_max_file_size_mb,
        );
        const nextQuotaString = String(
            props.parameters.user_private_storage_quota_mb,
        );
        form.defaults({
            app_name: props.parameters.app_name,
            app_subtitle: props.parameters.app_subtitle,
            app_title_accent_text: props.parameters.app_title_accent_text,
            app_title_primary_color: props.parameters.app_title_primary_color,
            app_title_accent_color: props.parameters.app_title_accent_color,
            app_logo_variant: props.parameters.app_logo_variant,
            logo_color: null,
            logo_mono: null,
            reset_logo_color: false,
            reset_logo_mono: false,
            appointment_max_file_size_mb: nextSizeString,
            user_private_storage_quota_mb: nextQuotaString,
            auto_confirm_appointments:
                props.parameters.auto_confirm_appointments,
            no_show_penalty_enabled: props.parameters.no_show_penalty_enabled,
        });
        form.app_name = props.parameters.app_name;
        form.app_subtitle = props.parameters.app_subtitle;
        form.app_title_accent_text = props.parameters.app_title_accent_text;
        form.app_title_primary_color = props.parameters.app_title_primary_color;
        form.app_title_accent_color = props.parameters.app_title_accent_color;
        form.app_logo_variant = props.parameters.app_logo_variant;
        form.logo_color = null;
        form.logo_mono = null;
        form.reset_logo_color = false;
        form.reset_logo_mono = false;
        form.appointment_max_file_size_mb = nextSizeString;
        form.user_private_storage_quota_mb = nextQuotaString;
        form.auto_confirm_appointments =
            props.parameters.auto_confirm_appointments;
        form.no_show_penalty_enabled = props.parameters.no_show_penalty_enabled;
        revokeLogoObjectUrl('color');
        revokeLogoObjectUrl('mono');
        logoColorClientError.value = null;
        logoMonoClientError.value = null;
        form.clearErrors();
    },
);

const normalizedInput = computed<string>(() =>
    form.app_name.replace(/\s+/g, ' ').trim(),
);

const normalizedSubtitleInput = computed<string>(() =>
    form.app_subtitle.replace(/\s+/g, ' ').trim(),
);

const normalizedAccentInput = computed<string>(() =>
    form.app_title_accent_text.replace(/\s+/g, ' ').trim(),
);

const normalizedPrimaryColor = computed<string>(() =>
    form.app_title_primary_color.trim().toUpperCase(),
);

const normalizedAccentColor = computed<string>(() =>
    form.app_title_accent_color.trim().toUpperCase(),
);

const accentSuggestions = computed<string[]>(() =>
    suggestAccentSegments(normalizedInput.value),
);

const characterCount = computed<number>(() => normalizedInput.value.length);
const subtitleCharCount = computed<number>(
    () => normalizedSubtitleInput.value.length,
);

const subtitleClientError = computed<string | null>(() => {
    const val = normalizedSubtitleInput.value;

    if (val.length > SUBTITLE_MAX_LENGTH) {
        return `El subtítulo no puede superar los ${SUBTITLE_MAX_LENGTH} caracteres.`;
    }

    if (val.length > 0 && !SUBTITLE_PATTERN.test(val)) {
        return 'El subtítulo contiene caracteres no permitidos.';
    }

    return null;
});

const accentTextClientError = computed<string | null>(() => {
    const val = normalizedAccentInput.value;

    if (val.length > ACCENT_MAX_LENGTH) {
        return `El segmento resaltado no puede superar los ${ACCENT_MAX_LENGTH} caracteres.`;
    }

    if (val.length > 0 && !ALLOWED_PATTERN.test(val)) {
        return 'Solo se permiten letras, números, espacios y los símbolos . - _ & / ( ) +.';
    }

    return null;
});

const primaryColorClientError = computed<string | null>(() =>
    HEX_COLOR_PATTERN.test(normalizedPrimaryColor.value)
        ? null
        : 'Usa un código hexadecimal válido (ej. #0F7682).',
);

const accentColorClientError = computed<string | null>(() =>
    HEX_COLOR_PATTERN.test(normalizedAccentColor.value)
        ? null
        : 'Usa un código hexadecimal válido (ej. #CE8514).',
);

const activeSubtitleError = computed<string | null>(
    () => form.errors.app_subtitle ?? subtitleClientError.value,
);
const activeAccentTextError = computed<string | null>(
    () => form.errors.app_title_accent_text ?? accentTextClientError.value,
);
const activePrimaryColorError = computed<string | null>(
    () => form.errors.app_title_primary_color ?? primaryColorClientError.value,
);
const activeAccentColorError = computed<string | null>(
    () => form.errors.app_title_accent_color ?? accentColorClientError.value,
);
const activeLogoColorError = computed<string | null>(
    () => form.errors.logo_color ?? logoColorClientError.value,
);
const activeLogoMonoError = computed<string | null>(
    () => form.errors.logo_mono ?? logoMonoClientError.value,
);

const hasBrandingError = computed<boolean>(
    () =>
        props.can.updateBranding &&
        (activeSubtitleError.value !== null ||
            activeAccentTextError.value !== null ||
            activePrimaryColorError.value !== null ||
            activeAccentColorError.value !== null ||
            activeLogoColorError.value !== null ||
            activeLogoMonoError.value !== null),
);

const normalizedFileSizeInput = computed<string>(() =>
    String(form.appointment_max_file_size_mb ?? '').trim(),
);

const parsedFileSizeMb = computed<number | null>(() => {
    const raw = normalizedFileSizeInput.value;

    if (!/^\d+$/.test(raw)) {
        return null;
    }

    return Number(raw);
});

const normalizedStorageQuotaInput = computed<string>(() =>
    String(form.user_private_storage_quota_mb ?? '').trim(),
);

const parsedStorageQuotaMb = computed<number | null>(() => {
    const raw = normalizedStorageQuotaInput.value;

    if (!/^\d+$/.test(raw)) {
        return null;
    }

    return Number(raw);
});

const clientValidationError = computed<string | null>(() => {
    const value = normalizedInput.value;

    if (value.length === 0) {
        return 'El nombre de la aplicación es obligatorio.';
    }

    if (value.length < MIN_LENGTH) {
        return `El nombre de la aplicación debe tener al menos ${MIN_LENGTH} caracteres.`;
    }

    if (value.length > MAX_LENGTH) {
        return `El nombre de la aplicación no puede superar los ${MAX_LENGTH} caracteres.`;
    }

    if (!ALLOWED_PATTERN.test(value)) {
        return 'Solo se permiten letras, números, espacios y los símbolos . - _ & / ( ) +.';
    }

    return null;
});

const fileSizeClientError = computed<string | null>(() => {
    const raw = normalizedFileSizeInput.value;

    if (raw === '') {
        return 'El peso máximo por archivo en Nueva Cita es obligatorio.';
    }

    if (!/^\d+$/.test(raw)) {
        return 'Ingresa un número entero válido en megabytes (MB).';
    }

    const numericValue = Number(raw);

    if (numericValue < minFileSizeMb.value) {
        return `El peso máximo por archivo debe ser de al menos ${minFileSizeMb.value} MB.`;
    }

    if (numericValue > maxFileSizeMb.value) {
        return `El peso máximo por archivo no puede superar los ${maxFileSizeMb.value} MB.`;
    }

    return null;
});

const storageQuotaClientError = computed<string | null>(() => {
    const raw = normalizedStorageQuotaInput.value;

    if (raw === '') {
        return 'La cuota máxima de almacenamiento privado por usuario es obligatoria.';
    }

    if (!/^\d+$/.test(raw)) {
        return 'Ingresa un número entero válido en megabytes (MB).';
    }

    const numericValue = Number(raw);

    if (numericValue < minStorageQuotaMb.value) {
        return `La cuota máxima debe ser de al menos ${minStorageQuotaMb.value} MB.`;
    }

    if (numericValue > maxStorageQuotaMb.value) {
        return `La cuota máxima no puede superar los ${maxStorageQuotaMb.value} MB.`;
    }

    return null;
});

const activeError = computed<string | null>(
    () => form.errors.app_name ?? clientValidationError.value,
);

const activeFileSizeError = computed<string | null>(
    () =>
        form.errors.appointment_max_file_size_mb ?? fileSizeClientError.value,
);

const activeStorageQuotaError = computed<string | null>(
    () =>
        form.errors.user_private_storage_quota_mb ??
        storageQuotaClientError.value,
);

const hasError = computed<boolean>(() => activeError.value !== null);
const hasFileSizeError = computed<boolean>(
    () => activeFileSizeError.value !== null,
);
const hasStorageQuotaError = computed<boolean>(
    () => activeStorageQuotaError.value !== null,
);

const isBrandingDirty = computed<boolean>(
    () =>
        props.can.updateBranding &&
        (normalizedSubtitleInput.value !==
            props.parameters.app_subtitle.trim() ||
            normalizedAccentInput.value !==
                props.parameters.app_title_accent_text.trim() ||
            normalizedPrimaryColor.value !==
                props.parameters.app_title_primary_color.toUpperCase() ||
            normalizedAccentColor.value !==
                props.parameters.app_title_accent_color.toUpperCase() ||
            form.app_logo_variant !== props.parameters.app_logo_variant ||
            form.logo_color !== null ||
            form.logo_mono !== null ||
            form.reset_logo_color ||
            form.reset_logo_mono),
);

const isDirty = computed<boolean>(
    () =>
        normalizedInput.value !== props.parameters.app_name.trim() ||
        isBrandingDirty.value ||
        parsedFileSizeMb.value !== props.parameters.appointment_max_file_size_mb ||
        parsedStorageQuotaMb.value !==
            props.parameters.user_private_storage_quota_mb ||
        form.auto_confirm_appointments !==
            props.parameters.auto_confirm_appointments ||
        form.no_show_penalty_enabled !==
            props.parameters.no_show_penalty_enabled,
);

const canSubmit = computed<boolean>(
    () =>
        props.can.update &&
        !form.processing &&
        !hasError.value &&
        !hasBrandingError.value &&
        !hasFileSizeError.value &&
        !hasStorageQuotaError.value &&
        isDirty.value,
);

const previewAppName = computed<string>(() => {
    if (normalizedInput.value.length > 0) {
        return normalizedInput.value;
    }

    return props.parameters.app_name || props.parameters.default_app_name;
});

const previewLogoColorUrl = computed<string>(() => {
    if (logoColorObjectUrl.value) {
        return logoColorObjectUrl.value;
    }

    if (form.reset_logo_color) {
        return props.parameters.default_logo_color_url;
    }

    return props.parameters.logo_color_url;
});

const previewLogoMonoUrl = computed<string>(() => {
    if (logoMonoObjectUrl.value) {
        return logoMonoObjectUrl.value;
    }

    if (form.reset_logo_mono) {
        return props.parameters.default_logo_mono_url;
    }

    return props.parameters.logo_mono_url;
});

const previewBranding = computed<AppBranding>(() => {
    const activeLogoUrl =
        form.app_logo_variant === 'mono'
            ? previewLogoMonoUrl.value
            : previewLogoColorUrl.value;

    return {
        app_name: previewAppName.value,
        subtitle: normalizedSubtitleInput.value,
        title_accent_text: normalizedAccentInput.value,
        title_primary_color: HEX_COLOR_PATTERN.test(
            normalizedPrimaryColor.value,
        )
            ? normalizedPrimaryColor.value
            : props.parameters.app_title_primary_color,
        title_accent_color: HEX_COLOR_PATTERN.test(normalizedAccentColor.value)
            ? normalizedAccentColor.value
            : props.parameters.app_title_accent_color,
        logo_variant: form.app_logo_variant,
        logo_color_url: previewLogoColorUrl.value,
        logo_mono_url: previewLogoMonoUrl.value,
        active_logo_url: activeLogoUrl,
        is_custom_logo_color:
            form.logo_color !== null ||
            (!form.reset_logo_color && props.parameters.is_custom_logo_color),
        is_custom_logo_mono:
            form.logo_mono !== null ||
            (!form.reset_logo_mono && props.parameters.is_custom_logo_mono),
    };
});

const previewMaxFileSizeMb = computed<number>(() => {
    if (parsedFileSizeMb.value !== null && !hasFileSizeError.value) {
        return parsedFileSizeMb.value;
    }

    return props.parameters.appointment_max_file_size_mb;
});

const previewMaxFileSizeKb = computed<number>(
    () => previewMaxFileSizeMb.value * 1024,
);

const previewStorageQuotaMb = computed<number>(() => {
    if (parsedStorageQuotaMb.value !== null && !hasStorageQuotaError.value) {
        return parsedStorageQuotaMb.value;
    }

    return props.parameters.user_private_storage_quota_mb;
});

const isUsingDefaultsInDraft = computed<boolean>(() => {
    const baseDefaults =
        normalizedInput.value === props.parameters.default_app_name &&
        parsedFileSizeMb.value ===
            props.parameters.default_appointment_max_file_size_mb &&
        parsedStorageQuotaMb.value ===
            props.parameters.default_user_private_storage_quota_mb &&
        form.auto_confirm_appointments ===
            props.parameters.default_auto_confirm_appointments &&
        form.no_show_penalty_enabled ===
            props.parameters.default_no_show_penalty_enabled;

    if (!props.can.updateBranding) {
        return baseDefaults;
    }

    return (
        baseDefaults &&
        normalizedSubtitleInput.value ===
            props.parameters.default_app_subtitle &&
        normalizedAccentInput.value ===
            props.parameters.default_app_title_accent_text &&
        normalizedPrimaryColor.value ===
            props.parameters.default_app_title_primary_color.toUpperCase() &&
        normalizedAccentColor.value ===
            props.parameters.default_app_title_accent_color.toUpperCase() &&
        form.app_logo_variant === props.parameters.default_app_logo_variant &&
        form.logo_color === null &&
        form.logo_mono === null &&
        (!props.parameters.is_custom_logo_color || form.reset_logo_color) &&
        (!props.parameters.is_custom_logo_mono || form.reset_logo_mono)
    );
});

const formattedUpdatedAt = computed<string>(() => {
    const raw = props.parameters.updated_at;

    if (!raw) {
        return 'Sin modificaciones registradas';
    }

    const parsed = new Date(raw);

    if (Number.isNaN(parsed.getTime())) {
        return raw;
    }

    return new Intl.DateTimeFormat('es-ES', {
        dateStyle: 'medium',
        timeStyle: 'short',
    }).format(parsed);
});

function handleInputChange(): void {
    if (form.errors.app_name) {
        form.clearErrors('app_name');
    }
}

function handleSubtitleChange(): void {
    if (form.errors.app_subtitle) {
        form.clearErrors('app_subtitle');
    }
}

function handleAccentTextChange(): void {
    if (form.errors.app_title_accent_text) {
        form.clearErrors('app_title_accent_text');
    }
}

function applyAccentSegment(segment: string): void {
    form.app_title_accent_text = segment;
    form.clearErrors('app_title_accent_text');
}

function handleColorInput(field: 'primary' | 'accent', value: string): void {
    const normalized = value.toUpperCase();

    if (field === 'primary') {
        form.app_title_primary_color = normalized;
        if (form.errors.app_title_primary_color) {
            form.clearErrors('app_title_primary_color');
        }
    } else {
        form.app_title_accent_color = normalized;
        if (form.errors.app_title_accent_color) {
            form.clearErrors('app_title_accent_color');
        }
    }
}

function applyColorPreset(primary: string, accent: string): void {
    form.app_title_primary_color = primary.toUpperCase();
    form.app_title_accent_color = accent.toUpperCase();
    form.clearErrors('app_title_primary_color', 'app_title_accent_color');
}

function triggerLogoPicker(target: 'color' | 'mono'): void {
    if (!props.can.updateBranding || form.processing) {
        return;
    }

    if (target === 'color') {
        logoColorInputRef.value?.click();
    } else {
        logoMonoInputRef.value?.click();
    }
}

function handleLogoSelected(target: 'color' | 'mono', event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';

    if (!file) {
        return;
    }

    const errorRef =
        target === 'color' ? logoColorClientError : logoMonoClientError;
    const fieldName = target === 'color' ? 'logo_color' : 'logo_mono';
    errorRef.value = null;
    form.clearErrors(fieldName);

    const ext = file.name.split('.').pop()?.toLowerCase() ?? '';
    const isAllowedExt = ALLOWED_LOGO_EXTENSIONS.includes(ext);
    const isAllowedMime =
        file.type === '' ||
        file.type === 'image/png' ||
        file.type === 'image/jpeg' ||
        file.type === 'image/webp' ||
        file.type === 'image/svg+xml';

    if (!isAllowedExt || !isAllowedMime) {
        errorRef.value =
            'Formato no compatible. Usa archivos PNG, JPG, WEBP o SVG.';

        return;
    }

    if (file.size > LOGO_MAX_BYTES) {
        errorRef.value = 'El archivo no puede superar los 2 MB.';

        return;
    }

    revokeLogoObjectUrl(target);
    const previewUrl = URL.createObjectURL(file);

    if (target === 'color') {
        logoColorObjectUrl.value = previewUrl;
        form.logo_color = file;
        form.reset_logo_color = false;
    } else {
        logoMonoObjectUrl.value = previewUrl;
        form.logo_mono = file;
        form.reset_logo_mono = false;
    }
}

function discardSelectedLogo(target: 'color' | 'mono'): void {
    revokeLogoObjectUrl(target);

    if (target === 'color') {
        form.logo_color = null;
        logoColorClientError.value = null;
        form.clearErrors('logo_color');
    } else {
        form.logo_mono = null;
        logoMonoClientError.value = null;
        form.clearErrors('logo_mono');
    }
}

function resetLogoToDefault(target: 'color' | 'mono'): void {
    discardSelectedLogo(target);

    if (target === 'color') {
        form.reset_logo_color = true;
    } else {
        form.reset_logo_mono = true;
    }
}

function cancelLogoReset(target: 'color' | 'mono'): void {
    if (target === 'color') {
        form.reset_logo_color = false;
    } else {
        form.reset_logo_mono = false;
    }
}

function handleFileSizeInputChange(): void {
    if (form.errors.appointment_max_file_size_mb) {
        form.clearErrors('appointment_max_file_size_mb');
    }
}

function applyFileSizePreset(mb: number): void {
    form.appointment_max_file_size_mb = String(mb);
    form.clearErrors('appointment_max_file_size_mb');
}

function handleStorageQuotaInputChange(): void {
    if (form.errors.user_private_storage_quota_mb) {
        form.clearErrors('user_private_storage_quota_mb');
    }
}

function applyStorageQuotaPreset(mb: number): void {
    form.user_private_storage_quota_mb = String(mb);
    form.clearErrors('user_private_storage_quota_mb');
}

function restoreCurrentSavedAppName(): void {
    form.app_name = props.parameters.app_name;
    form.clearErrors('app_name');
}

function restoreCurrentSavedFileSize(): void {
    form.appointment_max_file_size_mb = String(
        props.parameters.appointment_max_file_size_mb,
    );
    form.clearErrors('appointment_max_file_size_mb');
}

function restoreCurrentSavedStorageQuota(): void {
    form.user_private_storage_quota_mb = String(
        props.parameters.user_private_storage_quota_mb,
    );
    form.clearErrors('user_private_storage_quota_mb');
}

function restoreCurrentSaved(): void {
    form.app_name = props.parameters.app_name;
    form.app_subtitle = props.parameters.app_subtitle;
    form.app_title_accent_text = props.parameters.app_title_accent_text;
    form.app_title_primary_color = props.parameters.app_title_primary_color;
    form.app_title_accent_color = props.parameters.app_title_accent_color;
    form.app_logo_variant = props.parameters.app_logo_variant;
    discardSelectedLogo('color');
    discardSelectedLogo('mono');
    form.reset_logo_color = false;
    form.reset_logo_mono = false;
    form.appointment_max_file_size_mb = String(
        props.parameters.appointment_max_file_size_mb,
    );
    form.user_private_storage_quota_mb = String(
        props.parameters.user_private_storage_quota_mb,
    );
    form.auto_confirm_appointments = props.parameters.auto_confirm_appointments;
    form.no_show_penalty_enabled = props.parameters.no_show_penalty_enabled;
    form.clearErrors();
}

function applyDefaultName(): void {
    form.app_name = props.parameters.default_app_name;
    form.clearErrors('app_name');
}

function applyDefaultSubtitle(): void {
    form.app_subtitle = props.parameters.default_app_subtitle;
    form.clearErrors('app_subtitle');
}

function applyDefaultAccentText(): void {
    form.app_title_accent_text = props.parameters.default_app_title_accent_text;
    form.clearErrors('app_title_accent_text');
}

function applyDefaultFileSize(): void {
    form.appointment_max_file_size_mb = String(
        props.parameters.default_appointment_max_file_size_mb,
    );
    form.clearErrors('appointment_max_file_size_mb');
}

function applyDefaultStorageQuota(): void {
    form.user_private_storage_quota_mb = String(
        props.parameters.default_user_private_storage_quota_mb,
    );
    form.clearErrors('user_private_storage_quota_mb');
}

function applyDefaults(): void {
    form.app_name = props.parameters.default_app_name;
    if (props.can.updateBranding) {
        form.app_subtitle = props.parameters.default_app_subtitle;
        form.app_title_accent_text =
            props.parameters.default_app_title_accent_text;
        form.app_title_primary_color =
            props.parameters.default_app_title_primary_color;
        form.app_title_accent_color =
            props.parameters.default_app_title_accent_color;
        form.app_logo_variant = props.parameters.default_app_logo_variant;
        discardSelectedLogo('color');
        discardSelectedLogo('mono');
        form.reset_logo_color = props.parameters.is_custom_logo_color;
        form.reset_logo_mono = props.parameters.is_custom_logo_mono;
    }
    form.appointment_max_file_size_mb = String(
        props.parameters.default_appointment_max_file_size_mb,
    );
    form.user_private_storage_quota_mb = String(
        props.parameters.default_user_private_storage_quota_mb,
    );
    form.auto_confirm_appointments =
        props.parameters.default_auto_confirm_appointments;
    form.no_show_penalty_enabled =
        props.parameters.default_no_show_penalty_enabled;
    form.clearErrors();
}

function submit(): void {
    if (
        !canSubmit.value ||
        parsedFileSizeMb.value === null ||
        parsedStorageQuotaMb.value === null
    ) {
        return;
    }

    const committedName = normalizedInput.value;
    const committedSubtitle = normalizedSubtitleInput.value;
    const committedAccentText = normalizedAccentInput.value;
    const committedPrimaryColor = normalizedPrimaryColor.value;
    const committedAccentColor = normalizedAccentColor.value;
    const committedLogoVariant = form.app_logo_variant;
    const committedFileSize = parsedFileSizeMb.value;
    const committedStorageQuota = parsedStorageQuotaMb.value;
    const committedAutoConfirm = form.auto_confirm_appointments;
    const committedNoShowPenalty = form.no_show_penalty_enabled;

    if (props.can.updateBranding) {
        form.transform(() => {
            const payload: Record<string, unknown> = {
                _method: 'PATCH',
                app_name: committedName,
                app_subtitle: committedSubtitle,
                app_title_accent_text: committedAccentText,
                app_title_primary_color: committedPrimaryColor,
                app_title_accent_color: committedAccentColor,
                app_logo_variant: committedLogoVariant,
                reset_logo_color: form.reset_logo_color ? '1' : '0',
                reset_logo_mono: form.reset_logo_mono ? '1' : '0',
                appointment_max_file_size_mb: committedFileSize,
                user_private_storage_quota_mb: committedStorageQuota,
                auto_confirm_appointments: committedAutoConfirm ? '1' : '0',
                no_show_penalty_enabled: committedNoShowPenalty ? '1' : '0',
            };

            if (form.logo_color) {
                payload.logo_color = form.logo_color;
            }

            if (form.logo_mono) {
                payload.logo_mono = form.logo_mono;
            }

            return payload;
        }).post(update().url, {
            forceFormData: true,
            preserveScroll: true,
            onSuccess: () => {
                revokeLogoObjectUrl('color');
                revokeLogoObjectUrl('mono');
                form.logo_color = null;
                form.logo_mono = null;
                form.reset_logo_color = false;
                form.reset_logo_mono = false;
                logoColorClientError.value = null;
                logoMonoClientError.value = null;
                const committedSizeStr = String(committedFileSize);
                const committedQuotaStr = String(committedStorageQuota);
                form.defaults({
                    app_name: committedName,
                    app_subtitle: committedSubtitle,
                    app_title_accent_text: committedAccentText,
                    app_title_primary_color: committedPrimaryColor,
                    app_title_accent_color: committedAccentColor,
                    app_logo_variant: committedLogoVariant,
                    logo_color: null,
                    logo_mono: null,
                    reset_logo_color: false,
                    reset_logo_mono: false,
                    appointment_max_file_size_mb: committedSizeStr,
                    user_private_storage_quota_mb: committedQuotaStr,
                    auto_confirm_appointments: committedAutoConfirm,
                    no_show_penalty_enabled: committedNoShowPenalty,
                });
            },
        });

        return;
    }

    form.transform(() => ({
        app_name: committedName,
        appointment_max_file_size_mb: committedFileSize,
        user_private_storage_quota_mb: committedStorageQuota,
        auto_confirm_appointments: committedAutoConfirm,
        no_show_penalty_enabled: committedNoShowPenalty,
    })).patch(update().url, {
        preserveScroll: true,
        onSuccess: () => {
            const committedSizeStr = String(committedFileSize);
            const committedQuotaStr = String(committedStorageQuota);
            form.defaults({
                app_name: committedName,
                app_subtitle: form.app_subtitle,
                app_title_accent_text: form.app_title_accent_text,
                app_title_primary_color: form.app_title_primary_color,
                app_title_accent_color: form.app_title_accent_color,
                app_logo_variant: form.app_logo_variant,
                logo_color: null,
                logo_mono: null,
                reset_logo_color: false,
                reset_logo_mono: false,
                appointment_max_file_size_mb: committedSizeStr,
                user_private_storage_quota_mb: committedQuotaStr,
                auto_confirm_appointments: committedAutoConfirm,
                no_show_penalty_enabled: committedNoShowPenalty,
            });
            form.app_name = committedName;
            form.appointment_max_file_size_mb = committedSizeStr;
            form.user_private_storage_quota_mb = committedQuotaStr;
            form.auto_confirm_appointments = committedAutoConfirm;
            form.no_show_penalty_enabled = committedNoShowPenalty;
        },
    });
}
</script>

<template>
    <div class="crud-page pb-4">
        <Head title="Parámetros del Sistema" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="Parámetros del Sistema"
                description="Administra la configuración global, identidad visual y límites operativos de la plataforma."
            >
                <template #title-aside>
                    <span
                        class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 clinic-text-xs fw-semibold"
                    >
                        Actualización
                    </span>
                </template>
            </Heading>
        </div>

        <div class="row g-4 align-items-start">
            <div class="col-12 col-lg-7 col-xl-8">
                <section class="card sysparam-card">
                    <div
                        class="card-header bg-transparent d-flex flex-wrap align-items-center justify-content-between gap-2 py-3 px-4"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <span
                                class="sysparam-icon-badge d-inline-flex align-items-center justify-content-center rounded-3"
                                aria-hidden="true"
                            >
                                <SlidersHorizontal :size="18" />
                            </span>
                            <div>
                                <h2
                                    class="clinic-text-title fw-semibold mb-0 text-body"
                                >
                                    Configuración general y citas
                                </h2>
                                <p
                                    class="clinic-text-xs text-body-secondary mb-0"
                                >
                                    Parámetros globales de identidad y adjuntos en
                                    creación de citas médicas
                                </p>
                            </div>
                        </div>
                        <span
                            class="badge text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-medium"
                        >
                            Grupos: General · Citas
                        </span>
                    </div>

                    <form class="card-body p-4" novalidate @submit.prevent="submit">
                        <div
                            v-if="!can.update"
                            class="alert alert-warning d-flex align-items-start gap-2 mb-4"
                            role="status"
                        >
                            <ShieldAlert
                                :size="18"
                                class="flex-shrink-0 mt-1"
                                aria-hidden="true"
                            />
                            <div class="clinic-text-sm">
                                <strong class="d-block fw-semibold">
                                    Modo de solo lectura
                                </strong>
                                Tu rol activo tiene permiso de consulta, pero no
                                cuenta con autorización para modificar parámetros
                                del sistema.
                            </div>
                        </div>

                        <!-- Parámetro 1: Identidad -->
                        <div class="mb-4">
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"
                            >
                                <label
                                    for="system-app-name"
                                    class="form-label fw-semibold clinic-text-base mb-0"
                                >
                                    Nombre de la aplicación
                                    <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <span
                                    class="clinic-text-xs tabular-nums"
                                    :class="
                                        characterCount > MAX_LENGTH ||
                                        characterCount < MIN_LENGTH
                                            ? 'text-danger fw-semibold'
                                            : 'text-body-secondary'
                                    "
                                >
                                    {{ characterCount }} / {{ MAX_LENGTH }}
                                </span>
                            </div>

                            <input
                                id="system-app-name"
                                v-model="form.app_name"
                                type="text"
                                name="app_name"
                                class="form-control form-control-lg sysparam-input"
                                :class="{
                                    'sysparam-input-conflict': hasError,
                                }"
                                :maxlength="MAX_LENGTH"
                                :disabled="!can.update || form.processing"
                                :aria-invalid="hasError ? 'true' : 'false'"
                                aria-describedby="system-app-name-help system-app-name-error"
                                autocomplete="organization"
                                placeholder="Ej. MedicAraguaney"
                                required
                                @input="handleInputChange"
                            />

                            <p
                                id="system-app-name-help"
                                class="form-text clinic-text-sm text-body-secondary mt-2 mb-0"
                            >
                                Se mostrará en la barra lateral, títulos de
                                pestañas, pantallas de acceso, salas de espera y
                                correos electrónicos.
                            </p>

                            <div
                                v-if="hasError"
                                id="system-app-name-error"
                                class="sysparam-conflict-alert rounded-3 p-3 mt-3"
                                role="alert"
                            >
                                <div class="d-flex align-items-start gap-2">
                                    <AlertTriangle
                                        :size="18"
                                        class="text-danger flex-shrink-0 mt-1"
                                        aria-hidden="true"
                                    />
                                    <div class="flex-grow-1">
                                        <p
                                            class="clinic-text-sm fw-semibold text-danger-emphasis mb-2"
                                        >
                                            {{ activeError }}
                                        </p>
                                        <div
                                            v-if="can.update"
                                            class="d-flex flex-wrap gap-2"
                                        >
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger rounded-pill sysparam-recovery-chip"
                                                @click="restoreCurrentSavedAppName"
                                            >
                                                Restaurar valor actual ({{
                                                    parameters.app_name
                                                }})
                                            </button>
                                            <button
                                                v-if="
                                                    parameters.default_app_name !==
                                                    parameters.app_name
                                                "
                                                type="button"
                                                class="btn btn-sm btn-outline-secondary rounded-pill sysparam-recovery-chip"
                                                @click="applyDefaultName"
                                            >
                                                Usar valor predeterminado ({{
                                                    parameters.default_app_name
                                                }})
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Parámetro 1B: Identidad visual y marca (Solo Superusuario) -->
                        <div class="border-top pt-4 mb-4">
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"
                            >
                                <div class="d-flex align-items-center gap-2">
                                    <span
                                        class="sysparam-icon-badge d-inline-flex align-items-center justify-content-center rounded-3"
                                        aria-hidden="true"
                                    >
                                        <Palette :size="17" />
                                    </span>
                                    <div>
                                        <h3
                                            class="clinic-text-title fw-semibold mb-0 text-body"
                                        >
                                            Identidad visual y logotipo
                                        </h3>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0"
                                        >
                                            Subtítulo, colores del título
                                            tipográfico y logotipos de la marca
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="badge text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-medium d-inline-flex align-items-center gap-1"
                                >
                                    <Lock
                                        v-if="!can.updateBranding"
                                        :size="12"
                                        aria-hidden="true"
                                    />
                                    <span>
                                        {{
                                            can.updateBranding
                                                ? 'Superusuario'
                                                : 'Solo Superusuario'
                                        }}
                                    </span>
                                </span>
                            </div>

                            <div
                                v-if="can.update && !can.updateBranding"
                                class="alert alert-secondary d-flex align-items-start gap-2 mb-3"
                                role="status"
                            >
                                <Info
                                    :size="16"
                                    class="flex-shrink-0 mt-1"
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-sm">
                                    La edición del logotipo, subtítulo y colores
                                    de marca está reservada al rol
                                    <strong>Superusuario</strong>.
                                </span>
                            </div>

                            <fieldset
                                :disabled="!can.updateBranding || form.processing"
                                class="sysparam-fieldset"
                            >
                                <!-- Subtítulo -->
                                <div class="mb-3">
                                    <div
                                        class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"
                                    >
                                        <label
                                            for="system-app-subtitle"
                                            class="form-label fw-semibold clinic-text-sm mb-0"
                                        >
                                            Subtítulo bajo el título
                                        </label>
                                        <span
                                            class="clinic-text-xs tabular-nums"
                                            :class="
                                                subtitleCharCount >
                                                SUBTITLE_MAX_LENGTH
                                                    ? 'text-danger fw-semibold'
                                                    : 'text-body-secondary'
                                            "
                                        >
                                            {{ subtitleCharCount }} /
                                            {{ SUBTITLE_MAX_LENGTH }}
                                        </span>
                                    </div>
                                    <input
                                        id="system-app-subtitle"
                                        v-model="form.app_subtitle"
                                        type="text"
                                        name="app_subtitle"
                                        class="form-control sysparam-input"
                                        :class="{
                                            'sysparam-input-conflict':
                                                activeSubtitleError !== null,
                                        }"
                                        :maxlength="SUBTITLE_MAX_LENGTH"
                                        :aria-invalid="
                                            activeSubtitleError
                                                ? 'true'
                                                : 'false'
                                        "
                                        aria-describedby="system-app-subtitle-help"
                                        placeholder="Ej. SISTEMA DE HISTORIAS MÉDICAS"
                                        @input="handleSubtitleChange"
                                    />
                                    <p
                                        id="system-app-subtitle-help"
                                        class="form-text clinic-text-xs text-body-secondary mt-1 mb-0"
                                    >
                                        Se muestra en mayúsculas compactas bajo
                                        el nombre. Déjalo vacío para ocultarlo.
                                    </p>

                                    <Transition name="sysparam-alert">
                                        <div
                                            v-if="activeSubtitleError"
                                            class="sysparam-conflict-alert rounded-3 p-3 mt-2"
                                            role="alert"
                                        >
                                            <p
                                                class="clinic-text-sm fw-semibold text-danger-emphasis mb-2"
                                            >
                                                {{ activeSubtitleError }}
                                            </p>
                                            <button
                                                v-if="can.updateBranding"
                                                type="button"
                                                class="btn btn-sm btn-outline-danger rounded-pill sysparam-recovery-chip"
                                                @click="applyDefaultSubtitle"
                                            >
                                                Usar subtítulo predeterminado
                                            </button>
                                        </div>
                                    </Transition>
                                </div>

                                <!-- Segmento resaltado -->
                                <div class="mb-3">
                                    <label
                                        for="system-app-title-accent"
                                        class="form-label fw-semibold clinic-text-sm mb-2"
                                    >
                                        Segmento resaltado en color secundario
                                    </label>
                                    <input
                                        id="system-app-title-accent"
                                        v-model="form.app_title_accent_text"
                                        type="text"
                                        name="app_title_accent_text"
                                        class="form-control sysparam-input"
                                        :class="{
                                            'sysparam-input-conflict':
                                                activeAccentTextError !== null,
                                        }"
                                        :maxlength="ACCENT_MAX_LENGTH"
                                        :aria-invalid="
                                            activeAccentTextError
                                                ? 'true'
                                                : 'false'
                                        "
                                        placeholder="Ej. Araguaney"
                                        @input="handleAccentTextChange"
                                    />

                                    <div
                                        v-if="
                                            can.updateBranding &&
                                            accentSuggestions.length > 0
                                        "
                                        class="d-flex flex-wrap align-items-center gap-2 mt-2"
                                    >
                                        <span
                                            class="clinic-text-xs text-body-secondary"
                                        >
                                            Sugerencias:
                                        </span>
                                        <button
                                            v-for="segment in accentSuggestions"
                                            :key="segment"
                                            type="button"
                                            class="btn btn-sm rounded-pill sysparam-recovery-chip"
                                            :class="
                                                normalizedAccentInput ===
                                                segment
                                                    ? 'btn-primary'
                                                    : 'btn-outline-secondary'
                                            "
                                            @click="applyAccentSegment(segment)"
                                        >
                                            {{ segment }}
                                        </button>
                                        <button
                                            type="button"
                                            class="btn btn-sm rounded-pill sysparam-recovery-chip"
                                            :class="
                                                normalizedAccentInput === ''
                                                    ? 'btn-primary'
                                                    : 'btn-outline-secondary'
                                            "
                                            @click="applyAccentSegment('')"
                                        >
                                            Sin resalte
                                        </button>
                                    </div>

                                    <Transition name="sysparam-alert">
                                        <div
                                            v-if="activeAccentTextError"
                                            class="sysparam-conflict-alert rounded-3 p-3 mt-2"
                                            role="alert"
                                        >
                                            <p
                                                class="clinic-text-sm fw-semibold text-danger-emphasis mb-2"
                                            >
                                                {{ activeAccentTextError }}
                                            </p>
                                            <button
                                                v-if="can.updateBranding"
                                                type="button"
                                                class="btn btn-sm btn-outline-danger rounded-pill sysparam-recovery-chip"
                                                @click="applyDefaultAccentText"
                                            >
                                                Restaurar ({{
                                                    parameters.default_app_title_accent_text
                                                }})
                                            </button>
                                        </div>
                                    </Transition>
                                </div>

                                <!-- Colores del título -->
                                <div class="mb-4">
                                    <div class="row g-3">
                                        <div class="col-12 col-sm-6">
                                            <label
                                                for="system-primary-color"
                                                class="form-label fw-semibold clinic-text-sm mb-2"
                                            >
                                                Color primario del título
                                            </label>
                                            <div class="sysparam-color-row">
                                                <input
                                                    :value="
                                                        HEX_COLOR_PATTERN.test(
                                                            normalizedPrimaryColor,
                                                        )
                                                            ? normalizedPrimaryColor
                                                            : parameters.default_app_title_primary_color
                                                    "
                                                    type="color"
                                                    class="form-control form-control-color sysparam-color-swatch"
                                                    aria-label="Selector visual de color primario"
                                                    @input="
                                                        handleColorInput(
                                                            'primary',
                                                            (
                                                                $event.target as HTMLInputElement
                                                            ).value,
                                                        )
                                                    "
                                                />
                                                <input
                                                    id="system-primary-color"
                                                    :value="
                                                        form.app_title_primary_color
                                                    "
                                                    type="text"
                                                    name="app_title_primary_color"
                                                    class="form-control sysparam-input font-monospace text-uppercase"
                                                    :class="{
                                                        'sysparam-input-conflict':
                                                            activePrimaryColorError !==
                                                            null,
                                                    }"
                                                    maxlength="7"
                                                    placeholder="#0F7682"
                                                    @input="
                                                        handleColorInput(
                                                            'primary',
                                                            (
                                                                $event.target as HTMLInputElement
                                                            ).value,
                                                        )
                                                    "
                                                />
                                            </div>
                                            <p
                                                v-if="activePrimaryColorError"
                                                class="clinic-text-xs text-danger fw-semibold mt-1 mb-0"
                                                role="alert"
                                            >
                                                {{ activePrimaryColorError }}
                                            </p>
                                        </div>

                                        <div class="col-12 col-sm-6">
                                            <label
                                                for="system-accent-color"
                                                class="form-label fw-semibold clinic-text-sm mb-2"
                                            >
                                                Color secundario del título
                                            </label>
                                            <div class="sysparam-color-row">
                                                <input
                                                    :value="
                                                        HEX_COLOR_PATTERN.test(
                                                            normalizedAccentColor,
                                                        )
                                                            ? normalizedAccentColor
                                                            : parameters.default_app_title_accent_color
                                                    "
                                                    type="color"
                                                    class="form-control form-control-color sysparam-color-swatch"
                                                    aria-label="Selector visual de color secundario"
                                                    @input="
                                                        handleColorInput(
                                                            'accent',
                                                            (
                                                                $event.target as HTMLInputElement
                                                            ).value,
                                                        )
                                                    "
                                                />
                                                <input
                                                    id="system-accent-color"
                                                    :value="
                                                        form.app_title_accent_color
                                                    "
                                                    type="text"
                                                    name="app_title_accent_color"
                                                    class="form-control sysparam-input font-monospace text-uppercase"
                                                    :class="{
                                                        'sysparam-input-conflict':
                                                            activeAccentColorError !==
                                                            null,
                                                    }"
                                                    maxlength="7"
                                                    placeholder="#CE8514"
                                                    @input="
                                                        handleColorInput(
                                                            'accent',
                                                            (
                                                                $event.target as HTMLInputElement
                                                            ).value,
                                                        )
                                                    "
                                                />
                                            </div>
                                            <p
                                                v-if="activeAccentColorError"
                                                class="clinic-text-xs text-danger fw-semibold mt-1 mb-0"
                                                role="alert"
                                            >
                                                {{ activeAccentColorError }}
                                            </p>
                                        </div>
                                    </div>

                                    <div
                                        v-if="can.updateBranding"
                                        class="d-flex flex-wrap align-items-center gap-2 mt-3"
                                    >
                                        <span
                                            class="clinic-text-xs text-body-secondary"
                                        >
                                            Combinaciones:
                                        </span>
                                        <button
                                            v-for="preset in BRAND_COLOR_PRESETS"
                                            :key="preset.label"
                                            type="button"
                                            class="btn btn-sm rounded-pill sysparam-recovery-chip d-inline-flex align-items-center gap-2"
                                            :class="
                                                normalizedPrimaryColor ===
                                                    preset.primary &&
                                                normalizedAccentColor ===
                                                    preset.accent
                                                    ? 'btn-primary'
                                                    : 'btn-outline-secondary'
                                            "
                                            @click="
                                                applyColorPreset(
                                                    preset.primary,
                                                    preset.accent,
                                                )
                                            "
                                        >
                                            <span
                                                class="sysparam-preset-dots"
                                                aria-hidden="true"
                                            >
                                                <span
                                                    class="sysparam-preset-dot"
                                                    :style="{
                                                        backgroundColor:
                                                            preset.primary,
                                                    }"
                                                />
                                                <span
                                                    class="sysparam-preset-dot"
                                                    :style="{
                                                        backgroundColor:
                                                            preset.accent,
                                                    }"
                                                />
                                            </span>
                                            <span>{{ preset.label }}</span>
                                        </button>
                                    </div>
                                </div>

                                <!-- Selector de variante activa -->
                                <div class="mb-4">
                                    <span
                                        class="form-label fw-semibold clinic-text-sm d-block mb-2"
                                    >
                                        Variante de logotipo activa
                                    </span>
                                    <div class="row g-2">
                                        <div class="col-12 col-sm-6">
                                            <button
                                                type="button"
                                                class="sysparam-variant-card w-100 text-start"
                                                :class="{
                                                    'is-selected':
                                                        form.app_logo_variant ===
                                                        'color',
                                                }"
                                                :aria-pressed="
                                                    form.app_logo_variant ===
                                                    'color'
                                                "
                                                @click="
                                                    form.app_logo_variant =
                                                        'color'
                                                "
                                            >
                                                <span
                                                    class="sysparam-variant-thumb"
                                                >
                                                    <AppLogoIcon
                                                        :src="
                                                            previewLogoColorUrl
                                                        "
                                                        variant="color"
                                                    />
                                                </span>
                                                <span class="min-w-0">
                                                    <strong
                                                        class="d-block clinic-text-sm fw-semibold"
                                                    >
                                                        A color
                                                    </strong>
                                                    <span
                                                        class="d-block clinic-text-xs text-body-secondary"
                                                    >
                                                        Emblema principal
                                                        policromático
                                                    </span>
                                                </span>
                                            </button>
                                        </div>

                                        <div class="col-12 col-sm-6">
                                            <button
                                                type="button"
                                                class="sysparam-variant-card w-100 text-start"
                                                :class="{
                                                    'is-selected':
                                                        form.app_logo_variant ===
                                                        'mono',
                                                }"
                                                :aria-pressed="
                                                    form.app_logo_variant ===
                                                    'mono'
                                                "
                                                @click="
                                                    form.app_logo_variant =
                                                        'mono'
                                                "
                                            >
                                                <span
                                                    class="sysparam-variant-thumb"
                                                >
                                                    <AppLogoIcon
                                                        :src="
                                                            previewLogoMonoUrl
                                                        "
                                                        variant="mono"
                                                    />
                                                </span>
                                                <span class="min-w-0">
                                                    <strong
                                                        class="d-block clinic-text-sm fw-semibold"
                                                    >
                                                        Monocromático
                                                    </strong>
                                                    <span
                                                        class="d-block clinic-text-xs text-body-secondary"
                                                    >
                                                        Se adapta a claro y
                                                        oscuro
                                                    </span>
                                                </span>
                                            </button>
                                        </div>
                                    </div>
                                </div>

                                <!-- Subida de logos -->
                                <div class="row g-3">
                                    <!-- Logo a color -->
                                    <div class="col-12 col-md-6">
                                        <div
                                            class="clinic-glass-subtle sysparam-logo-drop rounded-3 p-3 h-100 d-flex flex-column gap-3"
                                        >
                                            <div
                                                class="d-flex align-items-center gap-3"
                                            >
                                                <div
                                                    class="sysparam-upload-preview"
                                                >
                                                    <AppLogoIcon
                                                        :src="
                                                            previewLogoColorUrl
                                                        "
                                                        variant="color"
                                                    />
                                                </div>
                                                <div class="min-w-0">
                                                    <strong
                                                        class="d-block clinic-text-sm fw-semibold text-body"
                                                    >
                                                        Logotipo a color
                                                    </strong>
                                                    <span
                                                        class="d-block clinic-text-xs text-body-secondary"
                                                    >
                                                        PNG, JPG, WEBP o SVG ·
                                                        Máx. 2 MB
                                                    </span>
                                                    <span
                                                        v-if="form.logo_color"
                                                        class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary clinic-text-xs mt-1"
                                                    >
                                                        Nuevo archivo listo
                                                    </span>
                                                    <span
                                                        v-else-if="
                                                            form.reset_logo_color
                                                        "
                                                        class="badge rounded-pill text-bg-warning text-dark clinic-text-xs mt-1"
                                                    >
                                                        Se restaurará al guardar
                                                    </span>
                                                    <span
                                                        v-else-if="
                                                            parameters.is_custom_logo_color
                                                        "
                                                        class="badge rounded-pill text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs mt-1"
                                                    >
                                                        Personalizado
                                                    </span>
                                                </div>
                                            </div>

                                            <input
                                                ref="logoColorInputRef"
                                                type="file"
                                                class="d-none"
                                                accept=".png,.jpg,.jpeg,.webp,.svg,image/png,image/jpeg,image/webp,image/svg+xml"
                                                @change="
                                                    handleLogoSelected(
                                                        'color',
                                                        $event,
                                                    )
                                                "
                                            />

                                            <div
                                                class="d-flex flex-wrap gap-2 mt-auto"
                                            >
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-primary sysparam-btn sysparam-touch-btn d-inline-flex align-items-center gap-2"
                                                    @click="
                                                        triggerLogoPicker(
                                                            'color',
                                                        )
                                                    "
                                                >
                                                    <ImagePlus
                                                        :size="15"
                                                        aria-hidden="true"
                                                    />
                                                    <span>Cambiar imagen</span>
                                                </button>
                                                <button
                                                    v-if="form.logo_color"
                                                    type="button"
                                                    class="btn btn-sm btn-outline-secondary sysparam-btn sysparam-touch-btn"
                                                    @click="
                                                        discardSelectedLogo(
                                                            'color',
                                                        )
                                                    "
                                                >
                                                    Descartar
                                                </button>
                                                <button
                                                    v-else-if="
                                                        parameters.is_custom_logo_color &&
                                                        !form.reset_logo_color
                                                    "
                                                    type="button"
                                                    class="btn btn-sm btn-outline-danger sysparam-btn sysparam-touch-btn d-inline-flex align-items-center gap-1"
                                                    @click="
                                                        resetLogoToDefault(
                                                            'color',
                                                        )
                                                    "
                                                >
                                                    <Trash2
                                                        :size="14"
                                                        aria-hidden="true"
                                                    />
                                                    <span>Restaurar</span>
                                                </button>
                                                <button
                                                    v-else-if="
                                                        form.reset_logo_color
                                                    "
                                                    type="button"
                                                    class="btn btn-sm btn-outline-secondary sysparam-btn sysparam-touch-btn"
                                                    @click="
                                                        cancelLogoReset('color')
                                                    "
                                                >
                                                    Conservar actual
                                                </button>
                                            </div>

                                            <Transition name="sysparam-alert">
                                                <div
                                                    v-if="activeLogoColorError"
                                                    class="sysparam-conflict-alert rounded-3 p-2"
                                                    role="alert"
                                                >
                                                    <p
                                                        class="clinic-text-xs fw-semibold text-danger-emphasis mb-2"
                                                    >
                                                        {{
                                                            activeLogoColorError
                                                        }}
                                                    </p>
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-outline-danger rounded-pill sysparam-recovery-chip"
                                                        @click="
                                                            discardSelectedLogo(
                                                                'color',
                                                            )
                                                        "
                                                    >
                                                        Descartar archivo
                                                    </button>
                                                </div>
                                            </Transition>
                                        </div>
                                    </div>

                                    <!-- Logo monocromático -->
                                    <div class="col-12 col-md-6">
                                        <div
                                            class="clinic-glass-subtle sysparam-logo-drop rounded-3 p-3 h-100 d-flex flex-column gap-3"
                                        >
                                            <div
                                                class="d-flex align-items-center gap-3"
                                            >
                                                <div
                                                    class="sysparam-upload-preview"
                                                >
                                                    <AppLogoIcon
                                                        :src="
                                                            previewLogoMonoUrl
                                                        "
                                                        variant="mono"
                                                    />
                                                </div>
                                                <div class="min-w-0">
                                                    <strong
                                                        class="d-block clinic-text-sm fw-semibold text-body"
                                                    >
                                                        Logotipo monocromático
                                                    </strong>
                                                    <span
                                                        class="d-block clinic-text-xs text-body-secondary"
                                                    >
                                                        PNG, JPG, WEBP o SVG ·
                                                        Máx. 2 MB
                                                    </span>
                                                    <span
                                                        v-if="form.logo_mono"
                                                        class="badge rounded-pill text-bg-primary bg-opacity-10 text-primary clinic-text-xs mt-1"
                                                    >
                                                        Nuevo archivo listo
                                                    </span>
                                                    <span
                                                        v-else-if="
                                                            form.reset_logo_mono
                                                        "
                                                        class="badge rounded-pill text-bg-warning text-dark clinic-text-xs mt-1"
                                                    >
                                                        Se restaurará al guardar
                                                    </span>
                                                    <span
                                                        v-else-if="
                                                            parameters.is_custom_logo_mono
                                                        "
                                                        class="badge rounded-pill text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs mt-1"
                                                    >
                                                        Personalizado
                                                    </span>
                                                </div>
                                            </div>

                                            <input
                                                ref="logoMonoInputRef"
                                                type="file"
                                                class="d-none"
                                                accept=".png,.jpg,.jpeg,.webp,.svg,image/png,image/jpeg,image/webp,image/svg+xml"
                                                @change="
                                                    handleLogoSelected(
                                                        'mono',
                                                        $event,
                                                    )
                                                "
                                            />

                                            <div
                                                class="d-flex flex-wrap gap-2 mt-auto"
                                            >
                                                <button
                                                    type="button"
                                                    class="btn btn-sm btn-outline-primary sysparam-btn sysparam-touch-btn d-inline-flex align-items-center gap-2"
                                                    @click="
                                                        triggerLogoPicker(
                                                            'mono',
                                                        )
                                                    "
                                                >
                                                    <ImagePlus
                                                        :size="15"
                                                        aria-hidden="true"
                                                    />
                                                    <span>Cambiar imagen</span>
                                                </button>
                                                <button
                                                    v-if="form.logo_mono"
                                                    type="button"
                                                    class="btn btn-sm btn-outline-secondary sysparam-btn sysparam-touch-btn"
                                                    @click="
                                                        discardSelectedLogo(
                                                            'mono',
                                                        )
                                                    "
                                                >
                                                    Descartar
                                                </button>
                                                <button
                                                    v-else-if="
                                                        parameters.is_custom_logo_mono &&
                                                        !form.reset_logo_mono
                                                    "
                                                    type="button"
                                                    class="btn btn-sm btn-outline-danger sysparam-btn sysparam-touch-btn d-inline-flex align-items-center gap-1"
                                                    @click="
                                                        resetLogoToDefault(
                                                            'mono',
                                                        )
                                                    "
                                                >
                                                    <Trash2
                                                        :size="14"
                                                        aria-hidden="true"
                                                    />
                                                    <span>Restaurar</span>
                                                </button>
                                                <button
                                                    v-else-if="
                                                        form.reset_logo_mono
                                                    "
                                                    type="button"
                                                    class="btn btn-sm btn-outline-secondary sysparam-btn sysparam-touch-btn"
                                                    @click="
                                                        cancelLogoReset('mono')
                                                    "
                                                >
                                                    Conservar actual
                                                </button>
                                            </div>

                                            <Transition name="sysparam-alert">
                                                <div
                                                    v-if="activeLogoMonoError"
                                                    class="sysparam-conflict-alert rounded-3 p-2"
                                                    role="alert"
                                                >
                                                    <p
                                                        class="clinic-text-xs fw-semibold text-danger-emphasis mb-2"
                                                    >
                                                        {{
                                                            activeLogoMonoError
                                                        }}
                                                    </p>
                                                    <button
                                                        type="button"
                                                        class="btn btn-sm btn-outline-danger rounded-pill sysparam-recovery-chip"
                                                        @click="
                                                            discardSelectedLogo(
                                                                'mono',
                                                            )
                                                        "
                                                    >
                                                        Descartar archivo
                                                    </button>
                                                </div>
                                            </Transition>
                                        </div>
                                    </div>
                                </div>
                            </fieldset>
                        </div>

                        <!-- Parámetro 2: Carga de archivos en Nueva Cita -->
                        <div class="border-top pt-4 mb-3">
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"
                            >
                                <div class="d-flex align-items-center gap-2">
                                    <span
                                        class="sysparam-icon-badge d-inline-flex align-items-center justify-content-center rounded-3"
                                        aria-hidden="true"
                                    >
                                        <FileUp :size="17" />
                                    </span>
                                    <div>
                                        <h3
                                            class="clinic-text-title fw-semibold mb-0 text-body"
                                        >
                                            Carga de archivos en Nueva Cita
                                        </h3>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0"
                                        >
                                            Límite máximo por cada archivo PDF
                                            adjunto al solicitar una cita
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="badge text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-medium"
                                >
                                    Grupo: Citas
                                </span>
                            </div>

                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"
                            >
                                <label
                                    for="system-appointment-max-file-size-mb"
                                    class="form-label fw-semibold clinic-text-base mb-0"
                                >
                                    Peso máximo por archivo
                                    <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <span
                                    class="clinic-text-xs text-body-secondary tabular-nums"
                                >
                                    Rango permitido: {{ minFileSizeMb }} –
                                    {{ maxFileSizeMb }} MB ({{
                                        previewMaxFileSizeKb
                                    }}
                                    KB)
                                </span>
                            </div>

                            <div class="input-group input-group-lg">
                                <input
                                    id="system-appointment-max-file-size-mb"
                                    v-model="form.appointment_max_file_size_mb"
                                    type="number"
                                    name="appointment_max_file_size_mb"
                                    class="form-control sysparam-input tabular-nums"
                                    :class="{
                                        'sysparam-input-conflict':
                                            hasFileSizeError,
                                    }"
                                    :min="minFileSizeMb"
                                    :max="maxFileSizeMb"
                                    step="1"
                                    inputmode="numeric"
                                    :disabled="!can.update || form.processing"
                                    :aria-invalid="
                                        hasFileSizeError ? 'true' : 'false'
                                    "
                                    aria-describedby="system-appointment-max-file-size-help system-appointment-max-file-size-error"
                                    placeholder="Ej. 5"
                                    required
                                    @input="handleFileSizeInputChange"
                                />
                                <span
                                    class="input-group-text sysparam-input-unit fw-semibold"
                                >
                                    MB
                                </span>
                            </div>

                            <div
                                v-if="can.update"
                                class="d-flex flex-wrap align-items-center gap-2 mt-2"
                            >
                                <span class="clinic-text-xs text-body-secondary">
                                    Valores rápidos:
                                </span>
                                <button
                                    v-for="preset in FILE_SIZE_PRESETS_MB"
                                    :key="preset"
                                    type="button"
                                    class="btn btn-sm rounded-pill sysparam-recovery-chip tabular-nums"
                                    :class="
                                        parsedFileSizeMb === preset
                                            ? 'btn-primary'
                                            : 'btn-outline-secondary'
                                    "
                                    :disabled="form.processing"
                                    @click="applyFileSizePreset(preset)"
                                >
                                    {{ preset }} MB
                                </button>
                            </div>

                            <p
                                id="system-appointment-max-file-size-help"
                                class="form-text clinic-text-sm text-body-secondary mt-2 mb-0"
                            >
                                Aplica tanto en la validación del navegador como
                                en el servidor al adjuntar informes o exámenes
                                PDF en el módulo <strong>Nueva Cita</strong>.
                            </p>

                            <div
                                v-if="hasFileSizeError"
                                id="system-appointment-max-file-size-error"
                                class="sysparam-conflict-alert rounded-3 p-3 mt-3"
                                role="alert"
                            >
                                <div class="d-flex align-items-start gap-2">
                                    <AlertTriangle
                                        :size="18"
                                        class="text-danger flex-shrink-0 mt-1"
                                        aria-hidden="true"
                                    />
                                    <div class="flex-grow-1">
                                        <p
                                            class="clinic-text-sm fw-semibold text-danger-emphasis mb-2"
                                        >
                                            {{ activeFileSizeError }}
                                        </p>
                                        <div
                                            v-if="can.update"
                                            class="d-flex flex-wrap gap-2"
                                        >
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger rounded-pill sysparam-recovery-chip tabular-nums"
                                                @click="
                                                    restoreCurrentSavedFileSize
                                                "
                                            >
                                                Restaurar valor actual ({{
                                                    parameters.appointment_max_file_size_mb
                                                }}
                                                MB)
                                            </button>
                                            <button
                                                v-if="
                                                    parameters.default_appointment_max_file_size_mb !==
                                                    parameters.appointment_max_file_size_mb
                                                "
                                                type="button"
                                                class="btn btn-sm btn-outline-secondary rounded-pill sysparam-recovery-chip tabular-nums"
                                                @click="applyDefaultFileSize"
                                            >
                                                Usar predeterminado ({{
                                                    parameters.default_appointment_max_file_size_mb
                                                }}
                                                MB)
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="border-top pt-4 mt-4">
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"
                            >
                                <div class="d-flex align-items-center gap-2">
                                    <span
                                        class="sysparam-icon-badge d-inline-flex align-items-center justify-content-center rounded-3"
                                        aria-hidden="true"
                                    >
                                        <HardDrive :size="17" />
                                    </span>
                                    <div>
                                        <h3
                                            class="clinic-text-title fw-semibold mb-0 text-body"
                                        >
                                            Almacenamiento privado por usuario
                                        </h3>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0"
                                        >
                                            Cuota máxima acumulada de informes PDF
                                            privados por cada usuario
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="badge text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-medium"
                                >
                                    Grupo: Almacenamiento
                                </span>
                            </div>

                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2"
                            >
                                <label
                                    for="system-user-private-storage-quota-mb"
                                    class="form-label fw-semibold clinic-text-base mb-0"
                                >
                                    Cuota máxima por usuario
                                    <span class="text-danger" aria-hidden="true">*</span>
                                </label>
                                <span
                                    class="clinic-text-xs text-body-secondary tabular-nums"
                                >
                                    Rango permitido: {{ minStorageQuotaMb }} –
                                    {{ maxStorageQuotaMb }} MB
                                </span>
                            </div>

                            <div class="input-group input-group-lg">
                                <input
                                    id="system-user-private-storage-quota-mb"
                                    v-model="form.user_private_storage_quota_mb"
                                    type="number"
                                    name="user_private_storage_quota_mb"
                                    class="form-control sysparam-input tabular-nums"
                                    :class="{
                                        'sysparam-input-conflict':
                                            hasStorageQuotaError,
                                    }"
                                    :min="minStorageQuotaMb"
                                    :max="maxStorageQuotaMb"
                                    step="1"
                                    inputmode="numeric"
                                    :disabled="!can.update || form.processing"
                                    :aria-invalid="
                                        hasStorageQuotaError ? 'true' : 'false'
                                    "
                                    aria-describedby="system-user-private-storage-quota-help system-user-private-storage-quota-error"
                                    placeholder="Ej. 250"
                                    required
                                    @input="handleStorageQuotaInputChange"
                                />
                                <span
                                    class="input-group-text sysparam-input-unit fw-semibold"
                                >
                                    MB
                                </span>
                            </div>

                            <div
                                v-if="can.update"
                                class="d-flex flex-wrap align-items-center gap-2 mt-2"
                            >
                                <span class="clinic-text-xs text-body-secondary">
                                    Valores rápidos:
                                </span>
                                <button
                                    v-for="preset in STORAGE_QUOTA_PRESETS_MB"
                                    :key="preset"
                                    type="button"
                                    class="btn btn-sm rounded-pill sysparam-recovery-chip tabular-nums"
                                    :class="
                                        parsedStorageQuotaMb === preset
                                            ? 'btn-primary'
                                            : 'btn-outline-secondary'
                                    "
                                    :disabled="form.processing"
                                    @click="applyStorageQuotaPreset(preset)"
                                >
                                    {{ preset }} MB
                                </button>
                            </div>

                            <p
                                id="system-user-private-storage-quota-help"
                                class="form-text clinic-text-sm text-body-secondary mt-2 mb-0"
                            >
                                Si un usuario intenta subir un nuevo PDF en
                                <strong>Nueva Cita</strong> o
                                <strong>Mis Documentos</strong> que supere esta
                                cuota, la carga será bloqueada.
                            </p>

                            <div
                                v-if="hasStorageQuotaError"
                                id="system-user-private-storage-quota-error"
                                class="sysparam-conflict-alert rounded-3 p-3 mt-3"
                                role="alert"
                            >
                                <div class="d-flex align-items-start gap-2">
                                    <AlertTriangle
                                        :size="18"
                                        class="text-danger flex-shrink-0 mt-1"
                                        aria-hidden="true"
                                    />
                                    <div class="flex-grow-1">
                                        <p
                                            class="clinic-text-sm fw-semibold text-danger-emphasis mb-2"
                                        >
                                            {{ activeStorageQuotaError }}
                                        </p>
                                        <div
                                            v-if="can.update"
                                            class="d-flex flex-wrap gap-2"
                                        >
                                            <button
                                                type="button"
                                                class="btn btn-sm btn-outline-danger rounded-pill sysparam-recovery-chip tabular-nums"
                                                @click="
                                                    restoreCurrentSavedStorageQuota
                                                "
                                            >
                                                Restaurar valor actual ({{
                                                    parameters.user_private_storage_quota_mb
                                                }}
                                                MB)
                                            </button>
                                            <button
                                                v-if="
                                                    parameters.default_user_private_storage_quota_mb !==
                                                    parameters.user_private_storage_quota_mb
                                                "
                                                type="button"
                                                class="btn btn-sm btn-outline-secondary rounded-pill sysparam-recovery-chip tabular-nums"
                                                @click="
                                                    applyDefaultStorageQuota
                                                "
                                            >
                                                Usar predeterminado ({{
                                                    parameters.default_user_private_storage_quota_mb
                                                }}
                                                MB)
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="border-top pt-4 mt-4">
                            <div
                                class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3"
                            >
                                <div class="d-flex align-items-center gap-2">
                                    <span
                                        class="sysparam-icon-badge d-inline-flex align-items-center justify-content-center rounded-3"
                                        aria-hidden="true"
                                    >
                                        <CalendarCheck2 :size="17" />
                                    </span>
                                    <div>
                                        <h3
                                            class="clinic-text-title fw-semibold mb-0 text-body"
                                        >
                                            Reglas de citas y ausentismo
                                        </h3>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0"
                                        >
                                            Controla la confirmación automática al
                                            agendar y la penalización por
                                            inasistencias consecutivas
                                        </p>
                                    </div>
                                </div>
                                <span
                                    class="badge text-bg-secondary bg-opacity-10 text-body-secondary border clinic-text-xs fw-medium"
                                >
                                    Grupo: Citas
                                </span>
                            </div>

                            <div class="d-flex flex-column gap-3">
                                <div
                                    class="clinic-glass-subtle rounded-3 p-3 border border-secondary-subtle d-flex align-items-start justify-content-between gap-3"
                                >
                                    <div>
                                        <label
                                            for="system-auto-confirm-appointments"
                                            class="form-label fw-semibold clinic-text-sm mb-1"
                                        >
                                            Confirmación automática de citas
                                        </label>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0"
                                        >
                                            Si está activa, toda cita solicitada
                                            nace en estado
                                            <strong>Confirmada</strong>. Si se
                                            desactiva, inicia en
                                            <strong>Por confirmar</strong> hasta
                                            que personal asistencial,
                                            administración o el médico la
                                            valide.
                                        </p>
                                    </div>
                                    <div class="form-check form-switch m-0 pt-1">
                                        <input
                                            id="system-auto-confirm-appointments"
                                            v-model="
                                                form.auto_confirm_appointments
                                            "
                                            type="checkbox"
                                            role="switch"
                                            class="form-check-input"
                                            :disabled="
                                                !can.update || form.processing
                                            "
                                        />
                                    </div>
                                </div>

                                <div
                                    class="clinic-glass-subtle rounded-3 p-3 border border-secondary-subtle d-flex align-items-start justify-content-between gap-3"
                                >
                                    <div>
                                        <label
                                            for="system-no-show-penalty-enabled"
                                            class="form-label fw-semibold clinic-text-sm mb-1"
                                        >
                                            Penalización por 3 ausencias seguidas
                                        </label>
                                        <p
                                            class="clinic-text-xs text-body-secondary mb-0"
                                        >
                                            Si un paciente acumula 3 citas
                                            consecutivas en estado
                                            <strong>No asistió</strong>, se
                                            bloquea el agendamiento de nuevas
                                            citas durante 1 mes calendario.
                                        </p>
                                    </div>
                                    <div class="form-check form-switch m-0 pt-1">
                                        <input
                                            id="system-no-show-penalty-enabled"
                                            v-model="
                                                form.no_show_penalty_enabled
                                            "
                                            type="checkbox"
                                            role="switch"
                                            class="form-check-input"
                                            :disabled="
                                                !can.update || form.processing
                                            "
                                        />
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div
                            class="sysparam-checklist rounded-3 p-3 mt-4 d-flex flex-column gap-2"
                        >
                            <div class="d-flex align-items-center gap-2">
                                <CheckCircle2
                                    :size="16"
                                    :class="
                                        !hasError
                                            ? 'text-success'
                                            : 'text-body-secondary'
                                    "
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-sm">
                                    Nombre válido ({{ MIN_LENGTH }} a
                                    {{ MAX_LENGTH }} caracteres sin HTML)
                                </span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <CheckCircle2
                                    :size="16"
                                    :class="
                                        !hasFileSizeError
                                            ? 'text-success'
                                            : 'text-body-secondary'
                                    "
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-sm tabular-nums">
                                    Peso máximo de archivo entero entre
                                    {{ minFileSizeMb }} y
                                    {{ maxFileSizeMb }} MB
                                </span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <CheckCircle2
                                    :size="16"
                                    :class="
                                        !hasStorageQuotaError
                                            ? 'text-success'
                                            : 'text-body-secondary'
                                    "
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-sm tabular-nums">
                                    Cuota de almacenamiento privado entre
                                    {{ minStorageQuotaMb }} y
                                    {{ maxStorageQuotaMb }} MB
                                </span>
                            </div>
                            <div class="d-flex align-items-center gap-2">
                                <CheckCircle2
                                    :size="16"
                                    :class="
                                        isDirty
                                            ? 'text-primary'
                                            : 'text-body-secondary'
                                    "
                                    aria-hidden="true"
                                />
                                <span class="clinic-text-sm">
                                    {{
                                        isDirty
                                            ? 'Cambios listos para aplicarse en toda la plataforma'
                                            : 'Los parámetros coinciden con los valores guardados'
                                    }}
                                </span>
                            </div>
                        </div>

                        <div
                            class="d-flex flex-wrap align-items-center justify-content-between gap-3 border-top pt-4 mt-4"
                        >
                            <div class="d-flex flex-wrap gap-2">
                                <button
                                    type="button"
                                    class="btn btn-outline-secondary sysparam-btn d-inline-flex align-items-center gap-2"
                                    :disabled="
                                        !can.update ||
                                        form.processing ||
                                        isUsingDefaultsInDraft
                                    "
                                    @click="applyDefaults"
                                >
                                    <RotateCcw :size="15" aria-hidden="true" />
                                    <span>Restaurar predeterminados</span>
                                </button>

                                <button
                                    v-if="isDirty"
                                    type="button"
                                    class="btn btn-outline-secondary sysparam-btn"
                                    :disabled="!can.update || form.processing"
                                    @click="restoreCurrentSaved"
                                >
                                    Descartar cambios
                                </button>
                            </div>

                            <button
                                type="submit"
                                class="btn btn-primary sysparam-btn sysparam-btn-submit d-inline-flex align-items-center gap-2"
                                :disabled="!canSubmit"
                            >
                                <span
                                    v-if="form.processing"
                                    class="spinner-border spinner-border-sm"
                                    role="status"
                                    aria-hidden="true"
                                />
                                <Save v-else :size="16" aria-hidden="true" />
                                <span>
                                    {{
                                        form.processing
                                            ? 'Guardando...'
                                            : 'Guardar cambios'
                                    }}
                                </span>
                            </button>
                        </div>
                    </form>
                </section>
            </div>

            <aside class="col-12 col-lg-5 col-xl-4 sysparam-inspector">
                <section class="card sysparam-card mb-4">
                    <div
                        class="card-header bg-transparent d-flex align-items-center justify-content-between gap-2 py-3 px-4"
                    >
                        <div class="d-flex align-items-center gap-2">
                            <Sparkles
                                :size="16"
                                class="text-primary"
                                aria-hidden="true"
                            />
                            <h2
                                class="clinic-text-title fw-semibold mb-0 text-body"
                            >
                                Vista previa en vivo
                            </h2>
                        </div>
                        <span
                            class="badge rounded-pill clinic-text-xs fw-semibold"
                            :class="
                                isDirty
                                    ? 'text-bg-warning text-dark'
                                    : 'text-bg-success bg-opacity-10 text-success border border-success border-opacity-25'
                            "
                        >
                            {{ isDirty ? 'Sin guardar' : 'Sincronizado' }}
                        </span>
                    </div>

                    <div class="card-body p-4 d-flex flex-column gap-3">
                        <div
                            class="d-flex flex-wrap align-items-center justify-content-between gap-2"
                        >
                            <span class="clinic-text-xs text-body-secondary">
                                Simulación visual
                            </span>
                            <div
                                class="btn-group btn-group-sm"
                                role="group"
                                aria-label="Tema de vista previa"
                            >
                                <button
                                    type="button"
                                    class="btn sysparam-toggle-btn d-inline-flex align-items-center gap-1"
                                    :class="
                                        previewThemeMode === 'light'
                                            ? 'btn-primary'
                                            : 'btn-outline-secondary'
                                    "
                                    :aria-pressed="previewThemeMode === 'light'"
                                    @click="previewThemeMode = 'light'"
                                >
                                    <Sun :size="13" aria-hidden="true" />
                                    <span>Claro</span>
                                </button>
                                <button
                                    type="button"
                                    class="btn sysparam-toggle-btn d-inline-flex align-items-center gap-1"
                                    :class="
                                        previewThemeMode === 'dark'
                                            ? 'btn-primary'
                                            : 'btn-outline-secondary'
                                    "
                                    :aria-pressed="previewThemeMode === 'dark'"
                                    @click="previewThemeMode = 'dark'"
                                >
                                    <Moon :size="13" aria-hidden="true" />
                                    <span>Oscuro</span>
                                </button>
                            </div>
                        </div>

                        <div class="clinic-glass-subtle rounded-3 p-3">
                            <div
                                class="d-flex align-items-center gap-2 clinic-text-xs text-body-secondary mb-2"
                            >
                                <AppWindow :size="14" aria-hidden="true" />
                                <span>Pestaña del navegador</span>
                            </div>
                            <div
                                class="sysparam-preview-tab rounded-2 px-3 py-2 clinic-text-sm fw-medium text-truncate d-flex align-items-center gap-2"
                                :data-bs-theme="previewThemeMode"
                                :title="`Parámetros del Sistema - ${previewAppName}`"
                            >
                                <span
                                    class="sysparam-favicon-preview flex-shrink-0"
                                    aria-hidden="true"
                                >
                                    <AppLogoIcon
                                        :src="previewBranding.active_logo_url"
                                        :variant="previewBranding.logo_variant"
                                    />
                                </span>
                                <span class="text-truncate">
                                    Parámetros del Sistema -
                                    {{ previewAppName }}
                                </span>
                            </div>
                        </div>

                        <div class="clinic-glass-subtle rounded-3 p-3">
                            <div
                                class="d-flex align-items-center justify-content-between gap-2 clinic-text-xs text-body-secondary mb-2"
                            >
                                <span>Barra lateral</span>
                                <button
                                    type="button"
                                    class="btn btn-sm btn-link p-0 text-decoration-none clinic-text-xs d-inline-flex align-items-center gap-1"
                                    @click="
                                        previewSidebarCollapsed =
                                            !previewSidebarCollapsed
                                    "
                                >
                                    <PanelLeftOpen
                                        v-if="previewSidebarCollapsed"
                                        :size="13"
                                        aria-hidden="true"
                                    />
                                    <PanelLeftClose
                                        v-else
                                        :size="13"
                                        aria-hidden="true"
                                    />
                                    <span>{{
                                        previewSidebarCollapsed
                                            ? 'Expandir'
                                            : 'Colapsar'
                                    }}</span>
                                </button>
                            </div>
                            <div
                                class="sysparam-brand-surface rounded-3 p-3"
                                :class="{
                                    'is-collapsed': previewSidebarCollapsed,
                                }"
                                :data-bs-theme="previewThemeMode"
                                :data-collapsible="
                                    previewSidebarCollapsed ? 'icon' : undefined
                                "
                            >
                                <AppLogo
                                    variant="sidebar"
                                    :collapsible="previewSidebarCollapsed"
                                    :branding-override="previewBranding"
                                />
                            </div>
                        </div>

                        <div class="clinic-glass-subtle rounded-3 p-3">
                            <div
                                class="clinic-text-xs text-body-secondary mb-2"
                            >
                                Panel de acceso (Login / Registro)
                            </div>
                            <div class="sysparam-auth-preview rounded-3 p-3">
                                <AppLogo
                                    variant="hero"
                                    tone="on-brand"
                                    :branding-override="previewBranding"
                                />
                            </div>
                        </div>

                        <div class="clinic-glass-subtle rounded-3 p-3">
                            <div
                                class="d-flex align-items-center gap-2 clinic-text-xs text-body-secondary mb-2"
                            >
                                <FileUp :size="14" aria-hidden="true" />
                                <span>Indicador en Nueva Cita</span>
                            </div>
                            <div
                                class="sysparam-preview-tab rounded-2 px-3 py-2 clinic-text-xs fw-medium tabular-nums"
                            >
                                Formato .pdf · Máx.
                                {{ previewMaxFileSizeMb }} MB por archivo
                            </div>
                        </div>

                        <div class="clinic-glass-subtle rounded-3 p-3">
                            <div
                                class="d-flex align-items-center gap-2 clinic-text-xs text-body-secondary mb-2"
                            >
                                <HardDrive :size="14" aria-hidden="true" />
                                <span>Cuota privada por usuario</span>
                            </div>
                            <div
                                class="sysparam-preview-tab rounded-2 px-3 py-2 clinic-text-xs fw-medium tabular-nums"
                            >
                                Almacenamiento privado máx.:
                                {{ previewStorageQuotaMb }} MB
                            </div>
                        </div>

                        <div class="clinic-glass-subtle rounded-3 p-3">
                            <div
                                class="d-flex align-items-center gap-2 clinic-text-xs text-body-secondary mb-2"
                            >
                                <CalendarCheck2 :size="14" aria-hidden="true" />
                                <span>Ciclo inicial de citas</span>
                            </div>
                            <div
                                class="sysparam-preview-tab rounded-2 px-3 py-2 clinic-text-xs fw-medium"
                            >
                                {{
                                    form.auto_confirm_appointments
                                        ? 'Confirmación automática: Confirmada'
                                        : 'Validación manual: Por confirmar'
                                }}
                                ·
                                {{
                                    form.no_show_penalty_enabled
                                        ? 'Penalización 3 ausencias: Activa'
                                        : 'Penalización: Desactivada'
                                }}
                            </div>
                        </div>
                    </div>
                </section>

                <section class="card sysparam-card">
                    <div
                        class="card-header bg-transparent d-flex align-items-center gap-2 py-3 px-4"
                    >
                        <Info
                            :size="16"
                            class="text-body-secondary"
                            aria-hidden="true"
                        />
                        <h2
                            class="clinic-text-title fw-semibold mb-0 text-body"
                        >
                            Trazabilidad y origen
                        </h2>
                    </div>

                    <div class="card-body p-4">
                        <dl class="d-flex flex-column gap-3 mb-0">
                            <div>
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Nombre activo guardado
                                </dt>
                                <dd
                                    class="clinic-text-base fw-semibold text-body mb-0"
                                >
                                    {{ parameters.app_name }}
                                </dd>
                                <dd class="mb-0 mt-1">
                                    <span
                                        class="badge rounded-pill clinic-text-xs"
                                        :class="
                                            parameters.is_custom_app_name
                                                ? 'text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25'
                                                : 'text-bg-secondary bg-opacity-10 text-body-secondary border'
                                        "
                                    >
                                        {{
                                            parameters.is_custom_app_name
                                                ? 'Base de datos (personalizado)'
                                                : `Entorno (${parameters.default_app_name})`
                                        }}
                                    </span>
                                </dd>
                            </div>

                            <div class="border-top pt-3">
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Identidad visual y logotipo
                                </dt>
                                <dd
                                    class="clinic-text-sm fw-semibold text-body mb-0"
                                >
                                    Variante:
                                    {{
                                        parameters.app_logo_variant === 'mono'
                                            ? 'Monocromático'
                                            : 'A color'
                                    }}
                                </dd>
                                <dd class="mb-0 mt-1">
                                    <span
                                        class="badge rounded-pill clinic-text-xs"
                                        :class="
                                            parameters.is_custom_branding
                                                ? 'text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25'
                                                : 'text-bg-secondary bg-opacity-10 text-body-secondary border'
                                        "
                                    >
                                        {{
                                            parameters.is_custom_branding
                                                ? 'Base de datos (personalizada)'
                                                : 'Predeterminada (MedicAraguaney)'
                                        }}
                                    </span>
                                </dd>
                            </div>

                            <div class="border-top pt-3">
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Peso máximo por archivo (Nueva Cita)
                                </dt>
                                <dd
                                    class="clinic-text-base fw-semibold text-body mb-0 tabular-nums"
                                >
                                    {{
                                        parameters.appointment_max_file_size_mb
                                    }}
                                    MB
                                </dd>
                                <dd class="mb-0 mt-1">
                                    <span
                                        class="badge rounded-pill clinic-text-xs tabular-nums"
                                        :class="
                                            parameters.is_custom_appointment_max_file_size_mb
                                                ? 'text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25'
                                                : 'text-bg-secondary bg-opacity-10 text-body-secondary border'
                                        "
                                    >
                                        {{
                                            parameters.is_custom_appointment_max_file_size_mb
                                                ? 'Base de datos (personalizado)'
                                                : `Predeterminado (${parameters.default_appointment_max_file_size_mb} MB)`
                                        }}
                                    </span>
                                </dd>
                            </div>

                            <div class="border-top pt-3">
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Cuota máxima de almacenamiento privado
                                </dt>
                                <dd
                                    class="clinic-text-base fw-semibold text-body mb-0 tabular-nums"
                                >
                                    {{
                                        parameters.user_private_storage_quota_mb
                                    }}
                                    MB
                                </dd>
                                <dd class="mb-0 mt-1">
                                    <span
                                        class="badge rounded-pill clinic-text-xs tabular-nums"
                                        :class="
                                            parameters.is_custom_user_private_storage_quota_mb
                                                ? 'text-bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25'
                                                : 'text-bg-secondary bg-opacity-10 text-body-secondary border'
                                        "
                                    >
                                        {{
                                            parameters.is_custom_user_private_storage_quota_mb
                                                ? 'Base de datos (personalizado)'
                                                : `Predeterminado (${parameters.default_user_private_storage_quota_mb} MB)`
                                        }}
                                    </span>
                                </dd>
                            </div>

                            <div class="border-top pt-3">
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium"
                                >
                                    Confirmación y ausentismo en citas
                                </dt>
                                <dd
                                    class="clinic-text-sm fw-semibold text-body mb-0"
                                >
                                    {{
                                        parameters.auto_confirm_appointments
                                            ? 'Confirmación automática activa'
                                            : 'Confirmación manual (Por confirmar)'
                                    }}
                                </dd>
                                <dd
                                    class="clinic-text-xs text-body-secondary mb-0 mt-1"
                                >
                                    Penalización 3 ausencias:
                                    <strong>
                                        {{
                                            parameters.no_show_penalty_enabled
                                                ? 'Habilitada (1 mes)'
                                                : 'Desactivada'
                                        }}
                                    </strong>
                                </dd>
                            </div>

                            <div class="border-top pt-3">
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium d-flex align-items-center gap-1"
                                >
                                    <Clock :size="13" aria-hidden="true" />
                                    <span>Última modificación</span>
                                </dt>
                                <dd
                                    class="clinic-text-sm text-body mb-0 mt-1 tabular-nums"
                                >
                                    {{ formattedUpdatedAt }}
                                </dd>
                            </div>

                            <div v-if="parameters.updated_by">
                                <dt
                                    class="clinic-text-xs text-body-secondary fw-medium d-flex align-items-center gap-1"
                                >
                                    <UserCheck :size="13" aria-hidden="true" />
                                    <span>Actualizado por</span>
                                </dt>
                                <dd class="clinic-text-sm text-body mb-0 mt-1">
                                    {{ parameters.updated_by.name }}
                                    <span class="text-body-secondary">
                                        ({{ parameters.updated_by.email }})
                                    </span>
                                </dd>
                            </div>
                        </dl>
                    </div>
                </section>
            </aside>
        </div>
    </div>
</template>

<style scoped>
.sysparam-card {
    border: 1px solid var(--bs-border-color);
    border-radius: var(--bs-border-radius-lg);
}

.sysparam-icon-badge {
    width: 2.25rem;
    height: 2.25rem;
    background-color: rgba(var(--bs-primary-rgb), 0.12);
    color: var(--bs-primary);
}

.sysparam-input {
    background-color: var(--clinic-input-bg);
    border-color: var(--clinic-input-border);
    color: var(--bs-body-color);
    transition:
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        box-shadow 150ms cubic-bezier(0.16, 1, 0.3, 1),
        background-color 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.sysparam-input:focus-visible {
    border-color: var(--bs-primary);
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px)
        var(--bs-focus-ring-color);
}

.sysparam-input-unit {
    background-color: var(--bs-tertiary-bg);
    border-color: var(--clinic-input-border);
    color: var(--bs-body-color);
}

.sysparam-input-conflict,
.sysparam-input-conflict:focus-visible {
    border-width: 2px;
    border-style: dashed;
    border-color: var(--bs-danger);
    background-color: rgba(var(--bs-danger-rgb), 0.08);
    box-shadow: 0 0 0 3px rgba(var(--bs-danger-rgb), 0.18);
}

.sysparam-conflict-alert {
    border: 2px dashed var(--bs-danger);
    background-color: rgba(var(--bs-danger-rgb), 0.09);
}

.sysparam-checklist {
    background-color: var(--bs-tertiary-bg);
    border: 1px solid var(--bs-border-color);
}

.sysparam-preview-tab {
    background-color: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-body-color);
}

.sysparam-logo-preview {
    width: 2rem;
    height: 2rem;
}

.sysparam-logo-svg {
    width: 1.1rem;
    height: 1.1rem;
}

.sysparam-fieldset {
    border: 0;
    margin: 0;
    padding: 0;
    min-width: 0;
}

.sysparam-color-row {
    display: flex;
    align-items: center;
    gap: 0.5rem;
}

.sysparam-color-swatch {
    width: 3rem;
    min-width: 3rem;
    height: 2.75rem;
    padding: 0.25rem;
    border-radius: var(--bs-border-radius);
    border-color: var(--clinic-input-border);
    background-color: var(--clinic-input-bg);
    cursor: pointer;
}

.sysparam-preset-dots {
    display: inline-flex;
    align-items: center;
}

.sysparam-preset-dot {
    width: 0.7rem;
    height: 0.7rem;
    border-radius: 9999px;
    border: 1px solid rgba(255, 255, 255, 0.75);
}

.sysparam-preset-dot + .sysparam-preset-dot {
    margin-left: -0.2rem;
}

.sysparam-variant-card {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    min-height: 4rem;
    padding: 0.75rem;
    border-radius: var(--bs-border-radius-lg);
    border: 1px solid var(--bs-border-color);
    background-color: var(--clinic-glass-subtle-bg);
    color: var(--bs-body-color);
    cursor: pointer;
    transition:
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        background-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        box-shadow 150ms cubic-bezier(0.16, 1, 0.3, 1),
        transform 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.sysparam-variant-card:hover:not(:disabled) {
    border-color: rgba(var(--bs-primary-rgb), 0.45);
    transform: translate3d(0, -1px, 0);
}

.sysparam-variant-card:focus-visible {
    outline: none;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px)
        var(--bs-focus-ring-color);
}

.sysparam-variant-card.is-selected {
    border-color: var(--bs-primary);
    background-color: rgba(var(--bs-primary-rgb), 0.1);
    box-shadow: 0 0 0 1px rgba(var(--bs-primary-rgb), 0.25);
}

.sysparam-variant-thumb,
.sysparam-upload-preview {
    width: 3.125rem;
    height: 3.125rem;
    flex-shrink: 0;
    padding: 0.25rem;
    border-radius: var(--bs-border-radius);
    border: 1px solid var(--bs-border-color);
    background-color: var(--bs-body-bg);
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.sysparam-touch-btn {
    min-height: 2.75rem;
}

.sysparam-toggle-btn {
    min-height: 2rem;
}

.sysparam-favicon-preview {
    width: 1.125rem;
    height: 1.125rem;
    display: inline-flex;
    align-items: center;
    justify-content: center;
}

.sysparam-brand-surface {
    background-color: var(--bs-body-bg);
    border: 1px solid var(--bs-border-color);
    color: var(--bs-body-color);
    overflow: hidden;
    display: flex;
    align-items: center;
}

.sysparam-brand-surface.is-collapsed {
    justify-content: center;
}

.sysparam-auth-preview {
    background:
        radial-gradient(
            circle at 12% 10%,
            rgba(255, 255, 255, 0.14),
            transparent 48%
        ),
        linear-gradient(
            155deg,
            var(--clinic-banner-start) 0%,
            var(--clinic-banner-end) 100%
        );
    border: 1px solid rgba(255, 255, 255, 0.18);
    overflow: hidden;
}

.sysparam-alert-enter-active,
.sysparam-alert-leave-active {
    transition:
        opacity 180ms cubic-bezier(0.16, 1, 0.3, 1),
        transform 180ms cubic-bezier(0.16, 1, 0.3, 1);
}

.sysparam-alert-enter-from,
.sysparam-alert-leave-to {
    opacity: 0;
    transform: translate3d(0, -4px, 0);
}

.sysparam-btn,
.sysparam-recovery-chip {
    transition:
        background-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        border-color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        color 150ms cubic-bezier(0.16, 1, 0.3, 1),
        transform 150ms cubic-bezier(0.16, 1, 0.3, 1);
}

.sysparam-btn:focus-visible,
.sysparam-recovery-chip:focus-visible {
    outline: none;
    box-shadow: 0 0 0 var(--bs-focus-ring-width, 3px)
        var(--bs-focus-ring-color);
}

.sysparam-btn:active:not(:disabled),
.sysparam-recovery-chip:active:not(:disabled) {
    transform: scale(0.98);
}

.sysparam-btn-submit:disabled {
    opacity: 1;
    background-color: var(--bs-secondary-bg);
    border-color: var(--bs-border-color);
    color: var(--bs-secondary-color);
    cursor: not-allowed;
}

@media (min-width: 992px) {
    .sysparam-inspector {
        position: sticky;
        top: 5rem;
    }
}

@media (prefers-reduced-motion: reduce) {
    .sysparam-input,
    .sysparam-btn,
    .sysparam-recovery-chip,
    .sysparam-variant-card,
    .sysparam-alert-enter-active,
    .sysparam-alert-leave-active {
        transition: none;
    }

    .sysparam-btn:active:not(:disabled),
    .sysparam-recovery-chip:active:not(:disabled),
    .sysparam-variant-card:hover:not(:disabled) {
        transform: none;
    }
}
</style>

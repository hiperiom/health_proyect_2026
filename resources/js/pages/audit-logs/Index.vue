<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { Eye, RefreshCw, Search } from '@lucide/vue';
import { computed, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import TableSkeletonRows from '@/components/TableSkeletonRows.vue';
import type { TableSkeletonColumn } from '@/components/TableSkeletonRows.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import {
    Sheet,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
} from '@/components/ui/sheet';
import { dashboard } from '@/routes';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Auditoría', href: '/audit-logs' },
        ],
    }),
});

type AuditLogUser = {
    id: number;
    name: string;
    email: string;
};

type AuditLogItem = {
    id: number;
    action: string;
    target_resource: string;
    target_id: number | null;
    payload: Record<string, unknown> | null;
    ip_address: string | null;
    performed_at: string | null;
    performed_at_human: string | null;
    user: AuditLogUser | null;
};

type Props = {
    items: {
        data: AuditLogItem[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    availableActions?: string[];
    filters?: {
        search?: string | null;
        action?: string | null;
        per_page?: number;
    };
};

const props = withDefaults(defineProps<Props>(), {
    availableActions: () => ['INSERT', 'UPDATE', 'DELETE', 'SELECT'],
});

const filters = computed(() => props.filters ?? {});
const search = ref<string>(props.filters?.search ?? '');
const selectedAction = ref<string>(
    props.filters?.action && props.filters.action !== ''
        ? props.filters.action
        : 'all',
);
const perPage = ref<string>(
    props.filters?.per_page && [10, 50, 100].includes(props.filters.per_page)
        ? String(props.filters.per_page)
        : '10',
);

const detailOpen = ref(false);
const selectedLog = ref<AuditLogItem | null>(null);
const isReloading = ref(false);
const isLoading = ref(false);

const skeletonColumns: TableSkeletonColumn[] = [
    { variant: 'two-line', widthClass: 'w-28' },
    { variant: 'two-line', widthClass: 'w-32' },
    { variant: 'badge', widthClass: 'w-20' },
    { variant: 'text', widthClass: 'w-36' },
    { variant: 'text', widthClass: 'w-24' },
    { variant: 'actions', align: 'right' },
];

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(extra: Record<string, string | number> = {}) {
    const query: Record<string, string | number> = { ...extra };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (selectedAction.value !== 'all') {
        query.action = selectedAction.value;
    }

    if (perPage.value !== '10') {
        query.per_page = perPage.value;
    }

    return query;
}

function applyFilters(): void {
    router.get('/audit-logs', buildQuery({ page: 1 }), {
        preserveState: true,
        replace: true,
        preserveScroll: true,
        onStart: () => {
            isLoading.value = true;
        },
        onFinish: () => {
            isLoading.value = false;
        },
    });
}

function navigateToPage(pageNumber: number): void {
    router.get(
        '/audit-logs',
        { ...filters.value, page: pageNumber },
        {
            preserveState: true,
            preserveScroll: true,
            onStart: () => {
                isLoading.value = true;
            },
            onFinish: () => {
                isLoading.value = false;
            },
        },
    );
}

function reloadLogs(): void {
    isReloading.value = true;
    isLoading.value = true;
    router.reload({
        only: ['items'],
        onFinish: () => {
            isReloading.value = false;
            isLoading.value = false;
        },
    });
}

function openDetail(item: AuditLogItem): void {
    selectedLog.value = item;
    detailOpen.value = true;
}

watch(search, () => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => applyFilters(), 300);
});

watch(selectedAction, () => applyFilters());
watch(perPage, () => applyFilters());

function actionBadgeClass(action: string): string {
    switch (action) {
        case 'INSERT':
            return 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300';
        case 'UPDATE':
            return 'bg-sky-100 text-sky-800 dark:bg-sky-950/60 dark:text-sky-300';
        case 'DELETE':
            return 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-300';
        default:
            return 'bg-muted text-muted-foreground';
    }
}

const formattedPayload = computed(() => {
    if (!selectedLog.value?.payload) {
        return '{}';
    }

    return JSON.stringify(selectedLog.value.payload, null, 2);
});
</script>

<template>
    <div class="crud-page">
        <Head title="Auditoría" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="Auditoría"
                description="Trazabilidad cronológica de solicitudes y operaciones registradas"
            />
            <div class="crud-toolbar">
                <div class="crud-search-input">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="audit-logs-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar por recurso, usuario o IP..."
                        class="bg-card pl-8"
                    />
                </div>
                <div class="flex items-center gap-2">
                    <Select v-model="selectedAction">
                        <SelectTrigger
                            class="w-full bg-card sm:w-40"
                            aria-label="Filtrar por acción"
                        >
                            <SelectValue placeholder="Todas las acciones" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todas las acciones</SelectItem>
                            <SelectItem
                                v-for="action in availableActions"
                                :key="action"
                                :value="action"
                            >
                                {{ action }}
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="shrink-0 bg-card"
                        aria-label="Recargar registros de auditoría"
                        :disabled="isReloading"
                        @click="reloadLogs"
                    >
                        <RefreshCw
                            class="size-4"
                            :class="{ 'animate-spin': isReloading }"
                        />
                    </Button>
                </div>
            </div>
        </div>

        <div class="clinic-mobile-card-list d-md-none" :aria-busy="isLoading">
            <template v-if="isLoading">
                <div
                    v-for="idx in items.data.length || 4"
                    :key="`audit-mobile-skel-${idx}`"
                    class="clinic-mobile-record-card"
                    aria-hidden="true"
                >
                    <div class="clinic-mobile-record-header">
                        <span class="clinic-skeleton" style="width: 55%; height: 1rem" />
                        <span class="clinic-skeleton" style="width: 4.5rem; height: 1.35rem; border-radius: 9999px" />
                    </div>
                    <div class="clinic-mobile-record-meta">
                        <span class="clinic-skeleton" style="width: 80%; height: 0.9rem" />
                        <span class="clinic-skeleton" style="width: 75%; height: 0.9rem" />
                    </div>
                </div>
            </template>

            <div v-else-if="!items.data.length" class="clinic-mobile-record-empty">
                No se encontraron registros de auditoría.
            </div>

            <article
                v-for="item in items.data"
                v-else
                :key="`audit-mobile-${item.id}`"
                class="clinic-mobile-record-card is-tappable"
                tabindex="0"
                @click="openDetail(item)"
                @keydown.enter.prevent="openDetail(item)"
            >
                <div class="clinic-mobile-record-header">
                    <div class="min-w-0">
                        <div class="clinic-text-sm fw-semibold text-body font-monospace text-break">
                            {{ item.target_resource }}<span v-if="item.target_id !== null" class="text-body-secondary ms-1 clinic-tabular">#{{ item.target_id }}</span>
                        </div>
                        <div class="clinic-text-xs text-body-secondary clinic-tabular">
                            {{ item.performed_at ?? '—' }}
                        </div>
                    </div>
                    <span
                        class="badge rounded-pill clinic-text-xs fw-semibold flex-shrink-0"
                        :class="actionBadgeClass(item.action)"
                    >
                        {{ item.action }}
                    </span>
                </div>

                <div class="clinic-mobile-record-meta">
                    <div class="clinic-mobile-record-meta-item">
                        <span class="clinic-mobile-record-meta-label">Usuario</span>
                        <span class="clinic-mobile-record-meta-value text-truncate">
                            {{ item.user?.name ?? 'Sistema' }}
                        </span>
                    </div>
                    <div class="clinic-mobile-record-meta-item">
                        <span class="clinic-mobile-record-meta-label">IP</span>
                        <span class="clinic-mobile-record-meta-value clinic-tabular">
                            {{ item.ip_address ?? '—' }}
                        </span>
                    </div>
                </div>

                <div class="clinic-mobile-record-footer">
                    <span class="clinic-text-xs text-body-secondary text-truncate">
                        {{ item.performed_at_human ?? '' }}
                    </span>
                    <div class="clinic-mobile-record-actions">
                        <button
                            type="button"
                            class="btn btn-sm btn-outline-secondary d-inline-flex align-items-center gap-1"
                            style="min-height: 2.75rem"
                            @click.stop="openDetail(item)"
                        >
                            <Eye :size="15" aria-hidden="true" />
                            <span>Ver detalle</span>
                        </button>
                    </div>
                </div>
            </article>
        </div>

        <div class="crud-table-card d-none d-md-block" :aria-busy="isLoading">
            <table class="crud-table">
                <thead class="crud-table-head">
                    <tr>
                        <th class="crud-table-th">Fecha y hora</th>
                        <th class="crud-table-th">Usuario</th>
                        <th class="crud-table-th">Acción</th>
                        <th class="crud-table-th">Recurso</th>
                        <th class="crud-table-th">IP</th>
                        <th class="crud-table-th text-right">Detalle</th>
                    </tr>
                </thead>
                <TableSkeletonRows
                    v-if="isLoading"
                    :columns="skeletonColumns"
                    :rows="items.data.length || 6"
                    label="Cargando registros de auditoría..."
                />
                <tbody v-else class="crud-table-body">
                    <tr
                        v-for="item in items.data"
                        :key="item.id"
                        class="crud-table-row"
                    >
                        <td class="crud-table-cell whitespace-nowrap tabular-nums">
                            <p class="font-medium text-foreground">
                                {{ item.performed_at ?? '—' }}
                            </p>
                            <p class="text-xs text-muted-foreground">
                                {{ item.performed_at_human ?? '' }}
                            </p>
                        </td>
                        <td class="crud-table-cell">
                            <p class="font-medium text-foreground">
                                {{ item.user?.name ?? 'Sistema' }}
                            </p>
                            <p
                                v-if="item.user?.email"
                                class="text-xs text-muted-foreground"
                            >
                                {{ item.user.email }}
                            </p>
                        </td>
                        <td class="crud-table-cell">
                            <span
                                class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                :class="actionBadgeClass(item.action)"
                            >
                                {{ item.action }}
                            </span>
                        </td>
                        <td class="crud-table-cell">
                            <span class="font-mono text-xs text-foreground">
                                {{ item.target_resource }}
                            </span>
                            <span
                                v-if="item.target_id !== null"
                                class="ml-1.5 text-xs text-muted-foreground tabular-nums"
                            >
                                #{{ item.target_id }}
                            </span>
                        </td>
                        <td
                            class="crud-table-cell whitespace-nowrap text-muted-foreground tabular-nums"
                        >
                            {{ item.ip_address ?? '—' }}
                        </td>
                        <td class="crud-table-cell text-right">
                            <Button
                                type="button"
                                variant="ghost"
                                size="icon"
                                class="size-9"
                                aria-label="Ver detalle del evento"
                                @click="openDetail(item)"
                            >
                                <Eye class="size-4" />
                            </Button>
                        </td>
                    </tr>
                    <tr v-if="!items.data.length">
                        <td colspan="6" class="crud-table-empty">
                            No se encontraron registros de auditoría.
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="crud-pagination">
            <div class="text-sm text-muted-foreground tabular-nums">
                <template v-if="items.total > 0">
                    Mostrando {{ items.from }} a {{ items.to }} de
                    {{ items.total }} resultados.
                </template>
                <template v-else>Mostrando 0 resultados.</template>
            </div>
            <div class="crud-pagination-controls">
                <div class="flex items-center gap-2">
                    <span class="text-sm text-muted-foreground"
                        >Por página</span
                    >
                    <Select v-model="perPage">
                        <SelectTrigger class="w-20 bg-card">
                            <SelectValue />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="10">10</SelectItem>
                            <SelectItem value="50">50</SelectItem>
                            <SelectItem value="100">100</SelectItem>
                        </SelectContent>
                    </Select>
                </div>
                <div class="flex items-center gap-2">
                    <Button
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        :disabled="isLoading || items.current_page <= 1"
                        @click="navigateToPage(items.current_page - 1)"
                    >
                        Anterior
                    </Button>
                    <Button
                        variant="outline"
                        size="sm"
                        class="bg-card"
                        :disabled="isLoading || items.current_page >= items.last_page"
                        @click="navigateToPage(items.current_page + 1)"
                    >
                        Siguiente
                    </Button>
                </div>
            </div>
        </div>

        <Sheet v-model:open="detailOpen">
            <SheetContent class="sm:max-w-lg">
                <SheetHeader>
                    <SheetTitle class="tabular-nums">
                        Evento #{{ selectedLog?.id }}
                    </SheetTitle>
                    <SheetDescription>
                        Detalle completo de la operación registrada por el
                        sistema de auditoría.
                    </SheetDescription>
                </SheetHeader>

                <div v-if="selectedLog" class="space-y-5 px-4 pb-6">
                    <dl class="grid grid-cols-2 gap-3 text-sm">
                        <div class="rounded-lg border border-border p-3">
                            <dt class="text-xs text-muted-foreground">Acción</dt>
                            <dd class="mt-1">
                                <span
                                    class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                    :class="actionBadgeClass(selectedLog.action)"
                                >
                                    {{ selectedLog.action }}
                                </span>
                            </dd>
                        </div>
                        <div class="rounded-lg border border-border p-3">
                            <dt class="text-xs text-muted-foreground">Fecha</dt>
                            <dd class="mt-1 font-medium tabular-nums">
                                {{ selectedLog.performed_at ?? '—' }}
                            </dd>
                        </div>
                        <div
                            class="col-span-2 rounded-lg border border-border p-3"
                        >
                            <dt class="text-xs text-muted-foreground">
                                Recurso objetivo
                            </dt>
                            <dd class="mt-1 font-mono text-xs text-foreground">
                                {{ selectedLog.target_resource }}
                                <span
                                    v-if="selectedLog.target_id !== null"
                                    class="text-muted-foreground tabular-nums"
                                >
                                    #{{ selectedLog.target_id }}
                                </span>
                            </dd>
                        </div>
                        <div class="rounded-lg border border-border p-3">
                            <dt class="text-xs text-muted-foreground">
                                Usuario
                            </dt>
                            <dd class="mt-1 font-medium">
                                {{ selectedLog.user?.name ?? 'Sistema' }}
                            </dd>
                        </div>
                        <div class="rounded-lg border border-border p-3">
                            <dt class="text-xs text-muted-foreground">
                                Dirección IP
                            </dt>
                            <dd class="mt-1 font-mono text-xs tabular-nums">
                                {{ selectedLog.ip_address ?? '—' }}
                            </dd>
                        </div>
                    </dl>

                    <div class="space-y-2">
                        <p class="text-xs font-medium text-muted-foreground">
                            Payload de la solicitud
                        </p>
                        <pre
                            class="max-h-80 overflow-auto rounded-lg border border-border bg-muted/60 p-3 font-mono text-xs leading-relaxed text-foreground"
                        >{{ formattedPayload }}</pre>
                    </div>
                </div>
            </SheetContent>
        </Sheet>
    </div>
</template>

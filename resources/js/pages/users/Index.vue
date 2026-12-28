<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import {
    CircleCheck,
    HelpCircle,
    Plus,
    RefreshCw,
    Search,
    X,
} from '@lucide/vue';
import { driver } from 'driver.js';
import 'driver.js/dist/driver.css';
import { computed, onUnmounted, ref, watch } from 'vue';
import Heading from '@/components/Heading.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import UserDialogs from '@/components/UserDialogs.vue';
import UserFormSheet from '@/components/UserFormSheet.vue';
import UserTable from '@/components/UserTable.vue';
import { dashboard } from '@/routes';
import {
    assignRoles as assignRolesRoute,
    destroy,
    index,
    resetPassword as resetPasswordRoute,
} from '@/routes/users';
import type {
    MunicipalityOption,
    RoleOption,
    StateOption,
    UserGenderOption,
    UserModel,
    UserNacionalityOption,
    UserStatusOption,
} from '@/types/users';

const page = usePage();

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Usuarios', href: index().url },
        ],
    }),
});
const temporaryPassword = ref<string | null>(
    (page.flash as { temporary_password?: string } | undefined)
        ?.temporary_password ?? null,
);

const removeFlashListener = router.on('flash', (event) => {
    const flash = (event as CustomEvent).detail?.flash as
        | { temporary_password?: string }
        | undefined;

    if (flash?.temporary_password) {
        temporaryPassword.value = flash.temporary_password;
    }
});

onUnmounted(() => {
    removeFlashListener();
});

type Props = {
    items: {
        data: UserModel[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number;
        to: number;
    };
    item?: UserModel;
    availableRoles?: RoleOption[];
    availableStatuses?: UserStatusOption[];
    availableNacionalities?: UserNacionalityOption[];
    availableGenders?: UserGenderOption[];
    availableStates?: StateOption[];
    availableMunicipalities?: MunicipalityOption[];
    filters?: {
        search?: string;
        role?: string;
        per_page?: number;
    };
};

const props = withDefaults(defineProps<Props>(), {
    availableRoles: () => [],
    availableStatuses: () => [],
    availableNacionalities: () => [],
    availableGenders: () => [],
    availableStates: () => [],
    availableMunicipalities: () => [],
});

const availableRoles = computed<RoleOption[]>(() => props.availableRoles);

const open = ref(Boolean(props.item));
const editingItem = ref<UserModel | null>(props.item ?? null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<UserModel | null>(null);
const deleteError = ref<string | null>(null);
const resetDialogOpen = ref(false);
const itemToReset = ref<UserModel | null>(null);
const resetError = ref<string | null>(null);
const assignRoleOpen = ref(false);
const roleItem = ref<UserModel | null>(null);
const selectedRoleIds = ref<number[]>(props.item?.role_ids ?? []);
const roleError = ref<string | null>(null);
const search = ref<string>(props.filters?.search ?? '');
const roleFilter = ref<string>(
    props.filters?.role && props.filters.role !== ''
        ? props.filters.role
        : 'all',
);
const perPage = ref<string>(
    props.filters?.per_page && [10, 50, 100].includes(props.filters.per_page)
        ? String(props.filters.per_page)
        : '10',
);

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

const isNavigating = ref(false);

function applyFilters() {
    const query: Record<string, string | number> = { page: 1 };

    if (search.value.trim() !== '') {
        query.search = search.value;
    }

    if (roleFilter.value !== 'all') {
        query.role = roleFilter.value;
    }

    if (perPage.value !== '10') {
        query.per_page = perPage.value;
    }

    router.get(index().url, query, {
        preserveState: true,
        replace: true,
        preserveScroll: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

watch(search, () => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => applyFilters(), 300);
});

watch(roleFilter, () => applyFilters());
watch(perPage, () => applyFilters());

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            editingItem.value = null;
            selectedRoleIds.value = [];
        }
    },
);

watch(
    () => page.props.errors,
    (errors: Record<string, string> | undefined) => {
        roleError.value = errors?.role_ids ?? null;
    },
    { immediate: true },
);

function reloadList() {
    router.get(index().url, {}, {
        preserveState: false,
        preserveScroll: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

function navigateToPage(page: number) {
    router.get(index().url, { ...props.filters, page }, {
        preserveState: true,
        preserveScroll: true,
        onStart: () => {
            isNavigating.value = true;
        },
        onFinish: () => {
            isNavigating.value = false;
        },
    });
}

function openEditSheet(item: UserModel) {
    editingItem.value = item;
    selectedRoleIds.value = item.role_ids ?? [];
    open.value = true;
}

function openCreateSheet() {
    editingItem.value = null;
    selectedRoleIds.value = [];
    open.value = true;
}

function onFormSuccess() {
    open.value = false;
    editingItem.value = null;
}

function onPhotoUpdated(url: string | null) {
    if (editingItem.value) {
        editingItem.value = { ...editingItem.value, photoUrl: url };
    }
}

function confirmDelete(item: UserModel) {
    itemToDelete.value = item;
    deleteError.value = null;
    deleteDialogOpen.value = true;
}

function confirmResetPassword(item: UserModel) {
    itemToReset.value = item;
    resetError.value = null;
    resetDialogOpen.value = true;
}

function openAssignRole(item: UserModel) {
    roleItem.value = item;
    roleError.value = null;
    selectedRoleIds.value = item.role_ids ?? [];
    assignRoleOpen.value = true;
}

function deleteItem() {
    if (!itemToDelete.value) {
        return;
    }

    deleteError.value = null;

    router.delete(destroy({ user: itemToDelete.value.id }), {
        preserveScroll: true,
        onSuccess: (pageResponse) => {
            const flashToast = (
                pageResponse.flash as
                    | { toast?: { type?: string; message?: string } }
                    | undefined
            )?.toast;

            if (flashToast?.type === 'error') {
                deleteError.value =
                    flashToast.message ?? 'No se pudo eliminar el usuario.';

                return;
            }

            deleteDialogOpen.value = false;
            itemToDelete.value = null;
        },
    });
}

function resetPassword() {
    if (!itemToReset.value) {
        return;
    }

    resetError.value = null;

    router.patch(
        resetPasswordRoute({ user: itemToReset.value.id }),
        {},
        {
            preserveScroll: true,
            onSuccess: (pageResponse) => {
                const flashToast = (
                    pageResponse.flash as
                        | { toast?: { type?: string; message?: string } }
                        | undefined
                )?.toast;

                if (flashToast?.type === 'error') {
                    resetError.value =
                        flashToast.message ??
                        'No se pudo restablecer la contraseña.';

                    return;
                }

                resetDialogOpen.value = false;
                itemToReset.value = null;
            },
        },
    );
}

function assignRole() {
    if (!roleItem.value) {
        return;
    }

    roleError.value = null;

    router.patch(
        assignRolesRoute({ user: roleItem.value.id }),
        { role_ids: selectedRoleIds.value },
        {
            preserveScroll: true,
            onSuccess: (pageResponse) => {
                const flashToast = (
                    pageResponse.flash as
                        | { toast?: { type?: string; message?: string } }
                        | undefined
                )?.toast;

                if (flashToast?.type === 'error') {
                    roleError.value =
                        flashToast.message ??
                        'No se pudieron guardar los roles.';

                    return;
                }

                assignRoleOpen.value = false;
                roleItem.value = null;
            },
            onError: (errors: Record<string, string>) => {
                roleError.value =
                    errors?.role_ids ??
                    Object.values(errors)[0] ??
                    'No se pudieron guardar los roles.';
            },
        },
    );
}

const startTour = () => {
    const driverObj = driver({
        showProgress: true,
        progressText: '{{current}} de {{total}}',
        animate: true,
        allowClose: true,
        overlayOpacity: 0.5,
        nextBtnText: 'Siguiente →',
        prevBtnText: '← Anterior',
        doneBtnText: 'Finalizar',
        steps: [
            {
                element: '#tour-search',
                popover: {
                    title: '🔍 Buscar Usuarios',
                    description:
                        'Escribe el nombre o correo para filtrar la lista en tiempo real.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-filter',
                popover: {
                    title: '🛡️ Filtrar por Rol',
                    description:
                        'Selecciona un rol específico para ver únicamente los usuarios que poseen ese perfil.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-new-btn',
                popover: {
                    title: '➕ Crear Nuevo Usuario',
                    description:
                        'Haz clic aquí para abrir el panel lateral y registrar un nuevo usuario.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-table',
                popover: {
                    title: '📋 Tabla de Registros',
                    description:
                        'Aquí se listan todos los usuarios con su foto, nombre, correo y rol.',
                    side: 'top',
                    align: 'start',
                },
            },
            {
                element: '#tour-actions',
                popover: {
                    title: '⚙️ Acciones por Usuario',
                    description:
                        'Usa este menú para Editar, Asignar Rol, Resetear Contraseña o Eliminar un usuario.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-pagination',
                popover: {
                    title: '📄 Paginación y Controles',
                    description:
                        'Navega entre las páginas y ajusta la cantidad de registros por página.',
                    side: 'top',
                    align: 'end',
                },
            },
        ],
    });

    driverObj.drive();
};
</script>

<template>
    <Head title="Usuarios" />

    <div class="crud-page">
        <div class="crud-header">
            <Heading
                variant="page"
                title="Usuarios"
                description="Gestión de usuarios y sus perfiles del sistema"
            />
            <div class="crud-toolbar">
                <div class="crud-search-input" id="tour-search">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 h-4 w-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="users-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar por nombre o correo..."
                        class="bg-card pl-8"
                    />
                </div>
                <div class="flex items-center gap-2">
                    <div id="tour-filter" class="flex-1 sm:flex-none">
                        <Select v-model="roleFilter">
                            <SelectTrigger class="w-full bg-card sm:w-40">
                                <SelectValue placeholder="Todos los roles" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all"
                                    >Todos los roles</SelectItem
                                >
                                <SelectItem
                                    v-for="role in availableRoles"
                                    :key="role.value"
                                    :value="role.value"
                                >
                                    {{ role.label }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>
                    <Button
                        variant="outline"
                        size="icon"
                        class="shrink-0 bg-card"
                        :disabled="isNavigating"
                        @click="reloadList"
                        aria-label="Recargar listado"
                        title="Recargar listado"
                    >
                        <RefreshCw
                            class="h-4 w-4"
                            :class="{ 'animate-spin': isNavigating }"
                        />
                    </Button>
                    <Button
                        id="tour-new-btn"
                        class="shrink-0"
                        @click="openCreateSheet"
                    >
                        <Plus class="h-4 w-4" />
                        <span class="hidden sm:inline">Nuevo usuario</span>
                        <span class="sm:hidden">Nuevo</span>
                    </Button>
                    <Button
                        variant="outline"
                        size="icon"
                        class="shrink-0 bg-card"
                        @click="startTour"
                        aria-label="Guía del módulo"
                        title="Guía del módulo"
                    >
                        <HelpCircle class="h-4 w-4" />
                    </Button>
                </div>
            </div>
        </div>

        <UserFormSheet
            v-model:open="open"
            :editing-item="editingItem"
            :available-statuses="availableStatuses"
            :available-nacionalities="availableNacionalities"
            :available-genders="availableGenders"
            :available-states="availableStates"
            :available-municipalities="availableMunicipalities"
            @success="onFormSuccess"
            @photo-updated="onPhotoUpdated"
        />

        <UserDialogs
            v-model:delete-open="deleteDialogOpen"
            :item-to-delete="itemToDelete"
            :delete-error="deleteError"
            v-model:reset-open="resetDialogOpen"
            :item-to-reset="itemToReset"
            :reset-error="resetError"
            v-model:assign-open="assignRoleOpen"
            :role-item="roleItem"
            :available-roles="availableRoles"
            v-model:selected-role-ids="selectedRoleIds"
            :role-error="roleError"
            @confirm-delete="deleteItem"
            @confirm-reset="resetPassword"
            @confirm-assign="assignRole"
        />

        <Alert
            v-if="temporaryPassword"
            variant="default"
            class="relative border-emerald-500/40 bg-emerald-50 dark:bg-emerald-950/60"
        >
            <CircleCheck class="h-4 w-4" />
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="absolute top-2 right-2 h-7 w-7"
                aria-label="Cerrar alerta"
                @click="temporaryPassword = null"
            >
                <X class="h-4 w-4" />
            </Button>
            <AlertTitle>Usuario creado exitosamente</AlertTitle>
            <AlertDescription>
                La contraseña temporal para este usuario es:
                <strong class="mt-2 block font-mono text-lg">{{
                    temporaryPassword
                }}</strong>
                <p class="mt-2 text-sm">
                    Comparta esta contraseña de forma segura con el usuario. Se
                    le solicitará cambiarla en el primer inicio de sesión.
                </p>
            </AlertDescription>
        </Alert>

        <UserTable
            :items="items"
            :loading="isNavigating"
            v-model:per-page="perPage"
            @navigate="navigateToPage"
            @edit="openEditSheet"
            @assign-role="openAssignRole"
            @reset-password="confirmResetPassword"
            @delete="confirmDelete"
        />
    </div>
</template>

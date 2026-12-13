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
import DoctorDetailSheet from '@/components/doctors/DoctorDetailSheet.vue';
import DoctorFormSheet from '@/components/doctors/DoctorFormSheet.vue';
import DoctorTable from '@/components/doctors/DoctorTable.vue';
import Heading from '@/components/Heading.vue';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { dashboard } from '@/routes';
import { index as organizerIndexRoute } from '@/routes/appointment-organizer';
import {
    destroy,
    index,
    toggleActive as toggleActiveRoute,
} from '@/routes/doctors';
import type {
    AvatarPresetOption,
    DoctorHealthCenterOption,
    DoctorModel,
    DoctorParishOption,
    DoctorSpecialtyItem,
} from '@/types/doctors';
import type {
    MunicipalityOption,
    StateOption,
    UserGenderOption,
    UserNacionalityOption,
    UserStatusOption,
} from '@/types/users';

defineOptions({
    layout: () => ({
        breadcrumbs: [
            { title: 'Panel Principal', href: dashboard().url },
            { title: 'Doctores', href: index().url },
        ],
    }),
});

const page = usePage();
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
        data: DoctorModel[];
        current_page: number;
        last_page: number;
        per_page: number;
        total: number;
        from: number | null;
        to: number | null;
    };
    item?: DoctorModel;
    availableStatuses?: UserStatusOption[];
    availableNacionalities?: UserNacionalityOption[];
    availableGenders?: UserGenderOption[];
    availableSpecialties?: DoctorSpecialtyItem[];
    availableHealthCenters?: DoctorHealthCenterOption[];
    availableStates?: StateOption[];
    availableMunicipalities?: MunicipalityOption[];
    availableParishes?: DoctorParishOption[];
    availableAvatars?: AvatarPresetOption[];
    filters?: {
        search?: string;
        specialty_id?: string;
        status?: string;
        per_page?: number;
    };
};

const props = withDefaults(defineProps<Props>(), {
    availableStatuses: () => [],
    availableNacionalities: () => [],
    availableGenders: () => [],
    availableSpecialties: () => [],
    availableHealthCenters: () => [],
    availableStates: () => [],
    availableMunicipalities: () => [],
    availableParishes: () => [],
    availableAvatars: () => [],
});

const open = ref(Boolean(props.item));
const editingItem = ref<DoctorModel | null>(props.item ?? null);
const detailOpen = ref(false);
const viewingItem = ref<DoctorModel | null>(null);
const deleteDialogOpen = ref(false);
const itemToDelete = ref<DoctorModel | null>(null);
const isNavigating = ref(false);

const search = ref<string>(props.filters?.search ?? '');
const specialtyFilter = ref<string>(
    props.filters?.specialty_id && props.filters.specialty_id !== ''
        ? String(props.filters.specialty_id)
        : 'all',
);
const statusFilter = ref<string>(
    props.filters?.status &&
        ['active', 'inactive'].includes(props.filters.status)
        ? props.filters.status
        : 'all',
);
const perPage = ref<string>(
    props.filters?.per_page &&
        [10, 25, 50, 100].includes(Number(props.filters.per_page))
        ? String(props.filters.per_page)
        : '10',
);

let searchDebounce: ReturnType<typeof setTimeout> | null = null;

function buildQuery(pageNumber: number): Record<string, string | number> {
    const query: Record<string, string | number> = { page: pageNumber };

    if (search.value.trim() !== '') {
        query.search = search.value.trim();
    }

    if (specialtyFilter.value !== 'all') {
        query.specialty_id = specialtyFilter.value;
    }

    if (statusFilter.value !== 'all') {
        query.status = statusFilter.value;
    }

    if (perPage.value !== '10') {
        query.per_page = perPage.value;
    }

    return query;
}

function applyFilters(): void {
    router.get(index().url, buildQuery(1), {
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

function reloadList(): void {
    router.get(
        index().url,
        {},
        {
            preserveState: false,
            preserveScroll: true,
            onStart: () => {
                isNavigating.value = true;
            },
            onFinish: () => {
                isNavigating.value = false;
            },
        },
    );
}

function navigateToPage(pageNumber: number): void {
    router.get(index().url, buildQuery(pageNumber), {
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

watch(search, () => {
    if (searchDebounce) {
        clearTimeout(searchDebounce);
    }

    searchDebounce = setTimeout(() => applyFilters(), 300);
});

watch(specialtyFilter, () => applyFilters());
watch(statusFilter, () => applyFilters());
watch(perPage, () => applyFilters());

watch(open, (isOpen) => {
    if (!isOpen) {
        editingItem.value = null;
    }
});

watch(detailOpen, (isOpen) => {
    if (!isOpen) {
        viewingItem.value = null;
    }
});

const canManageAgenda = computed<boolean>(() => {
    const auth = (
        page.props as {
            auth?: {
                isSuperuser?: boolean;
                accessibleModules?: string[];
                user?: { permissions?: string[] } | null;
            };
        }
    ).auth;

    if (auth?.isSuperuser) {
        return true;
    }

    return Boolean(
        auth?.accessibleModules?.includes('appointment-organizer') &&
            auth?.user?.permissions?.includes('appointment-organizer.read'),
    );
});

function openDoctorAgenda(item: DoctorModel): void {
    detailOpen.value = false;
    router.get(organizerIndexRoute().url, {
        doctor_id: String(item.id),
        personal: '1',
    });
}

function openCreateSheet(): void {
    editingItem.value = null;
    open.value = true;
}

function openDetailSheet(item: DoctorModel): void {
    viewingItem.value = item;
    detailOpen.value = true;
}

function openEditSheet(item: DoctorModel): void {
    detailOpen.value = false;
    editingItem.value = item;
    open.value = true;
}

function onFormSuccess(): void {
    open.value = false;
    editingItem.value = null;
}

function toggleDoctorStatus(item: DoctorModel): void {
    router.patch(
        toggleActiveRoute(item.id).url,
        {},
        {
            preserveScroll: true,
            preserveState: true,
        },
    );
}

function confirmDelete(item: DoctorModel): void {
    itemToDelete.value = item;
    deleteDialogOpen.value = true;
}

function deleteItem(): void {
    if (!itemToDelete.value) {
        return;
    }

    router.delete(destroy(itemToDelete.value.id), {
        preserveScroll: true,
        onSuccess: () => {
            deleteDialogOpen.value = false;
            itemToDelete.value = null;
        },
    });
}

const startTour = (): void => {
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
                popover: {
                    title: 'Módulo de Doctores',
                    description:
                        'Registra médicos nuevos o vincula usuarios existentes con sus especialidades, títulos profesionales, fotografía 512×512 y firma digital.',
                },
            },
            {
                element: '#tour-search',
                popover: {
                    title: 'Buscar doctores',
                    description:
                        'Filtra en tiempo real por nombre, correo, documento, matrícula MPPS o especialidad.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-new-btn',
                popover: {
                    title: 'Registrar doctor',
                    description:
                        'Abre el formulario completo con recorte de fotografía, lista de títulos y captura de firma.',
                    side: 'left',
                    align: 'start',
                },
            },
            {
                element: '#tour-table',
                popover: {
                    title: 'Directorio médico',
                    description:
                        'Consulta matrícula, especialidades, títulos verificados, estado de firma y estatus activo.',
                    side: 'top',
                    align: 'start',
                },
            },
            {
                element: '#tour-pagination',
                popover: {
                    title: 'Paginación',
                    description:
                        'Navega entre páginas y ajusta la cantidad de doctores visibles.',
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
    <div class="crud-page">
        <Head title="Doctores" />

        <div class="crud-header">
            <Heading
                variant="page"
                title="Doctores"
                description="Directorio médico con especialidades, títulos profesionales, fotografía estandarizada y firma digital."
            />
            <div class="crud-toolbar">
                <div class="crud-search-input" id="tour-search">
                    <Search
                        class="pointer-events-none absolute top-1/2 left-2.5 size-4 -translate-y-1/2 text-muted-foreground"
                    />
                    <Input
                        id="doctors-search"
                        name="search"
                        v-model="search"
                        type="search"
                        placeholder="Buscar por nombre, DNI, matrícula..."
                        class="bg-card pl-8"
                    />
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <Select v-model="specialtyFilter">
                        <SelectTrigger
                            class="w-44 bg-card"
                            aria-label="Filtrar por especialidad"
                        >
                            <SelectValue placeholder="Todas las especialidades" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">
                                Todas las especialidades
                            </SelectItem>
                            <SelectItem
                                v-for="spec in availableSpecialties"
                                :key="spec.id"
                                :value="String(spec.id)"
                            >
                                {{ spec.name }}
                            </SelectItem>
                        </SelectContent>
                    </Select>

                    <Select v-model="statusFilter">
                        <SelectTrigger
                            class="w-36 bg-card"
                            aria-label="Filtrar por estatus"
                        >
                            <SelectValue placeholder="Todos" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">Todos</SelectItem>
                            <SelectItem value="active">Activos</SelectItem>
                            <SelectItem value="inactive">Inactivos</SelectItem>
                        </SelectContent>
                    </Select>

                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="shrink-0 bg-card"
                        aria-label="Recargar listado"
                        title="Recargar listado"
                        :disabled="isNavigating"
                        @click="reloadList"
                    >
                        <RefreshCw
                            class="size-4"
                            :class="{ 'animate-spin': isNavigating }"
                        />
                    </Button>

                    <Button
                        type="button"
                        variant="outline"
                        size="icon"
                        class="shrink-0 bg-card"
                        aria-label="Guía del módulo"
                        title="Guía del módulo"
                        @click="startTour"
                    >
                        <HelpCircle class="size-4" />
                    </Button>

                    <Button
                        id="tour-new-btn"
                        type="button"
                        class="shrink-0"
                        @click="openCreateSheet"
                    >
                        <Plus class="size-4" />
                        <span class="hidden sm:inline">Nuevo doctor</span>
                        <span class="sm:hidden">Nuevo</span>
                    </Button>
                </div>
            </div>
        </div>

        <Alert
            v-if="temporaryPassword"
            variant="default"
            class="relative border-emerald-500/40 bg-emerald-50 dark:bg-emerald-950/60"
        >
            <CircleCheck class="size-4" />
            <Button
                type="button"
                variant="ghost"
                size="icon"
                class="absolute top-2 right-2 size-7"
                aria-label="Cerrar alerta"
                @click="temporaryPassword = null"
            >
                <X class="size-4" />
            </Button>
            <AlertTitle>Doctor registrado exitosamente</AlertTitle>
            <AlertDescription>
                La contraseña temporal para la nueva cuenta médica es:
                <strong class="mt-2 block font-mono text-lg">{{
                    temporaryPassword
                }}</strong>
                <p class="mt-2 text-sm">
                    Compártela de forma segura con el doctor; el sistema le
                    pedirá actualizarla en su primer inicio de sesión.
                </p>
            </AlertDescription>
        </Alert>

        <DoctorFormSheet
            v-model:open="open"
            :editing-item="editingItem"
            :available-statuses="availableStatuses"
            :available-nacionalities="availableNacionalities"
            :available-genders="availableGenders"
            :available-specialties="availableSpecialties"
            :available-health-centers="availableHealthCenters"
            :available-states="availableStates"
            :available-municipalities="availableMunicipalities"
            :available-parishes="availableParishes"
            :available-avatars="availableAvatars"
            @success="onFormSuccess"
        />

        <DoctorDetailSheet
            v-model:open="detailOpen"
            :item="viewingItem"
            :can-manage-agenda="canManageAgenda"
            :available-nacionalities="availableNacionalities"
            :available-genders="availableGenders"
            @edit="openEditSheet"
            @manage-agenda="openDoctorAgenda"
        />

        <Dialog
            :open="deleteDialogOpen"
            @update:open="(v) => (deleteDialogOpen = v)"
        >
            <DialogContent>
                <DialogHeader>
                    <DialogTitle>Eliminar Doctor</DialogTitle>
                    <DialogDescription>
                        ¿Estás seguro de que quieres eliminar a "{{
                            itemToDelete?.name
                        }}" del directorio médico? Su cuenta de usuario
                        permanecerá para mantener la trazabilidad histórica.
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter class="gap-2">
                    <DialogClose as-child>
                        <Button type="button" variant="outline">
                            Cancelar
                        </Button>
                    </DialogClose>
                    <Button
                        type="button"
                        variant="destructive"
                        @click="deleteItem"
                    >
                        Eliminar
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>

        <DoctorTable
            :items="items"
            :loading="isNavigating"
            :can-manage-agenda="canManageAgenda"
            v-model:per-page="perPage"
            @navigate="navigateToPage"
            @view="openDetailSheet"
            @edit="openEditSheet"
            @manage-agenda="openDoctorAgenda"
            @toggle-active="toggleDoctorStatus"
            @delete="confirmDelete"
        />
    </div>
</template>

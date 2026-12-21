<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Bell,
    Check,
    ChevronDown,
    ChevronRight,
    Hospital,
    LogOut,
    Palette,
    Settings,
    Shield,
    User,
} from '@lucide/vue';
import { computed, ref } from 'vue';
import {
    DropdownMenuGroup,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
} from '@/components/ui/dropdown-menu';
import UserInfo from '@/components/UserInfo.vue';
import { useClinicalTheme } from '@/composables/useClinicalTheme';
import { clearSidebarRolePreviewStorage } from '@/composables/useSidebarRolePreview';
import { logout } from '@/routes';
import { edit } from '@/routes/profile';
import type { RoleModel, User as UserType } from '@/types';

type FacilityBranch = {
    id: number;
    name: string;
};

type AvailableFacilityCenter = {
    id: number;
    name: string;
    centerTypeLabel: string;
    branches: FacilityBranch[];
};

type FacilityOption = {
    key: string;
    healthCenterId: number;
    healthCenterName: string;
    ambulatoryId: number | null;
    label: string;
};

type ActiveFacility = {
    healthCenter: {
        id: number;
        name: string;
        centerTypeLabel: string;
    };
    branch: {
        id: number;
        name: string;
    } | null;
} | null;

type ActiveRole = {
    id: number | null;
    name: string | null;
    slug: string | null;
} | null;

type MenuAuth = {
    isSuperuser?: boolean;
    activeFacility?: ActiveFacility;
    hasFacilities?: boolean;
    availableFacilities?: AvailableFacilityCenter[];
    roles?: RoleModel[];
    activeRole?: ActiveRole;
    hasMultipleRoles?: boolean;
};

type Props = {
    user: UserType;
};

defineProps<Props>();

const page = usePage<{ auth?: MenuAuth }>();

const activeFacility = computed(() => page.props.auth?.activeFacility ?? null);
const hasFacilities = computed(() => Boolean(page.props.auth?.hasFacilities));
const isSuperuser = computed(() => Boolean(page.props.auth?.isSuperuser));
const availableFacilities = computed<AvailableFacilityCenter[]>(
    () => page.props.auth?.availableFacilities ?? [],
);

const roles = computed<RoleModel[]>(() => page.props.auth?.roles ?? []);
const activeRole = computed<ActiveRole>(() => page.props.auth?.activeRole ?? null);
const hasMultipleRoles = computed(() =>
    Boolean(page.props.auth?.hasMultipleRoles),
);
const showRoleSection = computed(
    () => hasMultipleRoles.value || Boolean(activeRole.value?.name),
);
const showContextSection = computed(
    () => hasFacilities.value || isSuperuser.value,
);
const isPatientDashboardContext = computed(
    () =>
        activeRole.value?.slug === 'paciente' ||
        page.component === 'patient_dashboard/Index' ||
        page.component.startsWith('patient_relatives/') ||
        page.component.startsWith('patient_documents/') ||
        page.component.startsWith('patient_home_care/'),
);

const facilityOptions = computed<FacilityOption[]>(() => {
    const options: FacilityOption[] = [];

    for (const center of availableFacilities.value) {
        if (center.branches.length > 0) {
            for (const branch of center.branches) {
                options.push({
                    key: `${center.id}:${branch.id}`,
                    healthCenterId: center.id,
                    healthCenterName: center.name,
                    ambulatoryId: branch.id,
                    label: branch.name,
                });
            }

            continue;
        }

        options.push({
            key: `${center.id}:standalone`,
            healthCenterId: center.id,
            healthCenterName: center.name,
            ambulatoryId: null,
            label: center.name,
        });
    }

    return options;
});

const hasMultipleCenters = computed(() => availableFacilities.value.length > 1);

const isFacilityListOpen = ref(false);
const isSwitchingFacility = ref(false);
const isRoleListOpen = ref(false);
const isSwitchingRole = ref(false);

const { activePrimaryHex, activeThemeName, openCustomizer } =
    useClinicalTheme();

function toggleRoleList(): void {
    isRoleListOpen.value = !isRoleListOpen.value;
}

function isRoleActive(role: RoleModel): boolean {
    return activeRole.value?.id === role.id;
}

function switchRole(roleId: number): void {
    if (isSwitchingRole.value || activeRole.value?.id === roleId) {
        return;
    }

    router.post(
        '/switch-role',
        { role_id: roleId },
        {
            preserveScroll: true,
            preserveState: false,
            onStart: () => {
                isSwitchingRole.value = true;
            },
            onFinish: () => {
                isSwitchingRole.value = false;
            },
        },
    );
}

function toggleFacilityList(): void {
    isFacilityListOpen.value = !isFacilityListOpen.value;
}

function isOptionActive(option: FacilityOption): boolean {
    if (!activeFacility.value) {
        return false;
    }

    if (activeFacility.value.healthCenter.id !== option.healthCenterId) {
        return false;
    }

    return (
        (activeFacility.value.branch?.id ?? null) === option.ambulatoryId
    );
}

function switchFacility(option: FacilityOption): void {
    if (isSwitchingFacility.value || isOptionActive(option)) {
        return;
    }

    router.post(
        '/facility-selection',
        {
            health_center_id: option.healthCenterId,
            ambulatory_id: option.ambulatoryId,
            stay_on_page: true,
        },
        {
            preserveScroll: true,
            preserveState: false,
            onStart: () => {
                isSwitchingFacility.value = true;
            },
            onFinish: () => {
                isSwitchingFacility.value = false;
            },
        },
    );
}

const handleLogout = () => {
    clearSidebarRolePreviewStorage();
    router.flushAll();
};
</script>

<template>
    <DropdownMenuLabel class="p-0 fw-normal">
        <div class="d-flex align-items-center gap-2 px-2 py-2 text-start small">
            <UserInfo :user="user" :show-email="true" />
        </div>
    </DropdownMenuLabel>
    <DropdownMenuSeparator />
    <DropdownMenuGroup v-if="showRoleSection">
        <DropdownMenuItem
            v-if="hasMultipleRoles"
            class="d-flex align-items-center gap-2 w-100"
            :aria-expanded="isRoleListOpen"
            title="Cambiar rol activo"
            @select.prevent="toggleRoleList"
        >
            <Shield
                :size="16"
                class="flex-shrink-0 text-primary"
                aria-hidden="true"
            />
            <div class="min-w-0 flex-grow-1">
                <div class="text-truncate fw-medium">
                    {{ activeRole?.name ?? 'Seleccionar rol' }}
                </div>
                <div class="text-truncate text-body-secondary clinic-text-xs">
                    Cambiar rol
                </div>
            </div>
            <ChevronDown
                v-if="isRoleListOpen"
                :size="14"
                class="flex-shrink-0 opacity-75"
                aria-hidden="true"
            />
            <ChevronRight
                v-else
                :size="14"
                class="flex-shrink-0 opacity-75"
                aria-hidden="true"
            />
        </DropdownMenuItem>

        <div
            v-if="hasMultipleRoles && isRoleListOpen"
            class="user-menu-sublist ps-3 pe-1 py-1 d-flex flex-column gap-1"
        >
            <DropdownMenuItem
                v-for="role in roles"
                :key="role.id"
                :disabled="isSwitchingRole"
                class="d-flex align-items-center gap-2 rounded-2 py-1 px-2"
                :class="{
                    'bg-body-secondary fw-semibold': isRoleActive(role),
                }"
                @select.prevent="switchRole(role.id)"
            >
                <Check
                    :size="14"
                    class="flex-shrink-0 text-primary"
                    :class="{ 'opacity-0': !isRoleActive(role) }"
                    aria-hidden="true"
                />
                <span class="text-truncate clinic-text-xs">
                    {{ role.name }}
                </span>
            </DropdownMenuItem>
        </div>

        <div
            v-if="!hasMultipleRoles && activeRole?.name"
            class="d-flex align-items-center gap-2 px-2 py-1 text-body-secondary clinic-text-xs"
        >
            <Shield
                :size="14"
                class="flex-shrink-0 text-primary"
                aria-hidden="true"
            />
            <span class="text-truncate">Rol: {{ activeRole.name }}</span>
        </div>
    </DropdownMenuGroup>
    <DropdownMenuSeparator v-if="showRoleSection" />
    <DropdownMenuGroup>
        <DropdownMenuItem v-if="!isPatientDashboardContext" :as-child="true">
            <Link
                class="d-flex align-items-center w-100"
                :href="edit()"
                prefetch
            >
                <User :size="16" class="me-2" aria-hidden="true" />
                Mi Perfil
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem :as-child="true">
            <Link
                class="d-flex align-items-center w-100"
                :href="edit()"
                prefetch
            >
                <Settings :size="16" class="me-2" aria-hidden="true" />
                Configuración
            </Link>
        </DropdownMenuItem>
        <DropdownMenuItem v-if="!isPatientDashboardContext" :as-child="true">
            <span class="d-flex align-items-center w-100">
                <Bell :size="16" class="me-2" aria-hidden="true" />
                Notificaciones
            </span>
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator v-if="showContextSection" />
    <DropdownMenuGroup v-if="showContextSection">
        <DropdownMenuItem
            v-if="hasFacilities"
            class="d-flex align-items-center gap-2 w-100"
            :aria-expanded="isFacilityListOpen"
            title="Seleccionar otro ambulatorio o centro de salud"
            @select.prevent="toggleFacilityList"
        >
            <Hospital
                :size="16"
                class="flex-shrink-0 text-primary"
                aria-hidden="true"
            />
            <div class="min-w-0 flex-grow-1">
                <div class="text-truncate fw-medium">
                    {{
                        activeFacility?.branch?.name ??
                        activeFacility?.healthCenter.name ??
                        'Seleccionar sede'
                    }}
                </div>
                <div
                    v-if="activeFacility?.branch"
                    class="text-truncate text-body-secondary clinic-text-xs"
                >
                    {{ activeFacility.healthCenter.name }}
                </div>
            </div>
            <ChevronDown
                v-if="isFacilityListOpen"
                :size="14"
                class="flex-shrink-0 opacity-75"
                aria-hidden="true"
            />
            <ChevronRight
                v-else
                :size="14"
                class="flex-shrink-0 opacity-75"
                aria-hidden="true"
            />
        </DropdownMenuItem>

        <div
            v-if="hasFacilities && isFacilityListOpen"
            class="user-menu-sublist ps-3 pe-1 py-1 d-flex flex-column gap-1"
        >
            <DropdownMenuItem
                v-for="option in facilityOptions"
                :key="option.key"
                :disabled="isSwitchingFacility"
                class="d-flex align-items-center gap-2 rounded-2 py-1 px-2"
                :class="{
                    'bg-body-secondary fw-semibold': isOptionActive(option),
                }"
                @select.prevent="switchFacility(option)"
            >
                <Check
                    :size="14"
                    class="flex-shrink-0 text-primary"
                    :class="{ 'opacity-0': !isOptionActive(option) }"
                    aria-hidden="true"
                />
                <div class="min-w-0 flex-grow-1">
                    <div class="text-truncate clinic-text-xs">
                        {{ option.label }}
                    </div>
                    <div
                        v-if="hasMultipleCenters && option.ambulatoryId !== null"
                        class="text-truncate text-body-secondary clinic-text-xs"
                    >
                        {{ option.healthCenterName }}
                    </div>
                </div>
            </DropdownMenuItem>

            <div
                v-if="facilityOptions.length <= 1"
                class="px-2 py-1 text-body-secondary clinic-text-xs"
            >
                No hay otras sedes disponibles.
            </div>
        </div>

        <DropdownMenuItem
            v-if="isSuperuser"
            id="sidebar-theme-customizer-btn"
            class="d-flex align-items-center justify-content-between gap-2 w-100"
            :title="`Tema clínico: ${activeThemeName}`"
            @select="openCustomizer"
        >
            <span class="d-flex align-items-center min-w-0">
                <Palette
                    :size="16"
                    class="me-2 flex-shrink-0"
                    aria-hidden="true"
                />
                <span class="text-truncate">Tema clínico</span>
            </span>
            <span
                class="clinic-theme-swatch-dot ms-auto flex-shrink-0"
                :style="{ backgroundColor: activePrimaryHex }"
                aria-hidden="true"
            />
        </DropdownMenuItem>
    </DropdownMenuGroup>
    <DropdownMenuSeparator />
    <DropdownMenuItem :as-child="true">
        <Link
            class="d-flex align-items-center w-100 border-0 bg-transparent"
            :href="logout()"
            @click="handleLogout"
            as="button"
            data-test="logout-button"
        >
            <LogOut :size="16" class="me-2" aria-hidden="true" />
            Cerrar sesión
        </Link>
    </DropdownMenuItem>
</template>

<style scoped>
.user-menu-sublist {
    max-height: 12rem;
    overflow-y: auto;
    border-left: 2px solid var(--bs-border-color);
    margin-left: 0.75rem;
}
</style>

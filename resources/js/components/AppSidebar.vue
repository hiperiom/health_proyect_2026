<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import {
    Activity,
    Banknote,
    BarChart3,
    Beaker,
    Bed,
    BedDouble,
    Blocks,
    BookOpenText,
    BriefcaseMedical,
    Building,
    Building2,
    Calculator,
    CalendarClock,
    CalendarDays,
    CalendarOff,
    CalendarPlus,
    ClipboardCheck,
    ClipboardList,
    ClipboardPlus,
    CreditCard,
    Droplets,
    FileHeart,
    FileText,
    FlaskConical,
    GitCommitVertical,
    HeartPulse,
    Home,
    Hospital,
    KeyRound,
    Landmark,
    LayoutDashboard,
    LayoutGrid,
    Map,
    MapPin,
    Microscope,
    Monitor,
    Package,
    Palette,
    PawPrint,
    Pill,
    QrCode,
    Receipt,
    Scan,
    ScanText,
    Search,
    Settings,
    Shield,
    SlidersHorizontal,
    Smile,
    Stethoscope,
    Ticket,
    Truck,
    UserCheck,
    Users,
    Utensils,
    Video,
    Wallet,
    Wrench,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import RoleSwitcher from '@/components/RoleSwitcher.vue';
import ThemeCustomizerSheet from '@/components/ThemeCustomizerSheet.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import { useClinicalTheme } from '@/composables/useClinicalTheme';
import {
    filterVisibleNavItems,
    toggleChildVisibility,
    toggleItemVisibility,
    toSidebarSectionKey,
} from '@/lib/sidebarVisibility';
import { dashboard } from '@/routes';
import { update as updateSidebarVisibility } from '@/routes/sidebar-visibility';
import type { NavItem, RoleModel } from '@/types';

type AuthUser = {
    id: number;
    name: string;
    email: string;
    role: string | null;
    roleName: string | null;
    permissions: string[];
};

type Auth = {
    user: AuthUser | null;
    roles: RoleModel[];
    activeRole: {
        id: number | null;
        name: string | null;
        slug: string | null;
    } | null;
    hasMultipleRoles: boolean;
    isSuperuser: boolean;
    homeUrl?: string;
    accessibleModules: string[];
    moduleDisplayNames: Record<string, string>;
};

type PageProps = {
    auth: Auth;
    sidebarHiddenItems?: string[];
};

type SidebarEntryDefinition =
    | { kind: 'dashboard-home'; title: string; icon: Component }
    | { kind: 'module'; module: string }
    | { kind: 'stub'; slug: string; title: string; icon: Component };

type SidebarSectionDefinition = {
    title: string;
    icon: Component;
    entries: SidebarEntryDefinition[];
};

const page = usePage<PageProps>();

const dashboardUrl = computed(() => dashboard().url);

const accessibleModules = computed<string[]>(
    () => page.props.auth.accessibleModules ?? [],
);

const isSuperuser = computed(() => page.props.auth.isSuperuser ?? false);

const activeRoleSlug = computed(
    () =>
        page.props.auth.activeRole?.slug ?? page.props.auth.user?.role ?? null,
);

const isPatientRole = computed(
    () => !isSuperuser.value && activeRoleSlug.value === 'paciente',
);

const homeUrl = computed(
    () =>
        page.props.auth.homeUrl ??
        (isPatientRole.value ? '/patient-dashboard' : dashboardUrl.value),
);

/**
 * Dashboard modules that unlock the "Resumen Ejecutivo" entry for the
 * roles they are assigned to. The patient dashboard is excluded:
 * patients only ever see their own dashboard module.
 */
const DASHBOARD_MODULES = [
    'admin-dashboard',
    'doctor-dashboard',
    'nurse-dashboard',
    'assistance-dashboard',
    'veterinary-dashboard',
    'dental-dashboard',
];

const moduleDisplayNames = computed<Record<string, string>>(
    () => page.props.auth.moduleDisplayNames ?? {},
);

const fallbackModuleTitle = (moduleName: string): string =>
    moduleName
        .replace(/[-_]+/g, ' ')
        .split(' ')
        .filter((part) => part !== '')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');

const moduleTitle = (moduleName: string): string => {
    const dbTitle = moduleDisplayNames.value[moduleName];

    if (dbTitle && dbTitle !== '') {
        return dbTitle;
    }

    return fallbackModuleTitle(moduleName);
};

const visibleModules = computed<string[]>(() => {
    const seen = new Set<string>();

    for (const name of accessibleModules.value) {
        if (name) {
            seen.add(name);
        }
    }

    return Array.from(seen);
});

const MODULE_ICON_MAP: Record<string, Component> = {
    users: Users,
    roles: Shield,
    permissions: KeyRound,
    modules: Blocks,
    states: Map,
    municipalities: MapPin,
    parishes: MapPin,
    'audit-logs': ClipboardList,
    'medical-specialties': Stethoscope,
    doctors: UserCheck,
    nurses: Activity,
    'assistance-staff': ClipboardList,
    'doctor-directory': Stethoscope,
    'patient-tracking': Activity,
    'preconsultation-triage': ClipboardPlus,
    'patient-evolution': FileText,
    'clinical-timeline': GitCommitVertical,
    'interactive-anatomy': Scan,
    'document-scanner': ScanText,
    'health-scanner': QrCode,
    'waiting-room': Monitor,
    'patient-dashboard': LayoutGrid,
    'admin-dashboard': LayoutDashboard,
    'doctor-dashboard': Stethoscope,
    'nurse-dashboard': HeartPulse,
    'assistance-dashboard': ClipboardList,
    'veterinary-dashboard': PawPrint,
    'dental-dashboard': Smile,
    'medical-consultation': ClipboardCheck,
    'general-search': Search,
    'digital-queue': Ticket,
    'home-care': Home,
    telemedicine: Video,
    'new-appointment': CalendarPlus,
    'nursing-care': HeartPulse,
    'staff-shifts': CalendarClock,
    'appointment-organizer': CalendarDays,
    'consulting-rooms': Building2,
    'health-centers': Hospital,
    ambulatories: Building2,
    'medical-records': FileHeart,
    icd11: BookOpenText,
    'hospital-rooms': BedDouble,
    'non-working-days': CalendarOff,
    'system-parameters': SlidersHorizontal,
};

const moduleIcon = (moduleName: string): Component =>
    MODULE_ICON_MAP[moduleName] ?? FileText;

/**
 * Taxonomía completa del menú hospitalario (HIS).
 * Los módulos desarrollados respetan los permisos del rol activo y los módulos
 * pendientes enlazan a su componente Vue vacío dedicado.
 */
const MENU_SECTIONS: SidebarSectionDefinition[] = [
    {
        title: 'Dashboard',
        icon: LayoutDashboard,
        entries: [
            {
                kind: 'dashboard-home',
                title: 'Resumen Ejecutivo',
                icon: LayoutGrid,
            },
            { kind: 'module', module: 'admin-dashboard' },
            { kind: 'module', module: 'doctor-dashboard' },
            { kind: 'module', module: 'doctor-directory' },
            { kind: 'module', module: 'nurse-dashboard' },
            { kind: 'module', module: 'assistance-dashboard' },
            { kind: 'module', module: 'patient-dashboard' },
            { kind: 'module', module: 'veterinary-dashboard' },
            { kind: 'module', module: 'dental-dashboard' },
            {
                kind: 'stub',
                slug: 'clinical-indicators',
                title: 'Indicadores Clínicos y Ocupación',
                icon: Activity,
            },
            {
                kind: 'stub',
                slug: 'financial-indicators',
                title: 'Indicadores Financieros',
                icon: BarChart3,
            },
        ],
    },
    {
        title: 'Admisión y Recepción',
        icon: CalendarDays,
        entries: [
            { kind: 'module', module: 'appointment-organizer' },
            { kind: 'module', module: 'new-appointment' },
            { kind: 'module', module: 'waiting-room' },
            { kind: 'module', module: 'digital-queue' },
            {
                kind: 'stub',
                slug: 'patient-registration',
                title: 'Registro de Pacientes',
                icon: Users,
            },
            {
                kind: 'stub',
                slug: 'arbol-familiar',
                title: 'Árbol Familiar',
                icon: Users,
            },
            {
                kind: 'stub',
                slug: 'budgets',
                title: 'Presupuestos',
                icon: Calculator,
            },
            {
                kind: 'stub',
                slug: 'hospital-census',
                title: 'Censo Hospitalario (Mapa de Camas)',
                icon: Bed,
            },
        ],
    },
    {
        title: 'Área Clínica (Asistencial)',
        icon: Stethoscope,
        entries: [
            { kind: 'module', module: 'preconsultation-triage' },
            { kind: 'module', module: 'nursing-care' },
            {
                kind: 'stub',
                slug: 'operating-room',
                title: 'Quirófano y Programación Quirúrgica',
                icon: Activity,
            },
            {
                kind: 'stub',
                slug: 'intensive-care-unit',
                title: 'Unidad de Cuidados Intensivos (UCI)',
                icon: HeartPulse,
            },
            { kind: 'module', module: 'medical-records' },
            { kind: 'module', module: 'clinical-timeline' },
            { kind: 'module', module: 'telemedicine' },
            { kind: 'module', module: 'home-care' },
        ],
    },
    {
        title: 'Servicios de Apoyo Diagnóstico',
        icon: FlaskConical,
        entries: [
            {
                kind: 'stub',
                slug: 'clinical-laboratory',
                title: 'Laboratorio Clínico',
                icon: FlaskConical,
            },
            {
                kind: 'stub',
                slug: 'imaging-radiology',
                title: 'Imagenología y Radiología',
                icon: Scan,
            },
            {
                kind: 'stub',
                slug: 'blood-bank',
                title: 'Banco de Sangre',
                icon: Droplets,
            },
            {
                kind: 'stub',
                slug: 'pathology',
                title: 'Anatomía Patológica',
                icon: Microscope,
            },
            {
                kind: 'stub',
                slug: 'rehabilitation-physiotherapy',
                title: 'Rehabilitación y Fisioterapia',
                icon: Activity,
            },
        ],
    },
    {
        title: 'Farmacia e Inventarios',
        icon: Pill,
        entries: [
            {
                kind: 'stub',
                slug: 'patient-dispensing',
                title: 'Dispensación a Pacientes',
                icon: Pill,
            },
            {
                kind: 'stub',
                slug: 'retail-pharmacy',
                title: 'Farmacia Venta al Público',
                icon: CreditCard,
            },
            {
                kind: 'stub',
                slug: 'warehouses-stock',
                title: 'Almacenes y Stock',
                icon: Package,
            },
            {
                kind: 'stub',
                slug: 'supply-kits',
                title: 'Kits y Paquetes de Insumos',
                icon: Blocks,
            },
            {
                kind: 'stub',
                slug: 'batch-expiry-control',
                title: 'Control de Lotes y Vencimientos',
                icon: CalendarClock,
            },
            {
                kind: 'stub',
                slug: 'controlled-medications',
                title: 'Medicamentos Controlados',
                icon: Shield,
            },
            {
                kind: 'stub',
                slug: 'purchases-requisitions',
                title: 'Compras y Requisiciones',
                icon: ClipboardList,
            },
        ],
    },
    {
        title: 'Facturación y Seguros',
        icon: Receipt,
        entries: [
            {
                kind: 'stub',
                slug: 'cashier-pos',
                title: 'Caja y Punto de Venta',
                icon: CreditCard,
            },
            {
                kind: 'stub',
                slug: 'patient-receivables',
                title: 'Cuentas por Cobrar Pacientes',
                icon: Wallet,
            },
            {
                kind: 'stub',
                slug: 'insurers-agreements',
                title: 'Gestión de Aseguradoras y Convenios',
                icon: Building,
            },
            {
                kind: 'stub',
                slug: 'guarantee-letters',
                title: 'Cartas Avales y Autorizaciones',
                icon: ClipboardCheck,
            },
            {
                kind: 'stub',
                slug: 'medical-billing-audit',
                title: 'Auditoría de Cuentas Médicas',
                icon: FileText,
            },
            {
                kind: 'stub',
                slug: 'insurance-billing',
                title: 'Facturación a Seguros',
                icon: Receipt,
            },
        ],
    },
    {
        title: 'Honorarios Médicos',
        icon: BriefcaseMedical,
        entries: [
            {
                kind: 'stub',
                slug: 'medical-contracts',
                title: 'Contratos Médicos',
                icon: FileText,
            },
            {
                kind: 'stub',
                slug: 'fee-calculation',
                title: 'Cálculo de Honorarios',
                icon: Calculator,
            },
            {
                kind: 'stub',
                slug: 'fee-settlements',
                title: 'Liquidación y Pagos',
                icon: Banknote,
            },
            { kind: 'module', module: 'consulting-rooms' },
        ],
    },
    {
        title: 'Finanzas y Contabilidad',
        icon: Landmark,
        entries: [
            {
                kind: 'stub',
                slug: 'accounts-payable',
                title: 'Cuentas por Pagar (Proveedores)',
                icon: Wallet,
            },
            {
                kind: 'stub',
                slug: 'banks-reconciliation',
                title: 'Bancos y Conciliación',
                icon: Landmark,
            },
            {
                kind: 'stub',
                slug: 'general-accounting',
                title: 'Contabilidad General',
                icon: Calculator,
            },
            {
                kind: 'stub',
                slug: 'cost-centers',
                title: 'Centros de Costo',
                icon: Building2,
            },
            {
                kind: 'stub',
                slug: 'fixed-assets-biomedical',
                title: 'Activos Fijos y Equipos Biomédicos',
                icon: Wrench,
            },
            {
                kind: 'stub',
                slug: 'taxes-withholdings',
                title: 'Impuestos y Retenciones',
                icon: Receipt,
            },
        ],
    },
    {
        title: 'Servicios Generales y Hotelería',
        icon: Wrench,
        entries: [
            {
                kind: 'stub',
                slug: 'nutrition-diets',
                title: 'Nutrición y Dietas',
                icon: Utensils,
            },
            {
                kind: 'stub',
                slug: 'biomedical-maintenance',
                title: 'Mantenimiento Biomédico e Infraestructura',
                icon: Wrench,
            },
            {
                kind: 'stub',
                slug: 'cleaning-disinfection',
                title: 'Limpieza y Desinfección',
                icon: Shield,
            },
            {
                kind: 'stub',
                slug: 'laundry-linens',
                title: 'Lavandería y Lencería',
                icon: Package,
            },
            {
                kind: 'stub',
                slug: 'ambulance-management',
                title: 'Gestión de Ambulancias',
                icon: Truck,
            },
        ],
    },
    {
        title: 'Talento Humano',
        icon: Users,
        entries: [
            { kind: 'module', module: 'doctors' },
            { kind: 'module', module: 'nurses' },
            { kind: 'module', module: 'assistance-staff' },
            {
                kind: 'stub',
                slug: 'employees-files',
                title: 'Empleados y Expedientes',
                icon: Users,
            },
            { kind: 'module', module: 'staff-shifts' },
            {
                kind: 'stub',
                slug: 'payroll',
                title: 'Nómina',
                icon: Banknote,
            },
        ],
    },
    {
        title: 'Reportes y Analítica',
        icon: BarChart3,
        entries: [
            {
                kind: 'stub',
                slug: 'epidemiological-reports',
                title: 'Reportes Epidemiológicos y Legales',
                icon: FileHeart,
            },
            {
                kind: 'stub',
                slug: 'financial-reports',
                title: 'Reportes Financieros',
                icon: BarChart3,
            },
            {
                kind: 'stub',
                slug: 'operational-reports',
                title: 'Reportes Operativos y de Inventario',
                icon: ClipboardList,
            },
        ],
    },
    {
        title: 'Configuración y Seguridad',
        icon: Settings,
        entries: [
            { kind: 'module', module: 'health-centers' },
            { kind: 'module', module: 'ambulatories' },
            { kind: 'module', module: 'hospital-rooms' },
            {
                kind: 'stub',
                slug: 'services-tariffs',
                title: 'Catálogo de Servicios y Baremos',
                icon: ClipboardList,
            },
            { kind: 'module', module: 'medical-specialties' },
            { kind: 'module', module: 'icd11' },
            { kind: 'module', module: 'users' },
            { kind: 'module', module: 'roles' },
            { kind: 'module', module: 'permissions' },
            { kind: 'module', module: 'modules' },
            { kind: 'module', module: 'audit-logs' },
            { kind: 'module', module: 'states' },
            { kind: 'module', module: 'municipalities' },
            { kind: 'module', module: 'parishes' },
            { kind: 'module', module: 'non-working-days' },
            { kind: 'module', module: 'system-parameters' },
        ],
    },
    {
        title: 'EXPERIMENTALES',
        icon: Beaker,
        entries: [
            { kind: 'module', module: 'interactive-anatomy' },
            { kind: 'module', module: 'document-scanner' },
            { kind: 'module', module: 'health-scanner' },
            { kind: 'module', module: 'patient-evolution' },
            { kind: 'module', module: 'patient-tracking' },
            { kind: 'module', module: 'general-search' },
            { kind: 'module', module: 'medical-consultation' },
        ],
    },
];

const mainNavItems = computed<NavItem[]>(() => {
    const visibleSet = new Set(visibleModules.value);
    const assignedModules = new Set<string>();
    const items: NavItem[] = [];

    for (const section of MENU_SECTIONS) {
        if (section.title === 'EXPERIMENTALES' && !isSuperuser.value) {
            for (const entry of section.entries) {
                if (entry.kind === 'module') {
                    assignedModules.add(entry.module);
                }
            }

            continue;
        }

        const children: NavItem[] = [];

        for (const entry of section.entries) {
            if (entry.kind === 'dashboard-home') {
                // The executive summary is governed by the roles module:
                // it only appears when the active role has a dashboard
                // module assigned (or is an active superusuario).
                if (
                    isSuperuser.value ||
                    DASHBOARD_MODULES.some((module) => visibleSet.has(module))
                ) {
                    children.push({
                        title: entry.title,
                        href: dashboardUrl.value,
                        icon: entry.icon,
                        visibilityKey: 'item:dashboard-home',
                    });
                }

                continue;
            }

            if (entry.kind === 'stub') {
                // Unimplemented placeholders are only visible to an
                // active superusuario; their routes are protected
                // server-side by EnsureModuleAccess as well.
                if (isSuperuser.value) {
                    children.push({
                        title: entry.title,
                        href: `/${entry.slug}`,
                        icon: entry.icon,
                        visibilityKey: `stub:${entry.slug}`,
                    });
                }

                continue;
            }

            if (!visibleSet.has(entry.module)) {
                continue;
            }

            assignedModules.add(entry.module);

            // For patients, "Nueva Cita" is launched from the "Agendar cita"
            // button inside Dashboard Pacientes so the sidebar stays minimal.
            if (isPatientRole.value && entry.module === 'new-appointment') {
                continue;
            }

            children.push({
                title: moduleTitle(entry.module),
                href: `/${entry.module}`,
                icon: moduleIcon(entry.module),
                visibilityKey: `module:${entry.module}`,
            });
        }

        if (children.length === 0) {
            continue;
        }

        if (
            isPatientRole.value &&
            section.title === 'Dashboard' &&
            children.length === 1
        ) {
            items.push(children[0]);
            continue;
        }

        items.push({
            title: section.title,
            icon: section.icon,
            visibilityKey: toSidebarSectionKey(section.title),
            items: children,
        });
    }

    // Respaldo: cualquier módulo futuro no mapeado aún se inserta antes de EXPERIMENTALES.
    const unmappedItems: NavItem[] = [];

    for (const moduleName of visibleModules.value) {
        if (assignedModules.has(moduleName)) {
            continue;
        }

        unmappedItems.push({
            title: moduleTitle(moduleName),
            href: `/${moduleName}`,
            icon: moduleIcon(moduleName),
            visibilityKey: `module:${moduleName}`,
        });
    }

    if (unmappedItems.length > 0) {
        const experimentalIndex = items.findIndex(
            (item) => item.title === 'EXPERIMENTALES',
        );

        if (experimentalIndex >= 0) {
            items.splice(experimentalIndex, 0, ...unmappedItems);
        } else {
            items.push(...unmappedItems);
        }
    }

    return items;
});

const isEditingVisibility = ref(false);
const isSavingVisibility = ref(false);
const localHiddenKeys = ref<string[]>([
    ...(page.props.sidebarHiddenItems ?? []),
]);
let persistTimer: ReturnType<typeof setTimeout> | null = null;
let hasPendingPersist = false;

watch(
    () => page.props.sidebarHiddenItems,
    (next) => {
        if (!isSavingVisibility.value && !hasPendingPersist) {
            localHiddenKeys.value = [...(next ?? [])];
        }
    },
);

function flushPersistHiddenKeys(keysToSave = localHiddenKeys.value): void {
    if (persistTimer) {
        clearTimeout(persistTimer);
        persistTimer = null;
    }

    hasPendingPersist = false;

    if (!isSuperuser.value) {
        return;
    }

    router.patch(
        updateSidebarVisibility().url,
        { hidden_items: keysToSave },
        {
            preserveScroll: true,
            preserveState: true,
            only: ['sidebarHiddenItems'],
            onStart: () => {
                isSavingVisibility.value = true;
            },
            onError: () => {
                localHiddenKeys.value = [
                    ...(page.props.sidebarHiddenItems ?? []),
                ];
            },
            onFinish: () => {
                isSavingVisibility.value = false;
            },
        },
    );
}

function schedulePersistHiddenKeys(nextKeys: string[]): void {
    if (persistTimer) {
        clearTimeout(persistTimer);
    }

    hasPendingPersist = true;
    persistTimer = setTimeout(() => {
        flushPersistHiddenKeys(nextKeys);
    }, 220);
}

onBeforeUnmount(() => {
    if (persistTimer) {
        clearTimeout(persistTimer);
        persistTimer = null;
    }
});

function handleToggleEditVisibility(): void {
    if (!isSuperuser.value) {
        return;
    }

    if (isEditingVisibility.value) {
        isEditingVisibility.value = false;

        if (hasPendingPersist) {
            flushPersistHiddenKeys(localHiddenKeys.value);
        }

        return;
    }

    isEditingVisibility.value = true;
}

function handleToggleItemVisibility(item: NavItem): void {
    const next = toggleItemVisibility(item, localHiddenKeys.value);
    localHiddenKeys.value = next;
    schedulePersistHiddenKeys(next);
}

function handleToggleChildVisibility(parent: NavItem, child: NavItem): void {
    const next = toggleChildVisibility(parent, child, localHiddenKeys.value);
    localHiddenKeys.value = next;
    schedulePersistHiddenKeys(next);
}

function handleShowAllVisibility(): void {
    localHiddenKeys.value = [];
    flushPersistHiddenKeys([]);
}

const displayedNavItems = computed<NavItem[]>(() =>
    filterVisibleNavItems(
        mainNavItems.value,
        localHiddenKeys.value,
        isEditingVisibility.value,
    ),
);

const footerNavItems: NavItem[] = [];

const { activePrimaryHex, activeThemeName, openCustomizer } =
    useClinicalTheme();
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="homeUrl">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain
                :items="displayedNavItems"
                :can-edit-visibility="isSuperuser"
                :is-editing-visibility="isEditingVisibility"
                :hidden-keys="localHiddenKeys"
                :is-saving-visibility="isSavingVisibility"
                @toggle-edit-visibility="handleToggleEditVisibility"
                @toggle-item-visibility="handleToggleItemVisibility"
                @toggle-child-visibility="handleToggleChildVisibility"
                @show-all-visibility="handleShowAllVisibility"
            />
        </SidebarContent>

        <SidebarFooter>
            <RoleSwitcher />
            <SidebarMenu v-if="isSuperuser">
                <SidebarMenuItem>
                    <SidebarMenuButton
                        id="sidebar-theme-customizer-btn"
                        type="button"
                        :tooltip="`Tema clínico: ${activeThemeName}`"
                        @click="openCustomizer"
                    >
                        <Palette aria-hidden="true" />
                        <span>Tema clínico</span>
                        <span
                            class="clinic-theme-swatch-dot ms-auto"
                            :style="{ backgroundColor: activePrimaryHex }"
                            aria-hidden="true"
                        />
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
            <NavFooter
                v-if="footerNavItems.length > 0"
                :items="footerNavItems"
            />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <ThemeCustomizerSheet v-if="isSuperuser" />
    <slot />
</template>

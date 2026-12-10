<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import {
    Activity,
    BedDouble,
    Blocks,
    Building2,
    CalendarDays,
    ClipboardCheck,
    ClipboardList,
    ClipboardPlus,
    Eye,
    FileText,
    HeartPulse,
    KeyRound,
    LayoutGrid,
    Map,
    MapPin,
    Monitor,
    Scan,
    Search,
    Shield,
    Stethoscope,
    Ticket,
    UserCheck,
    Users,
} from '@lucide/vue';
import type { Component } from 'vue';
import { computed } from 'vue';
import AppLogo from '@/components/AppLogo.vue';
import NavFooter from '@/components/NavFooter.vue';
import NavMain from '@/components/NavMain.vue';
import NavUser from '@/components/NavUser.vue';
import RoleSwitcher from '@/components/RoleSwitcher.vue';
import {
    Sidebar,
    SidebarContent,
    SidebarFooter,
    SidebarHeader,
    SidebarMenu,
    SidebarMenuButton,
    SidebarMenuItem,
} from '@/components/ui/sidebar';
import type { RoleModel } from '@/types';
import type { NavItem } from '@/types';
import { dashboard } from '@/routes';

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
    accessibleModules: string[];
    moduleDisplayNames: Record<string, string>;
};

type PageProps = {
    auth: Auth;
};

const page = usePage<PageProps>();

const dashboardUrl = computed(() => dashboard().url);

const accessibleModules = computed<string[]>(
    () => page.props.auth.accessibleModules ?? [],
);

const moduleDisplayNames = computed<Record<string, string>>(
    () => page.props.auth.moduleDisplayNames ?? {},
);

/**
 * Build a default human-readable title from a snake/kebab-case
 * module name. Used only as a last-resort fallback.
 */
const fallbackModuleTitle = (moduleName: string): string =>
    moduleName
        .replace(/[-_]+/g, ' ')
        .split(' ')
        .filter((part) => part !== '')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');

/**
 * Resolve the display title for a module. The canonical source is the
 * server-provided `moduleDisplayNames` map (sourced from the
 * `modules` table in the database via
 * `App\Http\Middleware\HandleInertiaRequests`). This keeps the
 * sidebar always in sync with the data layer.
 */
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
    'audit-logs': ClipboardList,
    'medical-specialties': Stethoscope,
    doctors: UserCheck,
    nurses: Activity,
    'assistance-staff': ClipboardList,
    'doctor-directory': Stethoscope,
    'patient-tracking': Activity,
    'preconsultation-triage': ClipboardPlus,
    'patient-evolution': FileText,
    'interactive-anatomy': Scan,
    'waiting-room': Monitor,
    'patient-dashboard': LayoutGrid,
    'medical-consultation': ClipboardCheck,
    'general-search': Search,
    'digital-queue': Ticket,
    'appointment-organizer': CalendarDays,
    'consulting-rooms': Building2,
    'hospital-rooms': BedDouble,
};

const moduleIcon = (moduleName: string): Component =>
    MODULE_ICON_MAP[moduleName] ?? FileText;

const mainNavItems = computed<NavItem[]>(() => {
    const items: NavItem[] = [
        {
            title: 'Panel Principal',
            href: dashboardUrl.value,
            icon: LayoutGrid,
        },
    ];

    const hasStatesModule = visibleModules.value.includes('states');
    const hasMunicipalitiesModule = visibleModules.value.includes('municipalities');
    const hasParishesModule = visibleModules.value.includes('parishes');
    const hasDoctorsModule = visibleModules.value.includes('doctors');
    const hasNursesModule = visibleModules.value.includes('nurses');
    const hasAssistanceStaffModule =
        visibleModules.value.includes('assistance-staff');
    const hasDoctorDirectoryModule =
        visibleModules.value.includes('doctor-directory');
    const hasPatientTrackingModule =
        visibleModules.value.includes('patient-tracking');
    const hasPreconsultationTriageModule =
        visibleModules.value.includes('preconsultation-triage');
    const hasPatientEvolutionModule =
        visibleModules.value.includes('patient-evolution');
    const hasInteractiveAnatomyModule =
        visibleModules.value.includes('interactive-anatomy');
    const hasWaitingRoomModule =
        visibleModules.value.includes('waiting-room');
    const hasPatientDashboardModule =
        visibleModules.value.includes('patient-dashboard');
    const hasMedicalConsultationModule = visibleModules.value.includes(
        'medical-consultation',
    );
    const hasGeneralSearchModule =
        visibleModules.value.includes('general-search');
    const hasDigitalQueueModule =
        visibleModules.value.includes('digital-queue');

    for (const moduleName of visibleModules.value) {
        // "states", "municipalities" y "parishes" se agrupan bajo "Ubicación Geográfica".
        // "doctors", "nurses" y "assistance-staff" se agrupan bajo "Equipo de salud".
        // "doctor-directory", "patient-tracking", "preconsultation-triage", "patient-evolution", "interactive-anatomy", "waiting-room", "patient-dashboard", "medical-consultation", "general-search" y "digital-queue" se agrupan bajo "Vistas de Usuario".
        if (
            moduleName === 'states' ||
            moduleName === 'municipalities' ||
            moduleName === 'parishes' ||
            moduleName === 'doctors' ||
            moduleName === 'nurses' ||
            moduleName === 'assistance-staff' ||
            moduleName === 'doctor-directory' ||
            moduleName === 'patient-tracking' ||
            moduleName === 'preconsultation-triage' ||
            moduleName === 'patient-evolution' ||
            moduleName === 'interactive-anatomy' ||
            moduleName === 'waiting-room' ||
            moduleName === 'patient-dashboard' ||
            moduleName === 'medical-consultation' ||
            moduleName === 'general-search' ||
            moduleName === 'digital-queue'
        ) {
            continue;
        }

        items.push({
            title: moduleTitle(moduleName),
            href: `/${moduleName}`,
            icon: moduleIcon(moduleName),
        });
    }

    if (
        hasDoctorDirectoryModule ||
        hasPatientTrackingModule ||
        hasPreconsultationTriageModule ||
        hasPatientEvolutionModule ||
        hasInteractiveAnatomyModule ||
        hasWaitingRoomModule ||
        hasPatientDashboardModule ||
        hasMedicalConsultationModule ||
        hasGeneralSearchModule ||
        hasDigitalQueueModule
    ) {
        const userViewItems: NavItem[] = [];

        if (hasDoctorDirectoryModule) {
            userViewItems.push({
                title: moduleTitle('doctor-directory'),
                href: '/doctor-directory',
                icon: Stethoscope,
            });
        }

        if (hasPatientTrackingModule) {
            userViewItems.push({
                title: moduleTitle('patient-tracking'),
                href: '/patient-tracking',
                icon: Activity,
            });
        }

        if (hasPreconsultationTriageModule) {
            userViewItems.push({
                title: moduleTitle('preconsultation-triage'),
                href: '/preconsultation-triage',
                icon: ClipboardPlus,
            });
        }

        if (hasPatientEvolutionModule) {
            userViewItems.push({
                title: moduleTitle('patient-evolution'),
                href: '/patient-evolution',
                icon: FileText,
            });
        }

        if (hasInteractiveAnatomyModule) {
            userViewItems.push({
                title: moduleTitle('interactive-anatomy'),
                href: '/interactive-anatomy',
                icon: Scan,
            });
        }

        if (hasWaitingRoomModule) {
            userViewItems.push({
                title: moduleTitle('waiting-room'),
                href: '/waiting-room',
                icon: Monitor,
            });
        }

        if (hasPatientDashboardModule) {
            userViewItems.push({
                title: moduleTitle('patient-dashboard'),
                href: '/patient-dashboard',
                icon: LayoutGrid,
            });
        }

        if (hasMedicalConsultationModule) {
            userViewItems.push({
                title: moduleTitle('medical-consultation'),
                href: '/medical-consultation',
                icon: ClipboardCheck,
            });
        }

        if (hasGeneralSearchModule) {
            userViewItems.push({
                title: moduleTitle('general-search'),
                href: '/general-search',
                icon: Search,
            });
        }

        if (hasDigitalQueueModule) {
            userViewItems.push({
                title: moduleTitle('digital-queue'),
                href: '/digital-queue',
                icon: Ticket,
            });
        }

        items.push({
            title: 'Vistas de Usuario',
            icon: Eye,
            items: userViewItems,
        });
    }

    if (hasDoctorsModule || hasNursesModule || hasAssistanceStaffModule) {
        const healthTeamItems: NavItem[] = [];

        if (hasDoctorsModule) {
            healthTeamItems.push({
                title: moduleTitle('doctors'),
                href: '/doctors',
                icon: UserCheck,
            });
        }

        if (hasNursesModule) {
            healthTeamItems.push({
                title: moduleTitle('nurses'),
                href: '/nurses',
                icon: Activity,
            });
        }

        if (hasAssistanceStaffModule) {
            healthTeamItems.push({
                title: moduleTitle('assistance-staff'),
                href: '/assistance-staff',
                icon: ClipboardList,
            });
        }

        items.push({
            title: 'Equipo de salud',
            icon: HeartPulse,
            items: healthTeamItems,
        });
    }

    if (hasStatesModule || hasMunicipalitiesModule || hasParishesModule) {
        const geoItems: NavItem[] = [];

        if (hasStatesModule) {
            geoItems.push({
                title: moduleTitle('states'),
                href: '/states',
                icon: MapPin,
            });
        }

        if (hasMunicipalitiesModule) {
            geoItems.push({
                title: moduleTitle('municipalities'),
                href: '/municipalities',
                icon: MapPin,
            });
        }

        if (hasParishesModule) {
            geoItems.push({
                title: moduleTitle('parishes'),
                href: '/parishes',
                icon: MapPin,
            });
        }

        items.push({
            title: 'Ubicación Geográfica',
            icon: Map,
            items: geoItems,
        });
    }

    return items;
});

const footerNavItems: NavItem[] = [];
</script>

<template>
    <Sidebar collapsible="icon" variant="inset">
        <SidebarHeader>
            <SidebarMenu>
                <SidebarMenuItem>
                    <SidebarMenuButton size="lg" as-child>
                        <Link :href="dashboardUrl">
                            <AppLogo />
                        </Link>
                    </SidebarMenuButton>
                </SidebarMenuItem>
            </SidebarMenu>
        </SidebarHeader>

        <SidebarContent>
            <NavMain :items="mainNavItems" />
        </SidebarContent>

        <SidebarFooter>
            <RoleSwitcher />
            <NavFooter v-if="footerNavItems.length > 0" :items="footerNavItems" />
            <NavUser />
        </SidebarFooter>
    </Sidebar>
    <slot />
</template>

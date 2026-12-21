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
    CalendarCheck,
    CalendarClock,
    CalendarDays,
    CalendarOff,
    CalendarPlus,
    CalendarSync,
    CheckCircle2,
    ClipboardCheck,
    ClipboardList,
    ClipboardPlus,
    CreditCard,
    Droplets,
    FileHeart,
    FileText,
    FlaskConical,
    FolderOpen,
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
    PawPrint,
    Pill,
    QrCode,
    Receipt,
    Scan,
    ScanText,
    Search,
    Settings,
    Shield,
    ShieldCheck,
    SlidersHorizontal,
    Smile,
    Stethoscope,
    Tag,
    Ticket,
    Truck,
    UserCheck,
    Users,
    Utensils,
    Video,
    Wallet,
    Wrench,
    XCircle,
} from '@lucide/vue';
import type { Component } from 'vue';
import { toSidebarSectionKey } from '@/lib/sidebarVisibility';
import type { NavGroup, NavItem } from '@/types';

export interface PatientNavCounts {
    relativesCount: number;
    documentsCount: number;
    activeHomeCareCount?: number;
}

export interface AssistanceNavCounts {
    pending_confirmation: number;
    to_check: number;
    preconsultation: number;
    cancelled: number;
    rescheduled: number;
    in_consultation: number;
    completed: number;
}

export interface SidebarMenuContext {
    roleSlug: string | null;
    isSuperuser: boolean;
    homeUrl: string;
    dashboardUrl: string;
    visibleModules: string[];
    moduleDisplayNames: Record<string, string>;
    patientNavCounts?: PatientNavCounts | null;
    assistanceNavCounts?: AssistanceNavCounts | null;
    assistanceSelectedDate?: string | null;
}

export type RoleSidebarMenuBuilder = (ctx: SidebarMenuContext) => NavGroup[];

type SidebarEntryDefinition =
    | { kind: 'module'; module: string }
    | { kind: 'stub'; slug: string; title: string; icon: Component };

type SidebarSectionDefinition = {
    title: string;
    icon: Component;
    entries: SidebarEntryDefinition[];
};

const CONSOLIDATED_INFRASTRUCTURE = new Set([
    'ambulatories',
    'hospital-rooms',
    'consulting-rooms',
]);

export const MODULE_ICON_MAP: Record<string, Component> = {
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
    'staff-attendance': ShieldCheck,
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
    'health-centers': Hospital,
    'medical-records': FileHeart,
    icd11: BookOpenText,
    'hospital-rooms': BedDouble,
    'non-working-days': CalendarOff,
    'system-parameters': SlidersHorizontal,
    'patient-promotions': Tag,
};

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
            { kind: 'module', module: 'staff-attendance' },
            { kind: 'module', module: 'patient-evolution' },
            { kind: 'module', module: 'patient-tracking' },
            { kind: 'module', module: 'general-search' },
            { kind: 'module', module: 'medical-consultation' },
            { kind: 'module', module: 'patient-promotions' },
        ],
    },
];

const EXPERIMENTAL_MODULE_NAMES = new Set<string>(
    MENU_SECTIONS.find((section) => section.title === 'EXPERIMENTALES')
        ?.entries.flatMap((entry) =>
            entry.kind === 'module' ? [entry.module] : [],
        ) ?? [],
);

function fallbackModuleTitle(moduleName: string): string {
    return moduleName
        .replace(/[-_]+/g, ' ')
        .split(' ')
        .filter((part) => part !== '')
        .map((part) => part.charAt(0).toUpperCase() + part.slice(1))
        .join(' ');
}

function moduleTitle(
    moduleName: string,
    displayNames: Record<string, string>,
): string {
    const dbTitle = displayNames[moduleName];

    if (dbTitle && dbTitle !== '') {
        return dbTitle;
    }

    return fallbackModuleTitle(moduleName);
}

function moduleIcon(moduleName: string): Component {
    return MODULE_ICON_MAP[moduleName] ?? FileText;
}

/**
 * Primera opción fija en el sidebar para cualquier rol.
 */
export function buildHomeNavItem(ctx: SidebarMenuContext): NavItem {
    const isPatient = !ctx.isSuperuser && ctx.roleSlug === 'paciente';

    return {
        id: isPatient ? 'patient-home-link-btn' : 'sidebar-home-link',
        title: 'Inicio',
        href: ctx.homeUrl,
        icon: Home,
        visibilityKey: 'item:home',
        alwaysVisible: true,
    };
}

/**
 * Menú estructurado por prioridad para el rol Paciente, con grupos
 * visibles sin colapsar y contadores en vivo.
 */
export function buildPatientSidebarGroups(ctx: SidebarMenuContext): NavGroup[] {
    const visibleSet = new Set(ctx.visibleModules);
    const assignedModules = new Set<string>(['patient-dashboard']);
    const hasPatientDashboard = visibleSet.has('patient-dashboard');

    const groups: NavGroup[] = [
        {
            id: 'home',
            items: [buildHomeNavItem(ctx)],
        },
    ];

    const medicalCareItems: NavItem[] = [];

    if (visibleSet.has('new-appointment')) {
        assignedModules.add('new-appointment');
        medicalCareItems.push({
            id: 'patient-new-appointment-link',
            title: 'Agendar Cita',
            href: '/new-appointment',
            icon: CalendarPlus,
            visibilityKey: 'item:patient-new-appointment',
            matchPrefixes: ['/new-appointment'],
        });
    }

    if (visibleSet.has('doctor-directory')) {
        assignedModules.add('doctor-directory');
        medicalCareItems.push({
            id: 'patient-doctor-directory-link',
            title: 'Directorio Médico',
            href: '/doctor-directory',
            icon: Stethoscope,
            visibilityKey: 'item:patient-doctor-directory',
            matchPrefixes: ['/doctor-directory'],
        });
    }

    const hasActiveHomeCare =
        (ctx.patientNavCounts?.activeHomeCareCount ?? 0) > 0;

    if (hasPatientDashboard && hasActiveHomeCare) {
        medicalCareItems.push({
            id: 'patient-home-care-link',
            title: 'Atención Domiciliaria',
            href: '/patient-dashboard/home-care',
            icon: HeartPulse,
            visibilityKey: 'item:patient-home-care',
            matchPrefixes: ['/patient-dashboard/home-care'],
        });
    }

    if (medicalCareItems.length > 0) {
        groups.push({
            id: 'patient-medical-care',
            label: 'Atención Médica',
            visibilityKey: toSidebarSectionKey('Atención Médica'),
            items: medicalCareItems,
        });
    }

    if (hasPatientDashboard) {
        groups.push({
            id: 'patient-health-family',
            label: 'Mi Salud y Familia',
            visibilityKey: toSidebarSectionKey('Mi Salud y Familia'),
            items: [
                {
                    id: 'patient-documents-link-btn',
                    title: 'Mis Documentos',
                    href: '/patient-dashboard/documents',
                    icon: FolderOpen,
                    badge: ctx.patientNavCounts?.documentsCount ?? 0,
                    visibilityKey: 'item:patient-documents',
                    matchPrefixes: ['/patient-dashboard/documents'],
                },
                {
                    id: 'patient-relatives-link-btn',
                    title: 'Familiares',
                    href: '/patient-dashboard/relatives',
                    icon: Users,
                    badge: ctx.patientNavCounts?.relativesCount ?? 0,
                    visibilityKey: 'item:patient-relatives',
                    matchPrefixes: [
                        '/patient-dashboard/relatives',
                        '/patient-dashboard/family-tree',
                    ],
                },
            ],
        });
    }

    const extraItems: NavItem[] = [];

    for (const moduleName of ctx.visibleModules) {
        if (
            assignedModules.has(moduleName) ||
            CONSOLIDATED_INFRASTRUCTURE.has(moduleName)
        ) {
            continue;
        }

        if (
            EXPERIMENTAL_MODULE_NAMES.has(moduleName) &&
            moduleName !== 'staff-attendance'
        ) {
            continue;
        }

        extraItems.push({
            title: moduleTitle(moduleName, ctx.moduleDisplayNames),
            href: `/${moduleName}`,
            icon: moduleIcon(moduleName),
            visibilityKey: `module:${moduleName}`,
            matchPrefixes: [`/${moduleName}`],
        });
    }

    if (extraItems.length > 0) {
        groups.push({
            id: 'patient-extra-modules',
            label: 'Otros Módulos',
            visibilityKey: toSidebarSectionKey('Otros Módulos'),
            items: extraItems,
        });
    }

    return groups.filter((group) => group.items.length > 0);
}

/**
 * Menú por defecto para los roles HIS (mantiene las secciones actuales
 * colapsables debajo de la opción fija Inicio).
 */
export function buildDefaultHisSidebarGroups(
    ctx: SidebarMenuContext,
): NavGroup[] {
    const visibleSet = new Set(ctx.visibleModules);
    const assignedModules = new Set<string>();
    const platformItems: NavItem[] = [];
    const isDoctorRole = !ctx.isSuperuser && ctx.roleSlug === 'doctor';

    if (!ctx.isSuperuser) {
        assignedModules.add('doctor-directory');
    }

    for (const section of MENU_SECTIONS) {
        if (section.title === 'EXPERIMENTALES' && !ctx.isSuperuser) {
            for (const entry of section.entries) {
                if (entry.kind === 'module') {
                    assignedModules.add(entry.module);
                }
            }

            if (visibleSet.has('staff-attendance')) {
                platformItems.push({
                    title: section.title,
                    icon: section.icon,
                    visibilityKey: toSidebarSectionKey(section.title),
                    items: [
                        {
                            title: moduleTitle(
                                'staff-attendance',
                                ctx.moduleDisplayNames,
                            ),
                            href: '/staff-attendance',
                            icon: moduleIcon('staff-attendance'),
                            visibilityKey: 'module:staff-attendance',
                        },
                    ],
                });
            }

            continue;
        }

        const children: NavItem[] = [];

        for (const entry of section.entries) {
            if (entry.kind === 'stub') {
                // Unimplemented placeholders are only visible to an
                // active superusuario; their routes are protected
                // server-side by EnsureModuleAccess as well.
                if (ctx.isSuperuser) {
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

            if (!ctx.isSuperuser && entry.module === 'doctor-directory') {
                continue;
            }

            assignedModules.add(entry.module);

            children.push({
                title: moduleTitle(entry.module, ctx.moduleDisplayNames),
                href: `/${entry.module}`,
                icon: moduleIcon(entry.module),
                visibilityKey: `module:${entry.module}`,
            });
        }

        if (children.length === 0) {
            continue;
        }

        platformItems.push({
            title: section.title,
            icon: section.icon,
            visibilityKey: toSidebarSectionKey(section.title),
            items: children,
        });
    }

    // Respaldo: cualquier módulo futuro no mapeado aún se inserta antes de EXPERIMENTALES.
    const unmappedItems: NavItem[] = [];

    for (const moduleName of ctx.visibleModules) {
        if (
            assignedModules.has(moduleName) ||
            CONSOLIDATED_INFRASTRUCTURE.has(moduleName)
        ) {
            continue;
        }

        unmappedItems.push({
            title: moduleTitle(moduleName, ctx.moduleDisplayNames),
            href: `/${moduleName}`,
            icon: moduleIcon(moduleName),
            visibilityKey: `module:${moduleName}`,
        });
    }

    if (unmappedItems.length > 0) {
        const experimentalIndex = platformItems.findIndex(
            (item) => item.title === 'EXPERIMENTALES',
        );

        if (experimentalIndex >= 0) {
            platformItems.splice(experimentalIndex, 0, ...unmappedItems);
        } else {
            platformItems.push(...unmappedItems);
        }
    }

    const homeItems: NavItem[] = [buildHomeNavItem(ctx)];

    if (isDoctorRole && visibleSet.has('doctor-directory')) {
        homeItems.push({
            id: 'doctor-directory-link',
            title: 'Directorio Médico',
            href: '/doctor-directory',
            icon: Stethoscope,
            visibilityKey: 'item:doctor-directory',
            matchPrefixes: ['/doctor-directory'],
        });
    }

    const groups: NavGroup[] = [
        {
            id: 'home',
            items: homeItems,
        },
    ];

    if (platformItems.length > 0) {
        groups.push({
            id: 'platform',
            label: 'Plataforma',
            items: platformItems,
        });
    }

    return groups;
}

/**
 * Menú operativo exclusivo para el rol Personal Asistencial.
 * Reemplaza Plataforma y secciones administrativas por el flujo médico filtrable.
 */
export function buildAssistanceSidebarGroups(
    ctx: SidebarMenuContext,
): NavGroup[] {
    const counts = ctx.assistanceNavCounts;
    const validDate =
        ctx.assistanceSelectedDate &&
        /^\d{4}-\d{2}-\d{2}$/.test(ctx.assistanceSelectedDate)
            ? ctx.assistanceSelectedDate
            : null;
    const buildHref = (stage?: string): string => {
        const params = new URLSearchParams();

        if (stage) {
            params.set('stage', stage);
        }

        if (validDate) {
            params.set('date', validDate);
        }

        const qs = params.toString();

        return qs
            ? `/assistance-dashboard?${qs}`
            : '/assistance-dashboard';
    };

    return [
        {
            id: 'home',
            items: [
                {
                    id: 'assistance-home-link',
                    title: 'Inicio',
                    href: buildHref(),
                    icon: Home,
                    visibilityKey: 'item:home',
                    alwaysVisible: true,
                    exactQuery: true,
                },
            ],
        },
        {
            id: 'assistance-medical-flow',
            label: 'ATENCIÓN Y FLUJO MÉDICO',
            badge: 'Activos',
            visibilityKey: toSidebarSectionKey('Atención y Flujo Médico'),
            items: [
                {
                    id: 'assistance-stage-pending-confirmation',
                    title: 'Por Confirmar',
                    href: buildHref('pending_confirmation'),
                    icon: CalendarCheck,
                    badge: counts?.pending_confirmation ?? 0,
                    visibilityKey: 'item:assistance-stage-pending-confirmation',
                },
                {
                    id: 'assistance-stage-to-check',
                    title: 'Confirmadas',
                    href: buildHref('to_check'),
                    icon: ClipboardCheck,
                    badge: counts?.to_check ?? 0,
                    visibilityKey: 'item:assistance-stage-to-check',
                },
                {
                    id: 'assistance-stage-preconsultation',
                    title: 'En Preconsulta',
                    href: buildHref('preconsultation'),
                    icon: Stethoscope,
                    badge: counts?.preconsultation ?? 0,
                    visibilityKey: 'item:assistance-stage-preconsultation',
                },
                {
                    id: 'assistance-stage-in-consultation',
                    title: 'En Consulta',
                    href: buildHref('in_consultation'),
                    icon: UserCheck,
                    badge: counts?.in_consultation ?? 0,
                    visibilityKey: 'item:assistance-stage-in-consultation',
                },
                {
                    id: 'assistance-stage-completed',
                    title: 'Finalizadas',
                    href: buildHref('completed'),
                    icon: CheckCircle2,
                    badge: counts?.completed ?? 0,
                    visibilityKey: 'item:assistance-stage-completed',
                },
                {
                    id: 'assistance-stage-rescheduled',
                    title: 'Reprogramadas',
                    href: buildHref('rescheduled'),
                    icon: CalendarSync,
                    badge: counts?.rescheduled ?? 0,
                    visibilityKey: 'item:assistance-stage-rescheduled',
                },
                {
                    id: 'assistance-stage-cancelled',
                    title: 'Canceladas',
                    href: buildHref('cancelled'),
                    icon: XCircle,
                    badge: counts?.cancelled ?? 0,
                    visibilityKey: 'item:assistance-stage-cancelled',
                },
            ],
        },
    ];
}

/**
 * Registro extensible de constructores de menú por slug de rol.
 * En futuras iteraciones se pueden agregar `doctor`, `enfermeria`,
 * `administrador`, etc. sin modificar los componentes.
 */
export const ROLE_MENU_BUILDERS: Record<string, RoleSidebarMenuBuilder> = {
    paciente: buildPatientSidebarGroups,
    asistencial: buildAssistanceSidebarGroups,
};

export function resolveSidebarGroups(ctx: SidebarMenuContext): NavGroup[] {
    if (!ctx.isSuperuser && ctx.roleSlug && ROLE_MENU_BUILDERS[ctx.roleSlug]) {
        return ROLE_MENU_BUILDERS[ctx.roleSlug](ctx);
    }

    return buildDefaultHisSidebarGroups(ctx);
}

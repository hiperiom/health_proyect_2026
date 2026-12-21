export type Appearance = 'light' | 'dark' | 'system';
export type ResolvedAppearance = 'light' | 'dark';

export type AppVariant = 'header' | 'sidebar';

export type FlashToast = {
    type: 'success' | 'info' | 'warning' | 'error';
    title?: string;
    message: string;
};

export type BreadcrumbItem = {
    title: string;
    href: string;
};

export interface NavItem {
    id?: string;
    title: string;
    href?: string;
    icon?: any;
    badge?: number | string | null;
    matchPrefixes?: string[];
    exactQuery?: boolean;
    alwaysVisible?: boolean;
    isActive?: boolean;
    unavailable?: boolean;
    visibilityKey?: string;
    items?: NavItem[];
}

export interface NavGroup {
    id: string;
    label?: string;
    badge?: string | number | null;
    visibilityKey?: string;
    items: NavItem[];
}

export interface SidebarRolePreview {
    id: number;
    name: string;
    slug: string;
    homeUrl: string;
    accessibleModules: string[];
}

export type HealthCenterBranchSummary = {
    id: number;
    name: string;
    is_active: boolean;
    google_maps_url: string | null;
};

export type HealthCenterBranchOption = {
    id: number;
    name: string;
    health_center_id: number | null;
    health_center_name: string | null;
    is_active: boolean;
};

export type HealthCenter = {
    id: number;
    name: string;
    center_type: string;
    centerTypeLabel: string;
    tax_id: string | null;
    phone: string | null;
    email: string | null;
    description: string | null;
    google_maps_url: string | null;
    image: string | null;
    imageUrl: string | null;
    is_active: boolean;
    branchesCount: number;
    branchIds: number[];
    branches: HealthCenterBranchSummary[];
    createdAt: string | null;
    updatedAt: string | null;
};

export type AmbulatoryHealthCenterOption = {
    id: number;
    name: string;
    is_active: boolean;
};

export type Ambulatory = {
    id: number;
    health_center_id: number | null;
    healthCenterName: string | null;
    name: string;
    description: string | null;
    google_maps_url: string | null;
    image: string | null;
    imageUrl: string | null;
    is_active: boolean;
    createdAt: string | null;
    updatedAt: string | null;
};

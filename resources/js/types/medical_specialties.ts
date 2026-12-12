export type MedicalSpecialtyParentOption = {
    id: number;
    name: string;
    parent_id: number | null;
};

export type MedicalSpecialty = {
    id: number;
    name: string;
    description: string | null;
    image: string | null;
    imageUrl: string | null;
    parent_id: number | null;
    is_active: boolean;
    isActive: boolean;
    parent: {
        id: number;
        name: string;
    } | null;
    childrenCount: number;
    createdAt: string | null;
    updatedAt: string | null;
};

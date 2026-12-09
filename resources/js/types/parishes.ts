export type ParishStateOption = {
    id: number;
    name: string;
};

export type ParishMunicipalityOption = {
    id: number;
    name: string;
    state_id: number | null;
};

export type Parish = {
    id: number;
    name: string;
    description: string | null;
    value: string | null;
    municipality_id: number;
    is_active: boolean;
    municipality: {
        id: number;
        name: string;
        state_id: number | null;
        state: {
            id: number;
            name: string;
        } | null;
    } | null;
    createdAt: string | null;
    updatedAt: string | null;
};

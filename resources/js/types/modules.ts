export type ModuleTypeOption = {
    value: string;
    label: string;
    badgeClass: string;
};

export type ModuleModel = {
    id: number;
    name: string;
    display_name: string | null;
    type: string;
    typeLabel: string;
    typeBadgeClass: string;
    description: string | null;
    createdAt: string;
    updatedAt: string;
};

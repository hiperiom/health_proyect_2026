export type ConsultingRoom = {
    id: number;
    code: string;
    name: string;
    floor: string | null;
    wing: string | null;
    description: string | null;
    isActive: boolean;
    schedulesCount: number;
    createdAt: string | null;
    updatedAt: string | null;
};

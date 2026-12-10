export type WaitingRoomProviderStatus =
    | 'available'
    | 'with-patient'
    | 'in-surgery'
    | 'on-break'
    | 'busy'
    | 'other';

export type WaitingRoomFilter = 'all' | WaitingRoomProviderStatus;

export type WaitingRoomPatientStatus =
    | 'waiting'
    | 'next-up'
    | 'with-provider'
    | 'in-surgery'
    | 'see-desk';

export type WaitingRoomPatient = {
    id: number;
    appt: string;
    arrival: string;
    status: WaitingRoomPatientStatus;
    time: string | null;
};

export type WaitingRoomProvider = {
    id: number;
    name: string;
    specialty: string;
    status: WaitingRoomProviderStatus;
    patients: WaitingRoomPatient[];
    extra: number;
};

export type WaitingRoomStatusMeta = {
    key: WaitingRoomProviderStatus;
    label: string;
    filterLabel: string;
    dotClass: string;
    badgeClass: string;
    headerClass: string;
    avatarClass: string;
};

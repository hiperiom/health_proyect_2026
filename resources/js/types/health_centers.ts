export type EffectiveStatus =
    | 'active'
    | 'inactive_self'
    | 'blocked_by_parent'
    | 'inactive_and_blocked';

export type BlockingAncestorType = 'health_center' | 'branch' | 'floor';

export type BlockingAncestor = {
    type: BlockingAncestorType;
    id: number;
    uuid: string;
    name: string;
};

export type SpaceTypeValue =
    | 'room'
    | 'office'
    | 'operating_room'
    | 'cubicle'
    | 'laboratory';

export type SpaceOperationalStatusValue =
    | 'available'
    | 'occupied'
    | 'reserved'
    | 'cleaning'
    | 'sterilizing'
    | 'maintenance';

export type SelectOption = {
    value: string;
    label: string;
};

export type SpaceTypeOption = {
    value: SpaceTypeValue;
    label: string;
    shortLabel: string;
    pluralLabel: string;
    defaultCapacity: number;
    defaultBookable: boolean;
    isSchedulableType: boolean;
};

export type OperationalStatusOption = {
    value: SpaceOperationalStatusValue;
    label: string;
    isAssignable: boolean;
};

export type SpaceNode = {
    id: number;
    uuid: string;
    branch_floor_id: number;
    floorCode: string;
    floorName: string;
    ambulatory_id: number;
    branchName: string;
    health_center_id: number;
    healthCenterName: string;
    space_type: SpaceTypeValue;
    spaceTypeLabel: string;
    spaceTypeShortLabel: string;
    code: string;
    name: string;
    wing: string | null;
    operational_status: SpaceOperationalStatusValue;
    operationalStatusLabel: string;
    capacity: number;
    is_bookable: boolean;
    attributes: Record<string, unknown>;
    notes: string | null;
    is_active: boolean;
    isEffectivelyActive: boolean;
    isBlockedByAncestor: boolean;
    effectiveStatus: EffectiveStatus;
    blockingAncestor: BlockingAncestor | null;
    legacyHospitalRoomId: number | null;
    legacyConsultingRoomId: number | null;
    createdAt: string | null;
    updatedAt: string | null;
};

export type FloorNode = {
    id: number;
    uuid: string;
    ambulatory_id: number;
    branchName: string;
    code: string;
    name: string;
    floor_order: number;
    is_ground_floor: boolean;
    description: string | null;
    is_active: boolean;
    isEffectivelyActive: boolean;
    isBlockedByAncestor: boolean;
    effectiveStatus: EffectiveStatus;
    blockingAncestor: BlockingAncestor | null;
    spacesCount: number;
    operationalSpacesCount: number;
    blockedSpacesCount: number;
    spacesByType: Record<string, number>;
    spaces: SpaceNode[];
    createdAt: string | null;
    updatedAt: string | null;
};

export type BranchNode = {
    id: number;
    uuid: string;
    health_center_id: number;
    healthCenterName: string;
    name: string;
    code: string | null;
    description: string | null;
    google_maps_url: string | null;
    opening_time: string | null;
    closing_time: string | null;
    openingTimeLabel: string | null;
    closingTimeLabel: string | null;
    operatingHoursLabel: string | null;
    image: string | null;
    imageUrl: string | null;
    is_active: boolean;
    isEffectivelyActive: boolean;
    isBlockedByAncestor: boolean;
    effectiveStatus: EffectiveStatus;
    blockingAncestor: BlockingAncestor | null;
    floorsCount: number;
    spacesCount: number;
    operationalSpacesCount: number;
    blockedSpacesCount: number;
    floors: FloorNode[];
    createdAt: string | null;
    updatedAt: string | null;
};

export type HealthCenterNode = {
    id: number;
    uuid: string;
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
    isEffectivelyActive: boolean;
    isBlockedByAncestor: boolean;
    effectiveStatus: EffectiveStatus;
    blockingAncestor: BlockingAncestor | null;
    branchesCount: number;
    floorsCount: number;
    spacesCount: number;
    operationalSpacesCount: number;
    blockedSpacesCount: number;
    branchIds: number[];
    branches: BranchNode[];
    createdAt: string | null;
    updatedAt: string | null;
};

export type InfrastructureStats = {
    totalCenters: number;
    activeCenters: number;
    totalBranches: number;
    activeBranches: number;
    totalFloors: number;
    totalSpaces: number;
    operationalSpaces: number;
    blockedSpaces: number;
    spacesByType: Record<string, number>;
};

export type InfrastructurePermissions = {
    create: boolean;
    update: boolean;
    delete: boolean;
};

export type InfrastructureFilters = {
    search?: string;
    status?: string;
    center_type?: string;
    space_type?: string;
    tab?: string;
    center?: string;
    branch?: string;
    floor?: string;
    health_center_id?: string | number;
};

export type HealthCentersPageProps = {
    workspace: {
        centers: HealthCenterNode[];
        stats: InfrastructureStats;
    };
    filters?: InfrastructureFilters;
    centerTypes: Record<string, string>;
    spaceTypes: SpaceTypeOption[];
    operationalStatuses: OperationalStatusOption[];
    roomTypes: SelectOption[];
    genderPolicies: SelectOption[];
    isolationTypes: SelectOption[];
    can: InfrastructurePermissions;
};

export type SelectionTarget =
    | { level: 'center'; center: HealthCenterNode }
    | { level: 'branch'; center: HealthCenterNode; branch: BranchNode }
    | {
          level: 'floor';
          center: HealthCenterNode;
          branch: BranchNode;
          floor: FloorNode;
      };

export type DeleteTarget =
    | {
          level: 'center';
          id: number;
          name: string;
          url: string;
          warning: string;
      }
    | {
          level: 'branch';
          id: number;
          name: string;
          url: string;
          warning: string;
      }
    | {
          level: 'floor';
          id: number;
          name: string;
          url: string;
          warning: string;
      }
    | {
          level: 'space';
          id: number;
          name: string;
          url: string;
          warning: string;
      };

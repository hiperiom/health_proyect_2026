export type FamilyRelationshipValue = 'padre' | 'madre' | 'hijo';

export type FamilyRelationshipOption = {
    value: FamilyRelationshipValue;
    label: string;
    uniquePerPatient: boolean;
};

export type SelectOption = {
    value: string;
    label: string;
};

export type GeoStateOption = {
    id: number;
    name: string;
};

export type GeoMunicipalityOption = {
    id: number;
    name: string;
    state_id: number | null;
};

export type PatientRelativesSummary = {
    total: number;
    hasFather: boolean;
    hasMother: boolean;
    childrenCount: number;
};

export type PatientRelativeItem = {
    id: number;
    relativeUserId: number;
    relationshipType: FamilyRelationshipValue;
    relationshipLabel: string;
    generation: number;
    fullName: string;
    firstName: string;
    lastName: string;
    initials: string;
    nacionality: string | null;
    dni: string | null;
    formattedDni: string | null;
    birthDate: string | null;
    age: number | null;
    gender: string | null;
    genderLabel: string | null;
    email: string;
    phoneMobile: string | null;
    phoneLandline: string | null;
    stateId: number | null;
    stateName: string | null;
    municipalityId: number | null;
    municipalityName: string | null;
    address: string | null;
    photoUrl: string | null;
    createdAt: string | null;
};

export type FamilyTreeNodeRole = 'father' | 'mother' | 'self' | 'child';

export type FamilyTreePersonNode = {
    relativeId: number | null;
    userId: number;
    role: FamilyTreeNodeRole;
    roleLabel: string;
    fullName: string;
    initials: string;
    formattedDni: string | null;
    birthDate: string | null;
    age: number | null;
    genderLabel: string | null;
    phoneMobile: string | null;
    email: string;
    photoUrl: string | null;
};

export type FamilyTreePayload = {
    self: FamilyTreePersonNode;
    parents: {
        father: FamilyTreePersonNode | null;
        mother: FamilyTreePersonNode | null;
    };
    children: FamilyTreePersonNode[];
    summary: PatientRelativesSummary;
};

export type PatientPromotionIconKey =
    | 'heart-pulse'
    | 'flask-conical'
    | 'stethoscope'
    | 'video'
    | 'calendar-check'
    | 'shield-check'
    | 'sparkles'
    | 'tag';

export type PatientPromotionCtaVariant = 'primary' | 'outline';

export type PatientPromotionOption = {
    value: string;
    label: string;
};

export type PatientPromotionRecord = {
    id: number;
    title: string;
    description: string;
    badge_label: string;
    badgeLabel: string;
    icon: PatientPromotionIconKey;
    cta_label: string;
    ctaLabel: string;
    cta_variant: PatientPromotionCtaVariant;
    ctaVariant: PatientPromotionCtaVariant;
    appointment_modality: string | null;
    appointmentModality: string | null;
    modalityLabel: string | null;
    terms: string | null;
    starts_at: string | null;
    startsAt: string | null;
    ends_at: string | null;
    endsAt: string | null;
    validityLabel: string;
    display_order: number;
    displayOrder: number;
    is_featured: boolean;
    isFeatured: boolean;
    is_active: boolean;
    isActive: boolean;
    isCurrentlyVisible: boolean;
    createdAt: string | null;
    updatedAt: string | null;
};

export type PatientPromotionsPaginationMeta = {
    current_page?: number;
    last_page?: number;
    per_page?: number;
    total?: number;
    from?: number | null;
    to?: number | null;
};

export type PatientPromotionsPageProps = {
    items: PatientPromotionsPaginationMeta & {
        data: PatientPromotionRecord[];
        meta?: PatientPromotionsPaginationMeta;
    };
    item?: PatientPromotionRecord;
    filters?: {
        search?: string;
        status?: string;
        modality?: string;
        per_page?: number;
    };
    availableIcons: PatientPromotionOption[];
    availableModalities: PatientPromotionOption[];
    availableCtaVariants: PatientPromotionOption[];
};

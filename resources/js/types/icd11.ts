export type Icd11Source = 'docker' | 'cloud' | 'local';

export interface Icd11CodeItem {
    id?: number;
    code: string;
    title: string;
    chapter_code: string;
    chapter_title: string;
    parent_code?: string | null;
    linearization_uri?: string | null;
    foundation_uri?: string | null;
    definition?: string | null;
    inclusions: string[];
    exclusions: string[];
    is_leaf: boolean;
    is_frequent: boolean;
    source: string;
}

export interface Icd11ChapterItem {
    code: string;
    title: string;
    local_count: number;
}

export interface Icd11Status {
    driver: string;
    active_source: Icd11Source;
    active_source_label: string;
    release: string;
    language: string;
    local_count: number;
    frequent_count: number;
    docker_configured: boolean;
    docker_reachable: boolean;
    cloud_configured: boolean;
}

export interface Icd11SearchResult {
    source: Icd11Source;
    source_label: string;
    fallback_used: boolean;
    total: number;
    items: Icd11CodeItem[];
}

export interface Icd11Filters {
    search: string;
    chapter: string;
    frequent: boolean;
    code: string;
}

export interface Icd11SuggestResponse {
    source: Icd11Source;
    source_label: string;
    items: Icd11CodeItem[];
}

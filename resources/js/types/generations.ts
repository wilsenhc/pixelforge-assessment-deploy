export interface QuoteTokens {
    text: { min: number; estimate: number; max: number };
    images: number;
    output: number;
    reasoning: { min: number; estimate: number; max: number };
    total_estimate: number;
}

export interface Quote {
    tokens: QuoteTokens;
    cost: { min: string; estimate: string; max: string };
    price: { min: string; estimate: string; max: string };
    display: {
        price_estimate: string;
        price_min: string;
        price_max: string;
        cost_estimate: string;
    };
    markup_basis_points: number;
}

export interface Generation {
    id: string;
    prompt: string;
    size: string;
    quality: string;
    reference_images: string[];
    status: string;
    status_label: string;
    status_tone: 'pending' | 'active' | 'success' | 'danger';
    attempt: number;
    retry_of: string | null;
    quote: {
        min: string;
        estimate: string;
        max: string;
        estimate_display: string;
    };
    price: {
        estimated: string;
        actual: string | null;
        actual_display: string | null;
    };
    image_url: string | null;
    image_expired: boolean;
    image_expires_at: string | null;
    error: { code: string; message: string } | null;
    can_retry: boolean;
    created_at: string | null;
    completed_at: string | null;
}

export interface Balance {
    available: string;
    available_display: string;
    affordable?: boolean;
}

export interface LedgerEntry {
    id: number;
    type: string;
    type_label: string;
    amount: string;
    amount_display: string;
    balance_after: string;
    balance_after_display: string;
    note: string | null;
    created_at: string | null;
    generation_id: string | null;
}

export interface PaginationLink {
    url: string | null;
    label: string;
    active: boolean;
}

export interface Paginated<T> {
    data: T[];
    links: PaginationLink[];
    current_page: number;
    last_page: number;
    total: number;
}

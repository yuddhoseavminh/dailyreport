export type ReportStatus = 'DRAFT' | 'SUBMITTED' | 'UNDER_REVIEW' | 'APPROVED' | 'REJECTED' | 'RESUBMITTED';
export type BranchStatus = 'APPROVED' | 'PARTIAL' | 'PENDING' | 'REJECTED' | 'MISSING';
export type ProductType = 'PURCHASED' | 'FREE';
export type FreeSource = 'FROM_PURCHASE' | 'EXTERNAL';

export interface BranchRef {
    id: number;
    code: string;
    name: string;
    name_km?: string | null;
}

export interface User {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    locale: 'en' | 'km';
    role: { id: number; slug: string; name: string } | null;
    permissions: string[];
    all_branches: boolean;
    /** System setting: false = submitted reports are approved immediately. */
    require_approval: boolean;
    branches: BranchRef[];
}

export interface Paginated<T> {
    data: T[];
    meta?: { current_page: number; last_page: number; per_page: number; total: number };
    current_page?: number;
    last_page?: number;
    total?: number;
    per_page?: number;
}

export interface ReportItem {
    id?: number;
    line_no?: number;
    brand_id: number | null;
    brand_name?: string | null;
    product_id: number;
    product_code: string;
    product_name: string;
    unit_name: string;
    product_type: ProductType;
    free_source: FreeSource | null;
    quantity: number;
    purchase_price: number | null;
    remark: string | null;
}

export interface Approval {
    id: number;
    action: string;
    from_status: string | null;
    to_status: string;
    version: number;
    comment: string | null;
    user: { id: number; name: string } | null;
    has_snapshot: boolean;
    snapshot: { items: ReportItem[]; version: number } | null;
    created_at: string;
}

export interface Report {
    id: number;
    report_number: string;
    sales_revenue: string | null;
    revenue_currency: 'USD' | 'KHR';
    report_date: string;
    status: ReportStatus;
    version: number;
    note: string | null;
    rejection_reason: string | null;
    branch?: BranchRef;
    creator?: { id: number; name: string };
    reviewer?: { id: number; name: string } | null;
    approver?: { id: number; name: string } | null;
    submitted_at: string | null;
    approved_at: string | null;
    created_at: string;
    items_count?: number;
    purchased_qty?: number;
    free_qty?: number;
    items?: ReportItem[];
    approvals?: Approval[];
    attachments?: { id: number; original_name: string; size: number; mime_type: string | null; created_at: string }[];
    can: { update: boolean; submit: boolean; delete: boolean; review: boolean; reopen: boolean } | null;
}

export interface SummaryRow {
    brand_id: number | null;
    brand_name: string;
    product_id: number;
    product_code: string;
    product_name: string;
    unit_name: string;
    purchased: number;
    free_from_purchase: number;
    free_external: number;
    total_free: number;
    total: number;
}

export interface Totals {
    purchased: number;
    free_from_purchase: number;
    free_external: number;
    total_free: number;
    total: number;
}

export interface SummaryBranch {
    branch_id: number;
    branch_code: string;
    branch_name: string;
    branch_name_km: string | null;
    status: BranchStatus;
    report_counts: { approved: number; pending: number; rejected: number; draft: number };
    pending_quantity: number;
    rows: SummaryRow[];
    totals: Totals;
    reported_days?: number;
    expected_days?: number;
    missing_days?: string[];
}

export interface Summary {
    type: 'DAILY' | 'MONTHLY' | 'RANGE';
    period: string;
    from: string;
    to: string;
    branches: SummaryBranch[];
    totals: Totals;
    brand_totals: (Totals & { brand_id: number | null; brand_name: string })[];
    status_summary: {
        branches: number;
        approved: number;
        partial: number;
        pending: number;
        rejected: number;
        missing: number;
        missing_branches: string[];
    };
}

export interface Lookups {
    branches: BranchRef[];
    brands: { id: number; code: string; name: string; branch_ids: number[] }[];
    products: {
        id: number;
        brand_id: number | null;
        code: string;
        name: string;
        name_km: string | null;
        unit: string | null;
        category_id: number | null;
        default_purchase_price: number | null;
    }[];
    units: { id: number; name: string; name_km: string | null; symbol: string | null }[];
    categories: { id: number; name: string; name_km: string | null }[];
}

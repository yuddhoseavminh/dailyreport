import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react';

export type Locale = 'en' | 'km';

const en = {
    'app.name': 'KneaYerng Reporting',
    'nav.overview': 'Overview',
    'nav.reporting': 'Reporting',
    'nav.analytics': 'Reports',
    'nav.master': 'Master Data',
    'nav.system': 'System',
    'nav.dashboard': 'Dashboard',
    'nav.createReport': 'Create Report',
    'nav.purchased': 'Purchased Products',
    'nav.free': 'Free Products',
    'nav.daily': 'Daily Reports',
    'nav.monthly': 'Monthly Reports',
    'nav.approvals': 'Approval Center',
    'nav.history': 'Report History',
    'nav.branches': 'Branches',
    'nav.brands': 'Brands',
    'nav.products': 'Products',
    'nav.users': 'Users',
    'nav.telegram': 'Telegram',
    'nav.audit': 'Audit Logs',
    'nav.settings': 'System Settings',

    'status.DRAFT': 'Draft',
    'status.SUBMITTED': 'Submitted',
    'status.UNDER_REVIEW': 'Under review',
    'status.APPROVED': 'Approved',
    'status.REJECTED': 'Rejected',
    'status.RESUBMITTED': 'Resubmitted',
    'status.PENDING': 'Pending',
    'status.PARTIAL': 'Partial',
    'status.MISSING': 'Missing',
    'status.SENT': 'Sent',
    'status.FAILED': 'Failed',
    'status.SENDING': 'Sending',

    'type.PURCHASED': 'Purchased',
    'type.FREE': 'Free',
    'source.FROM_PURCHASE': 'Free with purchase',
    'source.EXTERNAL': 'External free',

    'common.save': 'Save',
    'common.cancel': 'Cancel',
    'common.delete': 'Delete',
    'common.edit': 'Edit',
    'common.add': 'Add',
    'common.new': 'New',
    'common.search': 'Search…',
    'common.export': 'Export',
    'common.exportExcel': 'Excel',
    'common.exportPdf': 'PDF',
    'common.branch': 'Branch',
    'common.allBranches': 'All branches',
    'common.brand': 'Brand',
    'common.allBrands': 'All brands',
    'common.product': 'Product',
    'common.code': 'Code',
    'common.name': 'Name',
    'common.nameKm': 'Khmer name',
    'common.quantity': 'Qty',
    'common.unit': 'Unit',
    'common.price': 'Purchase price',
    'common.remark': 'Remark',
    'common.date': 'Date',
    'common.month': 'Month',
    'common.from': 'From',
    'common.to': 'To',
    'common.status': 'Status',
    'common.allStatuses': 'All statuses',
    'common.type': 'Type',
    'common.source': 'Free source',
    'common.total': 'Total',
    'common.actions': 'Actions',
    'common.active': 'Active',
    'common.inactive': 'Inactive',
    'common.yes': 'Yes',
    'common.no': 'No',
    'common.loading': 'Loading…',
    'common.noData': 'No data yet',
    'common.view': 'View',
    'common.back': 'Back',
    'common.close': 'Close',
    'common.confirm': 'Confirm',
    'common.note': 'Note',
    'common.createdBy': 'Created by',
    'common.reportNo': 'Report No.',
    'common.items': 'Items',
    'common.saved': 'Saved',
    'common.deleted': 'Deleted',
    'common.page': 'Page',
    'common.of': 'of',
    'common.prev': 'Previous',
    'common.next': 'Next',

    'qty.purchased': 'Purchased',
    'qty.fromPurchase': 'Free w/ purchase',
    'qty.external': 'External free',
    'qty.totalFree': 'Total free',
    'qty.total': 'Total reported',

    'auth.title': 'Sign in',
    'auth.subtitle': 'Multi-branch product reporting',
    'auth.login': 'Email or username',
    'auth.password': 'Password',
    'auth.remember': 'Keep me signed in',
    'auth.submit': 'Sign in',
    'auth.logout': 'Sign out',

    'dash.title': 'Dashboard',
    'dash.totalBranches': 'Total branches',
    'dash.totalReports': 'Total reports',
    'dash.purchasedQty': 'Purchased quantity',
    'dash.freeQty': 'Free quantity',
    'dash.pending': 'Pending reports',
    'dash.approved': 'Approved reports',
    'dash.missing': 'Missing reports',
    'dash.missingHint': 'Branch-days without a submitted report',
    'dash.dailyTrend': 'Daily report trend',
    'dash.monthly': 'Monthly purchased vs free',
    'dash.branchComparison': 'Branch comparison',
    'dash.brandDistribution': 'Brand distribution',
    'dash.productStats': 'Top products',
    'dash.officialNote': 'Quantities include approved reports only.',

    'report.new': 'New report',
    'report.edit': 'Edit report',
    'report.lines': 'Products',
    'report.addLine': 'Add product',
    'report.pickProduct': 'Search product by name or code',
    'report.saveDraft': 'Save draft',
    'report.submit': 'Submit for approval',
    'report.submitNow': 'Submit report',
    'report.approve': 'Approve',
    'report.reject': 'Reject',
    'report.startReview': 'Start review',
    'report.requestCorrection': 'Request correction',
    'report.reason': 'Reason',
    'report.comment': 'Comment (optional)',
    'report.history': 'Approval history',
    'report.attachments': 'Attachments',
    'report.upload': 'Upload file',
    'report.version': 'Version',
    'report.rejected': 'Returned for correction',
    'report.created': 'Report saved',
    'report.submitted': 'Report submitted',
    'report.shortcuts': 'Tip: Enter in Qty adds a new line. Ctrl+S saves.',

    'daily.title': 'Daily Reports',
    'monthly.title': 'Monthly Reports',
    'summary.statusBoard': 'Branch report status',
    'summary.missingDays': 'Missing days',
    'summary.reportedDays': 'Reported days',
    'summary.pendingQty': 'Pending qty (not official)',
    'summary.noApproved': 'No approved data',
    'summary.grandTotal': 'Grand total',

    'approvals.title': 'Approval Center',
    'approvals.empty': 'Nothing waiting for review. 🎉',
    'history.title': 'Report History',
    'purchased.title': 'Purchased Products Report',
    'free.title': 'Free Products Report',
    'audit.title': 'Audit Logs',
    'settings.title': 'System Settings',
    'telegram.title': 'Telegram Settings',
    'users.title': 'User Management',
    'branches.title': 'Branch Management',
    'brands.title': 'Brand Management',
    'products.title': 'Product Management',

    'theme.light': 'Light',
    'theme.dark': 'Dark',
    'theme.system': 'System',
} as const;

export type TKey = keyof typeof en;

const km: Partial<Record<TKey, string>> = {
    'app.name': 'ប្រព័ន្ធរបាយការណ៍ KneaYerng',
    'nav.overview': 'ទិដ្ឋភាពទូទៅ',
    'nav.reporting': 'ការរាយការណ៍',
    'nav.analytics': 'របាយការណ៍',
    'nav.master': 'ទិន្នន័យមេ',
    'nav.system': 'ប្រព័ន្ធ',
    'nav.dashboard': 'ផ្ទាំងគ្រប់គ្រង',
    'nav.createReport': 'បង្កើតរបាយការណ៍',
    'nav.purchased': 'ផលិតផលទិញ',
    'nav.free': 'ផលិតផលឥតគិតថ្លៃ',
    'nav.daily': 'របាយការណ៍ប្រចាំថ្ងៃ',
    'nav.monthly': 'របាយការណ៍ប្រចាំខែ',
    'nav.approvals': 'មជ្ឈមណ្ឌលអនុម័ត',
    'nav.history': 'ប្រវត្តិរបាយការណ៍',
    'nav.branches': 'សាខា',
    'nav.brands': 'ម៉ាក',
    'nav.products': 'ផលិតផល',
    'nav.users': 'អ្នកប្រើប្រាស់',
    'nav.telegram': 'តេឡេក្រាម',
    'nav.audit': 'កំណត់ហេតុសវនកម្ម',
    'nav.settings': 'ការកំណត់ប្រព័ន្ធ',

    'status.DRAFT': 'ព្រាង',
    'status.SUBMITTED': 'បានដាក់ស្នើ',
    'status.UNDER_REVIEW': 'កំពុងពិនិត្យ',
    'status.APPROVED': 'បានអនុម័ត',
    'status.REJECTED': 'បានបដិសេធ',
    'status.RESUBMITTED': 'បានដាក់ស្នើឡើងវិញ',
    'status.PENDING': 'កំពុងរង់ចាំ',
    'status.PARTIAL': 'មួយផ្នែក',
    'status.MISSING': 'ខ្វះរបាយការណ៍',
    'status.SENT': 'បានផ្ញើ',
    'status.FAILED': 'បរាជ័យ',
    'status.SENDING': 'កំពុងផ្ញើ',

    'type.PURCHASED': 'ទិញ',
    'type.FREE': 'ឥតគិតថ្លៃ',
    'source.FROM_PURCHASE': 'ថែមពីការទិញ',
    'source.EXTERNAL': 'ឥតគិតថ្លៃពីខាងក្រៅ',

    'common.save': 'រក្សាទុក',
    'common.cancel': 'បោះបង់',
    'common.delete': 'លុប',
    'common.edit': 'កែប្រែ',
    'common.add': 'បន្ថែម',
    'common.new': 'ថ្មី',
    'common.search': 'ស្វែងរក…',
    'common.export': 'នាំចេញ',
    'common.branch': 'សាខា',
    'common.allBranches': 'គ្រប់សាខា',
    'common.brand': 'ម៉ាក',
    'common.allBrands': 'គ្រប់ម៉ាក',
    'common.product': 'ផលិតផល',
    'common.code': 'កូដ',
    'common.name': 'ឈ្មោះ',
    'common.nameKm': 'ឈ្មោះជាភាសាខ្មែរ',
    'common.quantity': 'បរិមាណ',
    'common.unit': 'ឯកតា',
    'common.price': 'តម្លៃទិញ',
    'common.remark': 'កំណត់សម្គាល់',
    'common.date': 'កាលបរិច្ឆេទ',
    'common.month': 'ខែ',
    'common.from': 'ពី',
    'common.to': 'ដល់',
    'common.status': 'ស្ថានភាព',
    'common.allStatuses': 'គ្រប់ស្ថានភាព',
    'common.type': 'ប្រភេទ',
    'common.source': 'ប្រភពឥតគិតថ្លៃ',
    'common.total': 'សរុប',
    'common.actions': 'សកម្មភាព',
    'common.active': 'សកម្ម',
    'common.inactive': 'អសកម្ម',
    'common.yes': 'បាទ/ចាស',
    'common.no': 'ទេ',
    'common.loading': 'កំពុងផ្ទុក…',
    'common.noData': 'មិនទាន់មានទិន្នន័យ',
    'common.view': 'មើល',
    'common.back': 'ត្រឡប់ក្រោយ',
    'common.close': 'បិទ',
    'common.confirm': 'បញ្ជាក់',
    'common.note': 'កំណត់ចំណាំ',
    'common.createdBy': 'បង្កើតដោយ',
    'common.reportNo': 'លេខរបាយការណ៍',
    'common.items': 'មុខទំនិញ',
    'common.saved': 'បានរក្សាទុក',
    'common.deleted': 'បានលុប',
    'common.page': 'ទំព័រ',
    'common.of': 'នៃ',
    'common.prev': 'មុន',
    'common.next': 'បន្ទាប់',

    'qty.purchased': 'ទិញ',
    'qty.fromPurchase': 'ថែមពីការទិញ',
    'qty.external': 'ឥតគិតថ្លៃខាងក្រៅ',
    'qty.totalFree': 'ឥតគិតថ្លៃសរុប',
    'qty.total': 'សរុបទាំងអស់',

    'auth.title': 'ចូលប្រព័ន្ធ',
    'auth.subtitle': 'ប្រព័ន្ធរបាយការណ៍ផលិតផលពហុសាខា',
    'auth.login': 'អ៊ីមែល ឬឈ្មោះអ្នកប្រើ',
    'auth.password': 'ពាក្យសម្ងាត់',
    'auth.remember': 'រក្សាការចូលប្រព័ន្ធ',
    'auth.submit': 'ចូលប្រព័ន្ធ',
    'auth.logout': 'ចាកចេញ',

    'dash.title': 'ផ្ទាំងគ្រប់គ្រង',
    'dash.totalBranches': 'សាខាសរុប',
    'dash.totalReports': 'របាយការណ៍សរុប',
    'dash.purchasedQty': 'បរិមាណទិញ',
    'dash.freeQty': 'បរិមាណឥតគិតថ្លៃ',
    'dash.pending': 'របាយការណ៍រង់ចាំ',
    'dash.approved': 'របាយការណ៍បានអនុម័ត',
    'dash.missing': 'របាយការណ៍ខ្វះ',
    'dash.missingHint': 'ចំនួនថ្ងៃ-សាខា ដែលគ្មានរបាយការណ៍',
    'dash.dailyTrend': 'និន្នាការរបាយការណ៍ប្រចាំថ្ងៃ',
    'dash.monthly': 'ទិញ ធៀបនឹង ឥតគិតថ្លៃ ប្រចាំខែ',
    'dash.branchComparison': 'ការប្រៀបធៀបសាខា',
    'dash.brandDistribution': 'ការបែងចែកតាមម៉ាក',
    'dash.productStats': 'ផលិតផលកំពូល',
    'dash.officialNote': 'បរិមាណរាប់តែរបាយការណ៍ដែលបានអនុម័ត។',

    'report.new': 'របាយការណ៍ថ្មី',
    'report.edit': 'កែប្រែរបាយការណ៍',
    'report.lines': 'ផលិតផល',
    'report.addLine': 'បន្ថែមផលិតផល',
    'report.pickProduct': 'ស្វែងរកផលិតផលតាមឈ្មោះ ឬកូដ',
    'report.saveDraft': 'រក្សាទុកជាព្រាង',
    'report.submit': 'ដាក់ស្នើសុំអនុម័ត',
    'report.submitNow': 'ដាក់ស្នើរបាយការណ៍',
    'report.approve': 'អនុម័ត',
    'report.reject': 'បដិសេធ',
    'report.startReview': 'ចាប់ផ្តើមពិនិត្យ',
    'report.requestCorrection': 'ស្នើឱ្យកែតម្រូវ',
    'report.reason': 'មូលហេតុ',
    'report.comment': 'មតិយោបល់ (ស្រេចចិត្ត)',
    'report.history': 'ប្រវត្តិអនុម័ត',
    'report.attachments': 'ឯកសារភ្ជាប់',
    'report.upload': 'ផ្ទុកឯកសារ',
    'report.version': 'កំណែ',
    'report.rejected': 'បានបញ្ជូនត្រឡប់មកវិញដើម្បីកែតម្រូវ',
    'report.created': 'បានរក្សាទុករបាយការណ៍',
    'report.submitted': 'បានដាក់ស្នើរបាយការណ៍',
    'report.shortcuts': 'គន្លឹះ៖ ចុច Enter នៅបរិមាណ ដើម្បីបន្ថែមជួរថ្មី។ Ctrl+S ដើម្បីរក្សាទុក។',

    'daily.title': 'របាយការណ៍ប្រចាំថ្ងៃ',
    'monthly.title': 'របាយការណ៍ប្រចាំខែ',
    'summary.statusBoard': 'ស្ថានភាពរបាយការណ៍តាមសាខា',
    'summary.missingDays': 'ថ្ងៃខ្វះរបាយការណ៍',
    'summary.reportedDays': 'ថ្ងៃបានរាយការណ៍',
    'summary.pendingQty': 'បរិមាណរង់ចាំ (មិនផ្លូវការ)',
    'summary.noApproved': 'គ្មានទិន្នន័យបានអនុម័ត',
    'summary.grandTotal': 'សរុបរួម',

    'approvals.title': 'មជ្ឈមណ្ឌលអនុម័ត',
    'approvals.empty': 'មិនមានរបាយការណ៍រង់ចាំពិនិត្យទេ។ 🎉',
    'history.title': 'ប្រវត្តិរបាយការណ៍',
    'purchased.title': 'របាយការណ៍ផលិតផលទិញ',
    'free.title': 'របាយការណ៍ផលិតផលឥតគិតថ្លៃ',
    'audit.title': 'កំណត់ហេតុសវនកម្ម',
    'settings.title': 'ការកំណត់ប្រព័ន្ធ',
    'telegram.title': 'ការកំណត់តេឡេក្រាម',
    'users.title': 'គ្រប់គ្រងអ្នកប្រើប្រាស់',
    'branches.title': 'គ្រប់គ្រងសាខា',
    'brands.title': 'គ្រប់គ្រងម៉ាក',
    'products.title': 'គ្រប់គ្រងផលិតផល',

    'theme.light': 'ភ្លឺ',
    'theme.dark': 'ងងឹត',
    'theme.system': 'តាមប្រព័ន្ធ',
};

const dictionaries: Record<Locale, Partial<Record<TKey, string>>> = { en, km };

interface I18n {
    locale: Locale;
    setLocale: (l: Locale) => void;
    t: (key: TKey) => string;
    /** Pick the Khmer name of a record when available and the UI is in Khmer. */
    name: (r: { name: string; name_km?: string | null } | null | undefined) => string;
}

const I18nContext = createContext<I18n | null>(null);

function initial(): Locale {
    try {
        return localStorage.getItem('locale') === 'km' ? 'km' : 'en';
    } catch {
        return 'en';
    }
}

export function I18nProvider({ children }: { children: ReactNode }) {
    const [locale, setLocaleState] = useState<Locale>(initial);

    useEffect(() => {
        document.documentElement.lang = locale;
    }, [locale]);

    const setLocale = useCallback((l: Locale) => {
        setLocaleState(l);
        try {
            localStorage.setItem('locale', l);
        } catch {
            /* storage unavailable */
        }
    }, []);

    const t = useCallback((key: TKey) => dictionaries[locale][key] ?? en[key] ?? key, [locale]);
    const name = useCallback(
        (r: { name: string; name_km?: string | null } | null | undefined) => (r ? (locale === 'km' && r.name_km) || r.name : ''),
        [locale],
    );

    return <I18nContext.Provider value={{ locale, setLocale, t, name }}>{children}</I18nContext.Provider>;
}

export function useI18n() {
    const ctx = useContext(I18nContext);
    if (!ctx) throw new Error('useI18n outside provider');
    return ctx;
}

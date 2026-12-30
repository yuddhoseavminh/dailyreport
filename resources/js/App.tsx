import { Loader2 } from 'lucide-react';
import { lazy, Suspense, type ReactNode } from 'react';
import { Navigate, Route, Routes, useLocation } from 'react-router-dom';
import { AppLayout } from './components/layout/AppLayout';
import { EmptyState } from './components/ui/misc';
import { useAuth } from './lib/auth';
import LoginPage from './pages/LoginPage';

const SalesReportsPage = lazy(() => import('./pages/reports/SalesReportsPage'));
const DashboardPage = lazy(() => import('./pages/DashboardPage'));
const ReportFormPage = lazy(() => import('./pages/reports/ReportFormPage'));
const ReportDetailPage = lazy(() => import('./pages/reports/ReportDetailPage'));
const ReportHistoryPage = lazy(() => import('./pages/reports/ReportHistoryPage'));
const ApprovalCenterPage = lazy(() => import('./pages/reports/ApprovalCenterPage'));
const ProductLinesPage = lazy(() => import('./pages/reports/ProductLinesPage'));
const DailyReportsPage = lazy(() => import('./pages/summaries/DailyReportsPage'));
const MonthlyReportsPage = lazy(() => import('./pages/summaries/MonthlyReportsPage'));
const BranchesPage = lazy(() => import('./pages/admin/BranchesPage'));
const BrandsPage = lazy(() => import('./pages/admin/BrandsPage'));
const ProductsPage = lazy(() => import('./pages/admin/ProductsPage'));
const UsersPage = lazy(() => import('./pages/admin/UsersPage'));
const TelegramPage = lazy(() => import('./pages/admin/TelegramPage'));
const AuditLogsPage = lazy(() => import('./pages/admin/AuditLogsPage'));
const SettingsPage = lazy(() => import('./pages/admin/SettingsPage'));

function Spinner() {
    return (
        <div className="flex min-h-[50vh] items-center justify-center text-muted">
            <Loader2 className="size-6 animate-spin" />
        </div>
    );
}

/** Route guard: hides pages the user has no permission for. The API enforces the same rules. */
function Guard({ perms, children }: { perms: string[]; children: ReactNode }) {
    const { can } = useAuth();
    if (!can(...perms)) return <EmptyState title="Access denied" description="You do not have permission to open this page." />;
    return <>{children}</>;
}

export function App() {
    const { user, loading } = useAuth();
    const location = useLocation();

    if (loading) {
        return (
            <div className="flex min-h-dvh items-center justify-center text-muted">
                <Loader2 className="size-6 animate-spin" />
            </div>
        );
    }

    if (!user) {
        return (
            <Routes>
                <Route path="/login" element={<LoginPage />} />
                <Route path="*" element={<Navigate to="/login" replace state={{ from: location.pathname }} />} />
            </Routes>
        );
    }

    const g = (perms: string[], el: ReactNode) => <Guard perms={perms}>{el}</Guard>;

    return (
        <Suspense fallback={<Spinner />}>
            <Routes>
                <Route path="/login" element={<Navigate to={(location.state as { from?: string })?.from ?? '/'} replace />} />
                <Route element={<AppLayout />}>
                    <Route index element={g(['dashboard.view'], <DashboardPage />)} />
                    <Route path="sales-reports" element={g(['reports.view'], <SalesReportsPage />)} />
                    <Route path="reports" element={g(['reports.view'], <ReportHistoryPage />)} />
                    <Route path="reports/new" element={g(['reports.create'], <ReportFormPage />)} />
                    <Route path="reports/:id" element={g(['reports.view'], <ReportDetailPage />)} />
                    <Route path="reports/:id/edit" element={g(['reports.create'], <ReportFormPage />)} />
                    <Route path="approvals" element={g(['reports.review'], <ApprovalCenterPage />)} />
                    <Route path="purchased" element={g(['reports.view'], <ProductLinesPage type="PURCHASED" />)} />
                    <Route path="free" element={g(['reports.view'], <ProductLinesPage type="FREE" />)} />
                    <Route path="daily" element={g(['reports.view'], <DailyReportsPage />)} />
                    <Route path="monthly" element={g(['reports.view'], <MonthlyReportsPage />)} />
                    <Route path="branches" element={g(['branches.manage'], <BranchesPage />)} />
                    <Route path="brands" element={g(['brands.manage'], <BrandsPage />)} />
                    <Route path="products" element={g(['products.manage'], <ProductsPage />)} />
                    <Route path="users" element={g(['users.manage'], <UsersPage />)} />
                    <Route path="telegram" element={g(['telegram.manage'], <TelegramPage />)} />
                    <Route path="audit-logs" element={g(['audit.view'], <AuditLogsPage />)} />
                    <Route path="settings" element={g(['settings.manage'], <SettingsPage />)} />
                    <Route path="*" element={<EmptyState title="Page not found" />} />
                </Route>
            </Routes>
        </Suspense>
    );
}

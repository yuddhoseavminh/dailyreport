import { useQuery } from '@tanstack/react-query';
import type { ReactNode } from 'react';
import { Link } from 'react-router-dom';
import { Legend, SERIES, StackedBars, TrendArea } from '@/components/charts';
import { BrandSelect, BranchSelect } from '@/components/shared';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Input } from '@/components/ui/form';
import { EmptyState, FilterBar, PageHeader, Skeleton } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { api, clean } from '@/lib/api';
import { useFilters } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import { cn, fmt, fmtDate, localDate, today } from '@/lib/utils';

interface DashboardData {
    filters: { from: string; to: string };
    kpis: Record<string, number | null>;
    charts: {
        daily_trend: { date: string; purchased: number; free: number; reports: number }[];
        monthly_purchased_vs_free: { month: string; purchased: number; free_from_purchase: number; free_external: number }[];
        branch_comparison: { branch: string; purchased: number; free: number; missing_days: number }[];
        brand_distribution: { brand: string; total: number; purchased: number; free: number }[];
        product_stats: { product: string; brand: string; purchased: number; free: number; total: number }[];
    };
}

function Kpi({ label, value, hint, to, dot, tone }: { label: string; value: ReactNode; hint?: ReactNode; to?: string; dot?: string; tone?: string }) {
    const body = (
        <Card className={cn('h-full px-5 py-4 transition-colors', to && 'hover:border-line-strong')}>
            <div className="flex items-center gap-2 text-[13px] text-muted">
                {dot && <span className="size-2 rounded-full" style={{ background: dot }} />}
                {label}
            </div>
            <div className={cn('tabular mt-1.5 text-[28px] leading-none font-semibold tracking-tight', tone)}>{value}</div>
            {hint && <div className="mt-2 truncate text-xs text-muted">{hint}</div>}
        </Card>
    );
    return to ? <Link to={to}>{body}</Link> : body;
}

/** Report status as one proportion bar: approved / pending / rejected / draft, plus missing branch-days. */
function StatusCard({ k }: { k: Record<string, number | null> }) {
    const { t } = useI18n();
    const parts = [
        { key: 'approved_reports', label: t('status.APPROVED'), cls: 'bg-success', to: '/reports?status=APPROVED' },
        { key: 'pending_reports', label: t('status.PENDING'), cls: 'bg-warning', to: '/approvals' },
        { key: 'rejected_reports', label: t('status.REJECTED'), cls: 'bg-danger', to: '/reports' },
        { key: 'draft_reports', label: t('status.DRAFT'), cls: 'bg-line-strong', to: '/reports' },
    ];
    const total = parts.reduce((s, p) => s + (k[p.key] ?? 0), 0) || 1;
    return (
        <Card className="px-5 py-4">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <span className="text-[13px] font-medium">{t('summary.statusBoard')}</span>
                <Link to="/daily" className={cn('text-[13px]', k.missing_reports ? 'text-danger' : 'text-muted')}>
                    {t('dash.missing')}: <span className="tabular font-semibold">{fmt(k.missing_reports)}</span>
                    {k.missing_today !== null && <span className="text-muted"> · {k.missing_today} today</span>}
                </Link>
            </div>
            <div className="mt-3 flex h-2 gap-0.5 overflow-hidden rounded-full bg-neutral-soft">
                {parts.map((p) => (k[p.key] ? <div key={p.key} className={p.cls} style={{ width: `${((k[p.key] ?? 0) / total) * 100}%` }} /> : null))}
            </div>
            <div className="mt-3 grid grid-cols-2 gap-x-6 gap-y-1 sm:flex sm:flex-wrap">
                {parts.map((p) => (
                    <Link key={p.key} to={p.to} className="flex items-center gap-2 text-[13px] hover:underline">
                        <span className={cn('size-2 rounded-full', p.cls)} />
                        <span className="text-muted">{p.label}</span>
                        <span className="tabular font-semibold">{fmt(k[p.key])}</span>
                    </Link>
                ))}
            </div>
        </Card>
    );
}

const monthLabel = (m: string) => new Date(`${m}-01T00:00:00`).toLocaleDateString('en-GB', { month: 'short', year: '2-digit' });
const dayTick = (d: string) => d.slice(8, 10) + '/' + d.slice(5, 7);

export default function DashboardPage() {
    const { t } = useI18n();
    const firstOfMonth = localDate(new Date(new Date().getFullYear(), new Date().getMonth(), 1));
    const { filters, set } = useFilters({ from: firstOfMonth, to: today(), branch_id: '', brand_id: '' });

    const { data, isLoading } = useQuery({
        queryKey: ['dashboard', filters],
        queryFn: async () => (await api.get<DashboardData>('/dashboard', { params: clean(filters) })).data,
    });

    const k = data?.kpis;
    const series = [
        { key: 'purchased', label: t('qty.purchased'), color: SERIES.purchased },
        { key: 'free', label: t('qty.totalFree'), color: SERIES.free },
    ];
    const legend = <Legend items={series.map((s) => ({ label: s.label, color: s.color }))} />;

    return (
        <>
            <PageHeader title={t('dash.title')} />
            <FilterBar>
                <Input type="date" value={filters.from} max={filters.to} onChange={(e) => set('from', e.target.value)} aria-label={t('common.from')} />
                <Input type="date" value={filters.to} min={filters.from} max={today()} onChange={(e) => set('to', e.target.value)} aria-label={t('common.to')} />
                <BranchSelect value={filters.branch_id} onChange={(v) => set('branch_id', v)} />
                <BrandSelect value={filters.brand_id} onChange={(v) => set('brand_id', v)} />
            </FilterBar>

            {isLoading || !k ? (
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {Array.from({ length: 4 }).map((_, i) => (
                        <Skeleton key={i} className="h-[108px] rounded-[14px]" />
                    ))}
                </div>
            ) : (
                <>
                    <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                        <Kpi label={t('dash.purchasedQty')} value={fmt(k.purchased_qty)} dot={SERIES.purchased} to="/purchased" hint={t('dash.officialNote')} />
                        <Kpi
                            label={t('dash.freeQty')}
                            value={fmt(k.free_qty)}
                            dot={SERIES.free}
                            to="/free"
                            hint={`${fmt(k.free_from_purchase_qty)} ${t('qty.fromPurchase')} · ${fmt(k.free_external_qty)} ${t('qty.external')}`}
                        />
                        <Kpi label={t('dash.totalReports')} value={fmt(k.total_reports)} to="/reports" hint={`${fmt(k.approved_reports)} ${t('status.APPROVED').toLowerCase()}`} />
                        <Kpi label={t('dash.totalBranches')} value={fmt(k.total_branches)} hint={k.missing_today ? `${k.missing_today} ${t('status.MISSING').toLowerCase()} today` : undefined} to="/daily" />
                    </div>
                    <div className="mt-3">
                        <StatusCard k={k} />
                    </div>
                </>
            )}

            <div className="mt-3 grid gap-3 xl:grid-cols-3">
                <Card className="xl:col-span-2">
                    <CardHeader title={t('dash.dailyTrend')} actions={legend} />
                    <CardBody className="pt-0">
                        {data ? (
                            <TrendArea
                                data={data.charts.daily_trend}
                                xKey="date"
                                series={series}
                                extra={[{ label: 'Reports', key: 'reports' }]}
                                labelFormat={fmtDate}
                                tickFormat={dayTick}
                            />
                        ) : (
                            <Skeleton className="h-[260px]" />
                        )}
                    </CardBody>
                </Card>
                <Card>
                    <CardHeader title={t('dash.monthly')} actions={legend} />
                    <CardBody className="pt-0">
                        {data ? (
                            <StackedBars
                                data={data.charts.monthly_purchased_vs_free.map((m) => ({ ...m, free: m.free_from_purchase + m.free_external }))}
                                xKey="month"
                                series={series}
                                extra={[
                                    { label: t('qty.fromPurchase'), key: 'free_from_purchase' },
                                    { label: t('qty.external'), key: 'free_external' },
                                ]}
                                labelFormat={monthLabel}
                                tickFormat={monthLabel}
                            />
                        ) : (
                            <Skeleton className="h-[260px]" />
                        )}
                    </CardBody>
                </Card>
            </div>

            <div className="mt-3 grid gap-3 xl:grid-cols-2">
                <Card>
                    <CardHeader title={t('dash.branchComparison')} actions={legend} />
                    <CardBody className="pt-0">
                        {data && data.charts.branch_comparison.length ? (
                            <StackedBars
                                data={data.charts.branch_comparison}
                                xKey="branch"
                                series={series}
                                extra={[{ label: t('summary.missingDays'), key: 'missing_days' }]}
                                horizontal
                                height={Math.max(180, data.charts.branch_comparison.length * 44)}
                            />
                        ) : data ? (
                            <EmptyState title={t('common.noData')} />
                        ) : (
                            <Skeleton className="h-[220px]" />
                        )}
                    </CardBody>
                </Card>
                <Card>
                    <CardHeader title={t('dash.brandDistribution')} actions={legend} />
                    <CardBody className="pt-0">
                        {data && data.charts.brand_distribution.length ? (
                            <StackedBars
                                data={data.charts.brand_distribution}
                                xKey="brand"
                                series={series}
                                horizontal
                                height={Math.max(180, data.charts.brand_distribution.length * 40)}
                            />
                        ) : data ? (
                            <EmptyState title={t('common.noData')} />
                        ) : (
                            <Skeleton className="h-[220px]" />
                        )}
                    </CardBody>
                </Card>
            </div>

            <Card className="mt-3">
                <CardHeader title={t('dash.productStats')} divider />
                <div>
                    {data && data.charts.product_stats.length ? (
                        <Table>
                            <thead>
                                <tr>
                                    <Th>#</Th>
                                    <Th>{t('common.product')}</Th>
                                    <Th>{t('common.brand')}</Th>
                                    <Th className="text-right">{t('qty.purchased')}</Th>
                                    <Th className="text-right">{t('qty.totalFree')}</Th>
                                    <Th className="w-1/4">{t('common.total')}</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.charts.product_stats.map((p, i) => {
                                    const max = data.charts.product_stats[0].total || 1;
                                    return (
                                        <Tr key={i}>
                                            <Td className="text-muted tabular">{i + 1}</Td>
                                            <Td className="font-medium">{p.product}</Td>
                                            <Td className="text-muted">{p.brand}</Td>
                                            <Td className="text-right tabular">{fmt(p.purchased)}</Td>
                                            <Td className="text-right tabular">{fmt(p.free)}</Td>
                                            <Td>
                                                <div className="flex items-center gap-2">
                                                    <div className="flex h-2 flex-1 gap-[2px] overflow-hidden rounded-full bg-neutral-soft">
                                                        <div style={{ width: `${(p.purchased / max) * 100}%`, background: SERIES.purchased }} />
                                                        <div style={{ width: `${(p.free / max) * 100}%`, background: SERIES.free }} />
                                                    </div>
                                                    <span className="w-14 text-right text-xs font-medium tabular">{fmt(p.total)}</span>
                                                </div>
                                            </Td>
                                        </Tr>
                                    );
                                })}
                            </tbody>
                        </Table>
                    ) : data ? (
                        <EmptyState title={t('common.noData')} />
                    ) : (
                        <Skeleton className="m-5 h-40" />
                    )}
                </div>
            </Card>
        </>
    );
}

import { AlertTriangle } from 'lucide-react';
import { Fragment } from 'react';
import { StatusBadge } from '@/components/ui/badge';
import { Card, CardHeader } from '@/components/ui/card';
import { EmptyState, Skeleton, Stat, StatStrip } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { useI18n } from '@/lib/i18n';
import type { Summary, SummaryBranch, Totals } from '@/lib/types';
import { cn, fmt } from '@/lib/utils';

function TotalCells({ t, className }: { t: Totals; className?: string }) {
    return (
        <>
            <Td className={cn('text-right tabular', className)}>{fmt(t.purchased)}</Td>
            <Td className={cn('text-right tabular', className)}>{fmt(t.free_from_purchase)}</Td>
            <Td className={cn('text-right tabular', className)}>{fmt(t.free_external)}</Td>
            <Td className={cn('text-right tabular', className)}>{fmt(t.total_free)}</Td>
            <Td className={cn('text-right font-semibold tabular', className)}>{fmt(t.total)}</Td>
        </>
    );
}

/** One small card per branch: status, report counts, and (monthly) reporting coverage. */
function BranchCard({ b, monthly }: { b: SummaryBranch; monthly: boolean }) {
    const { t, name } = useI18n();
    const c = b.report_counts;
    const pct = b.expected_days ? ((b.reported_days ?? 0) / b.expected_days) * 100 : 0;
    const counts = [
        [t('status.APPROVED'), c.approved],
        [t('status.PENDING'), c.pending],
        [t('status.REJECTED'), c.rejected],
        [t('status.DRAFT'), c.draft],
    ].filter(([, n]) => n);

    return (
        <Card className={cn('px-4 py-3.5', b.status === 'MISSING' && 'border-danger/40')}>
            <div className="flex items-center justify-between gap-2">
                <span className="truncate text-sm font-medium">{name({ name: b.branch_name, name_km: b.branch_name_km })}</span>
                <StatusBadge status={b.status} />
            </div>
            <div className="mt-2 flex items-baseline justify-between gap-2">
                <span>
                    <span className="tabular text-xl font-semibold">{fmt(b.totals.total)}</span>
                    <span className="ml-1.5 text-xs text-muted">{t('status.APPROVED').toLowerCase()}</span>
                </span>
                <span className="truncate text-xs text-muted">{counts.length ? counts.map(([l, n]) => `${n} ${String(l).toLowerCase()}`).join(' · ') : t('status.MISSING')}</span>
            </div>
            {b.pending_quantity > 0 && (
                <div className="mt-1 text-xs text-warning">
                    +{fmt(b.pending_quantity)} {t('summary.pendingQty').toLowerCase()}
                </div>
            )}
            {monthly && (
                <div className="mt-3" title={b.missing_days?.length ? `${t('summary.missingDays')}: ${b.missing_days.map((d) => d.slice(8)).join(', ')}` : undefined}>
                    <div className="flex justify-between text-xs text-muted">
                        <span>{t('summary.reportedDays')}</span>
                        <span className={cn('tabular', b.missing_days?.length && 'text-danger')}>
                            {b.reported_days} / {b.expected_days}
                        </span>
                    </div>
                    <div className="mt-1 h-1.5 overflow-hidden rounded-full bg-neutral-soft">
                        <div className={cn('h-full rounded-full', pct === 100 ? 'bg-success' : pct >= 80 ? 'bg-warning' : 'bg-danger')} style={{ width: `${pct}%` }} />
                    </div>
                </div>
            )}
        </Card>
    );
}

/** Branch → Brand → Product table with branch subtotals and grand total. */
function DetailTable({ summary }: { summary: Summary }) {
    const { t, name } = useI18n();
    let no = 0;
    return (
        <Table>
            <thead>
                <tr>
                    <Th className="w-12">No.</Th>
                    <Th>{t('common.brand')}</Th>
                    <Th>{t('common.product')}</Th>
                    <Th className="text-right">{t('qty.purchased')}</Th>
                    <Th className="text-right">{t('qty.fromPurchase')}</Th>
                    <Th className="text-right">{t('qty.external')}</Th>
                    <Th className="text-right">{t('qty.totalFree')}</Th>
                    <Th className="text-right">{t('qty.total')}</Th>
                </tr>
            </thead>
            <tbody>
                {summary.branches.map((b) => (
                    <Fragment key={b.branch_id}>
                        <tr className="bg-surface-2">
                            <td colSpan={8} className="border-b border-line px-5 py-2">
                                <span className="flex items-center gap-2 text-[13px] font-semibold">
                                    {name({ name: b.branch_name, name_km: b.branch_name_km })} <StatusBadge status={b.status} />
                                </span>
                            </td>
                        </tr>
                        {b.rows.length === 0 ? (
                            <tr>
                                <Td colSpan={8} className="text-[13px] text-muted">
                                    <span className="inline-flex items-center gap-1.5">
                                        <AlertTriangle className="size-3.5 text-warning" /> {t('summary.noApproved')}
                                    </span>
                                </Td>
                            </tr>
                        ) : (
                            b.rows.map((r, i) => (
                                <Tr key={r.product_id}>
                                    <Td className="text-muted tabular">{++no}</Td>
                                    <Td className={cn(i > 0 && b.rows[i - 1].brand_id === r.brand_id && 'text-transparent')}>{r.brand_name}</Td>
                                    <Td>
                                        {r.product_name} <span className="ml-1 text-xs text-muted">{r.product_code}</span>
                                    </Td>
                                    <TotalCells t={r} />
                                </Tr>
                            ))
                        )}
                        {b.rows.length > 0 && (
                            <tr className="font-medium">
                                <Td colSpan={3} className="text-right text-[13px] text-muted">
                                    {t('common.total')}
                                </Td>
                                <TotalCells t={b.totals} />
                            </tr>
                        )}
                    </Fragment>
                ))}
                <tr className="bg-primary-soft font-semibold">
                    <Td colSpan={3} className="border-b-0 text-right text-primary">
                        {t('summary.grandTotal')}
                    </Td>
                    <TotalCells t={summary.totals} className="border-b-0 text-primary" />
                </tr>
            </tbody>
        </Table>
    );
}

export function SummaryView({ summary, loading }: { summary?: Summary; loading: boolean }) {
    const { t } = useI18n();
    if (loading || !summary) return <Skeleton className="h-96" />;
    if (!summary.branches.length) return <EmptyState title={t('common.noData')} />;
    const s = summary.status_summary;
    const monthly = summary.type !== 'DAILY';

    return (
        <div className="space-y-3">
            <StatStrip>
                <Stat label={t('qty.purchased')} value={fmt(summary.totals.purchased)} />
                <Stat label={t('qty.fromPurchase')} value={fmt(summary.totals.free_from_purchase)} />
                <Stat label={t('qty.external')} value={fmt(summary.totals.free_external)} />
                <Stat label={t('qty.total')} value={fmt(summary.totals.total)} tone="primary" />
            </StatStrip>

            {s.missing_branches.length > 0 && (
                <div className="flex items-center gap-2 rounded-xl bg-danger-soft px-4 py-2.5 text-[13px] text-danger">
                    <AlertTriangle className="size-4 shrink-0" />
                    <span>
                        <span className="font-semibold">{t('status.MISSING')}:</span> {s.missing_branches.join(', ')}
                    </span>
                </div>
            )}

            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                {summary.branches.map((b) => (
                    <BranchCard key={b.branch_id} b={b} monthly={monthly} />
                ))}
            </div>

            <Card>
                <CardHeader title={`${t('common.branch')} → ${t('common.brand')} → ${t('common.product')}`} description={t('dash.officialNote')} divider />
                <DetailTable summary={summary} />
            </Card>
        </div>
    );
}

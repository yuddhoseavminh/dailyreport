import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Plus } from 'lucide-react';
import { Link, useNavigate } from 'react-router-dom';
import { BranchSelect } from '@/components/shared';
import { StatusBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/form';
import { EmptyState, FilterBar, PageHeader, Pagination, Skeleton } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { api, clean } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useFilters } from '@/lib/hooks';
import { useI18n, type TKey } from '@/lib/i18n';
import type { Paginated, Report } from '@/lib/types';
import { fmt, fmtDate, fmtDateTime } from '@/lib/utils';

const STATUSES = ['DRAFT', 'SUBMITTED', 'UNDER_REVIEW', 'RESUBMITTED', 'APPROVED', 'REJECTED'];

export function ReportsTable({ params, page, onPage, empty }: { params: Record<string, unknown>; page: number; onPage: (p: number) => void; empty?: string }) {
    const { t, name } = useI18n();
    const navigate = useNavigate();
    const { data, isLoading } = useQuery({
        queryKey: ['reports', params, page],
        queryFn: async () => (await api.get<Paginated<Report>>('/reports', { params: { ...clean(params), page } })).data,
        placeholderData: keepPreviousData,
    });

    if (isLoading) return <Skeleton className="m-5 h-64" />;
    if (!data?.data.length) return <EmptyState title={empty ?? t('common.noData')} />;

    return (
        <>
            <Table>
                <thead>
                    <tr>
                        <Th>{t('common.reportNo')}</Th>
                        <Th>{t('common.date')}</Th>
                        <Th>{t('common.branch')}</Th>
                        <Th>{t('common.status')}</Th>
                        <Th className="text-right">{t('common.items')}</Th>
                        <Th className="text-right">{t('qty.purchased')}</Th>
                        <Th className="text-right">{t('type.FREE')}</Th>
                        <Th className="text-right">{t('report.salesRevenue')}</Th>
                        <Th>{t('common.createdBy')}</Th>
                        <Th>{t('status.SUBMITTED')}</Th>
                    </tr>
                </thead>
                <tbody>
                    {data.data.map((r) => (
                        <Tr key={r.id} className="cursor-pointer" onClick={() => navigate(`/reports/${r.id}`)}>
                            <Td>
                                <Link to={`/reports/${r.id}`} className="font-medium text-primary hover:underline" onClick={(e) => e.stopPropagation()}>
                                    {r.report_number}
                                </Link>
                                {r.version > 1 && <span className="ml-1.5 text-xs text-muted">v{r.version}</span>}
                            </Td>
                            <Td className="whitespace-nowrap">{fmtDate(r.report_date)}</Td>
                            <Td>{name(r.branch)}</Td>
                            <Td>
                                <StatusBadge status={r.status} />
                            </Td>
                            <Td className="text-right tabular">{r.items_count}</Td>
                            <Td className="text-right tabular">{fmt(r.purchased_qty)}</Td>
                            <Td className="text-right tabular">{fmt(r.free_qty)}</Td>
                            <Td className="whitespace-nowrap text-right tabular">{r.sales_revenue === null ? '–' : `${fmt(r.sales_revenue)} ${r.revenue_currency}`}</Td>
                            <Td className="text-muted">{r.creator?.name}</Td>
                            <Td className="whitespace-nowrap text-muted">{fmtDateTime(r.submitted_at)}</Td>
                        </Tr>
                    ))}
                </tbody>
            </Table>
            <Pagination page={data.meta!.current_page} lastPage={data.meta!.last_page} total={data.meta!.total} onPage={onPage} />
        </>
    );
}

export default function ReportHistoryPage() {
    const { t } = useI18n();
    const { can } = useAuth();
    const { filters, set, page, setPage } = useFilters({ status: '', branch_id: '', from: '', to: '', search: '', mine: '' });

    return (
        <>
            <PageHeader
                title={t('history.title')}
                actions={
                    can('reports.create') && (
                        <Button asChild>
                            <Link to="/reports/new">
                                <Plus /> {t('report.new')}
                            </Link>
                        </Button>
                    )
                }
            />
            <FilterBar>
                <Input placeholder={t('common.search')} value={filters.search} onChange={(e) => set('search', e.target.value)} className="sm:w-56" />
                <Select value={filters.status} onChange={(e) => set('status', e.target.value)} aria-label={t('common.status')}>
                    <option value="">{t('common.allStatuses')}</option>
                    {STATUSES.map((s) => (
                        <option key={s} value={s}>
                            {t(`status.${s}` as TKey)}
                        </option>
                    ))}
                </Select>
                <BranchSelect value={filters.branch_id} onChange={(v) => set('branch_id', v)} />
                <Input type="date" value={filters.from} onChange={(e) => set('from', e.target.value)} aria-label={t('common.from')} />
                <Input type="date" value={filters.to} onChange={(e) => set('to', e.target.value)} aria-label={t('common.to')} />
                {can('reports.create') && (
                    <Select value={filters.mine} onChange={(e) => set('mine', e.target.value)} aria-label="Owner">
                        <option value="">Everyone</option>
                        <option value="1">Mine</option>
                    </Select>
                )}
            </FilterBar>
            <Card>
                <ReportsTable params={filters} page={page} onPage={setPage} />
            </Card>
        </>
    );
}

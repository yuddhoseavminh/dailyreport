import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { Link } from 'react-router-dom';
import { BrandSelect, BranchSelect, ExportButtons } from '@/components/shared';
import { StatusBadge, TypeBadge } from '@/components/ui/badge';
import { Card, CardBody } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/form';
import { EmptyState, FilterBar, PageHeader, Pagination, Skeleton, Stat } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { api, clean } from '@/lib/api';
import { useFilters } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import type { ProductType } from '@/lib/types';
import { fmt, fmtDate, localDate, today } from '@/lib/utils';

interface Line {
    id: number;
    report_id: number;
    report_number: string;
    report_date: string;
    report_status: string;
    branch_name: string;
    brand_name: string | null;
    product_code: string;
    product_name: string;
    product_type: string;
    free_source: string | null;
    quantity: number;
    unit_name: string;
    purchase_price: number | null;
    remark: string | null;
}

interface Response {
    data: Line[];
    meta: { current_page: number; last_page: number; total: number };
    totals: { quantity: number; lines: number; free_from_purchase: number; free_external: number; amount: number };
}

/** Purchased Products Report and Free Products Report — line-level views over submitted reports. */
export default function ProductLinesPage({ type }: { type: ProductType }) {
    const { t } = useI18n();
    const firstOfMonth = localDate(new Date(new Date().getFullYear(), new Date().getMonth(), 1));
    const { filters, set, page, setPage } = useFilters({
        product_type: type,
        from: firstOfMonth,
        to: today(),
        branch_id: '',
        brand_id: '',
        free_source: '',
        status: 'APPROVED',
        search: '',
    });
    const params = { ...filters, product_type: type };

    const { data, isLoading } = useQuery({
        queryKey: ['report-items', params, page],
        queryFn: async () => (await api.get<Response>('/report-items', { params: { ...clean(params), page } })).data,
        placeholderData: keepPreviousData,
    });

    return (
        <>
            <PageHeader
                title={t(type === 'PURCHASED' ? 'purchased.title' : 'free.title')}
                actions={<ExportButtons url="/report-items/export" params={clean(params)} formats={['xlsx']} />}
            />
            <FilterBar>
                <Input placeholder={t('common.search')} value={filters.search} onChange={(e) => set('search', e.target.value)} className="sm:w-52" />
                <Input type="date" value={filters.from} onChange={(e) => set('from', e.target.value)} aria-label={t('common.from')} />
                <Input type="date" value={filters.to} onChange={(e) => set('to', e.target.value)} aria-label={t('common.to')} />
                <BranchSelect value={filters.branch_id} onChange={(v) => set('branch_id', v)} />
                <BrandSelect value={filters.brand_id} onChange={(v) => set('brand_id', v)} />
                {type === 'FREE' && (
                    <Select value={filters.free_source} onChange={(e) => set('free_source', e.target.value)} aria-label={t('common.source')}>
                        <option value="">{t('common.source')}: —</option>
                        <option value="FROM_PURCHASE">{t('source.FROM_PURCHASE')}</option>
                        <option value="EXTERNAL">{t('source.EXTERNAL')}</option>
                    </Select>
                )}
                <Select value={filters.status} onChange={(e) => set('status', e.target.value)} aria-label={t('common.status')}>
                    <option value="APPROVED">{t('status.APPROVED')}</option>
                    <option value="SUBMITTED,UNDER_REVIEW,RESUBMITTED">{t('status.PENDING')}</option>
                    <option value="REJECTED">{t('status.REJECTED')}</option>
                    <option value="">{t('common.allStatuses')}</option>
                </Select>
            </FilterBar>

            {data && (
                <Card className="mb-4">
                    <CardBody className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                        <Stat label={t('common.items')} value={fmt(data.totals.lines)} />
                        <Stat label={t('common.quantity')} value={fmt(data.totals.quantity)} tone={type === 'PURCHASED' ? 'primary' : 'success'} />
                        {type === 'FREE' ? (
                            <>
                                <Stat label={t('qty.fromPurchase')} value={fmt(data.totals.free_from_purchase)} tone="success" />
                                <Stat label={t('qty.external')} value={fmt(data.totals.free_external)} tone="success" />
                            </>
                        ) : (
                            <Stat label="Amount (qty × price)" value={fmt(data.totals.amount)} />
                        )}
                    </CardBody>
                </Card>
            )}

            <Card>
                {isLoading ? (
                    <Skeleton className="m-5 h-64" />
                ) : !data?.data.length ? (
                    <EmptyState title={t('common.noData')} />
                ) : (
                    <>
                        <Table>
                            <thead>
                                <tr>
                                    <Th>{t('common.date')}</Th>
                                    <Th>{t('common.reportNo')}</Th>
                                    <Th>{t('common.branch')}</Th>
                                    <Th>{t('common.brand')}</Th>
                                    <Th>{t('common.product')}</Th>
                                    {type === 'FREE' && <Th>{t('common.source')}</Th>}
                                    <Th className="text-right">{t('common.quantity')}</Th>
                                    <Th>{t('common.unit')}</Th>
                                    {type === 'PURCHASED' && <Th className="text-right">{t('common.price')}</Th>}
                                    <Th>{t('common.status')}</Th>
                                    <Th>{t('common.remark')}</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {data.data.map((l) => (
                                    <Tr key={l.id}>
                                        <Td className="whitespace-nowrap">{fmtDate(l.report_date)}</Td>
                                        <Td>
                                            <Link to={`/reports/${l.report_id}`} className="text-primary hover:underline">
                                                {l.report_number}
                                            </Link>
                                        </Td>
                                        <Td>{l.branch_name}</Td>
                                        <Td>{l.brand_name}</Td>
                                        <Td>
                                            <div className="font-medium">{l.product_name}</div>
                                            <div className="text-xs text-muted">{l.product_code}</div>
                                        </Td>
                                        {type === 'FREE' && (
                                            <Td>
                                                <TypeBadge type={l.product_type} source={l.free_source} />
                                            </Td>
                                        )}
                                        <Td className="text-right font-medium tabular">{fmt(l.quantity)}</Td>
                                        <Td className="text-muted">{l.unit_name}</Td>
                                        {type === 'PURCHASED' && <Td className="text-right tabular">{fmt(l.purchase_price)}</Td>}
                                        <Td>
                                            <StatusBadge status={l.report_status} />
                                        </Td>
                                        <Td className="max-w-48 truncate text-muted">{l.remark}</Td>
                                    </Tr>
                                ))}
                            </tbody>
                        </Table>
                        <Pagination page={data.meta.current_page} lastPage={data.meta.last_page} total={data.meta.total} onPage={setPage} />
                    </>
                )}
            </Card>
        </>
    );
}

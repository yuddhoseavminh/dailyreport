import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CalendarDays, FileDown, Globe, ListFilter, Pencil, ReceiptText, Save, Store, Wallet, X } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import { BranchSelect, ExportButtons } from '@/components/shared';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field, Input, Select } from '@/components/ui/form';
import { EmptyState, PageHeader, Pagination, Skeleton } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { api, clean, errorMessage, validationErrors, type ValidationErrors } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useFilters, useLookups } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import type { BranchRef, Paginated } from '@/lib/types';
import { fmt, fmtDate, today } from '@/lib/utils';

interface SalesReport {
    id: number;
    report_date: string;
    branch: BranchRef;
    sales_revenue: string;
    revenue_currency: 'USD' | 'KHR';
    total_receipts: number;
    online_receipts: number;
    in_store_receipts: number;
    note: string | null;
    creator: { id: number; name: string };
    can_update: boolean;
}

const emptyForm = () => ({
    report_date: today(), branch_id: '', sales_revenue: '', revenue_currency: 'USD',
    total_receipts: '', online_receipts: '', note: '',
});

export default function SalesReportsPage() {
    const { t, name } = useI18n();
    const { can } = useAuth();
    const qc = useQueryClient();
    const { data: lookups } = useLookups();
    const { filters, set, page, setPage } = useFilters({ branch_id: '', from: '', to: '' });
    const [exportMonth, setExportMonth] = useState(today().slice(0, 7));
    const [form, setForm] = useState(emptyForm);
    const [editingId, setEditingId] = useState<number | null>(null);
    const [errors, setErrors] = useState<ValidationErrors>({});
    const totalReceipts = Number(form.total_receipts);
    const onlineReceipts = Number(form.online_receipts);
    const inStoreReceipts = form.total_receipts !== '' && form.online_receipts !== ''
        && Number.isInteger(totalReceipts) && Number.isInteger(onlineReceipts)
        && onlineReceipts >= 0 && totalReceipts >= onlineReceipts
        ? String(totalReceipts - onlineReceipts) : '';

    useEffect(() => {
        if (!form.branch_id && lookups?.branches.length) {
            setForm((current) => ({ ...current, branch_id: String(lookups.branches[0].id) }));
        }
    }, [form.branch_id, lookups]);

    const list = useQuery({
        queryKey: ['sales-reports', filters, page],
        queryFn: async () => (await api.get<Paginated<SalesReport>>('/sales-reports', { params: { ...clean(filters), page } })).data,
        placeholderData: keepPreviousData,
    });

    const reset = () => {
        setEditingId(null);
        setErrors({});
        setForm({ ...emptyForm(), branch_id: form.branch_id });
    };

    const save = useMutation({
        mutationFn: async () => {
            const { branch_id, ...fields } = form;
            const payload = { ...fields, ...(editingId ? {} : { branch_id: Number(branch_id) }) };
            return editingId ? api.put(`/sales-reports/${editingId}`, payload) : api.post('/sales-reports', payload);
        },
        onSuccess: () => {
            toast.success(t('common.saved'));
            qc.invalidateQueries({ queryKey: ['sales-reports'] });
            reset();
        },
        onError: (error) => {
            setErrors(validationErrors(error));
            toast.error(errorMessage(error));
        },
    });

    const edit = (report: SalesReport) => {
        setEditingId(report.id);
        setErrors({});
        setForm({
            report_date: report.report_date, branch_id: String(report.branch.id),
            sales_revenue: report.sales_revenue, revenue_currency: report.revenue_currency,
            total_receipts: String(report.total_receipts), online_receipts: String(report.online_receipts), note: report.note ?? '',
        });
        window.scrollTo({ top: 0, behavior: 'smooth' });
    };

    const validTotal = form.total_receipts !== '' && Number.isInteger(totalReceipts) && totalReceipts >= 0;
    const selectedBranch = lookups?.branches.find((branch) => String(branch.id) === filters.branch_id);
    const onlineShare = inStoreReceipts !== '' && totalReceipts > 0 ? onlineReceipts / totalReceipts * 100 : 0;

    const submit = (event: FormEvent) => {
        event.preventDefault();
        setErrors({});
        save.mutate();
    };

    return (
        <div className="space-y-6">
            <div>
                <div className="mb-2 flex items-center gap-2 text-xs font-medium text-muted">
                    <span className="size-1.5 rounded-full bg-primary" /> {t('sales.workspace')}
                </div>
                <PageHeader
                    title={t('nav.salesReports')}
                    description={t('sales.pageDescription')}
                    actions={<span className="inline-flex items-center gap-2 rounded-full border border-line bg-surface px-3 py-2 text-xs text-muted"><CalendarDays className="size-3.5" /> {fmtDate(today())}</span>}
                />
            </div>

            <div className={can('reports.create') ? 'grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_300px]' : 'space-y-5'}>
                {can('reports.create') && (
                    <Card className="shadow-sm">
                        <CardHeader
                            className="px-6 py-5"
                            title={<span className="flex items-center gap-2.5"><span className="flex size-9 items-center justify-center rounded-xl bg-primary-soft text-primary"><ReceiptText className="size-4.5" /></span>{editingId ? t('sales.editEntry') : t('sales.new')}</span>}
                            actions={<span className="rounded-full bg-surface-2 px-2.5 py-1 text-xs text-muted">{editingId ? t('common.edit') : t('sales.dailyEntry')}</span>}
                            divider
                        />
                        <form onSubmit={submit}>
                            <CardBody className="space-y-6 p-6">
                                <div className="grid items-end gap-4 sm:grid-cols-[1fr_1.2fr_7rem]">
                                    <Field label={t('common.date')} error={errors.report_date}>
                                        <Input className="h-10" type="date" required max={today()} value={form.report_date} disabled={save.isPending} onChange={(e) => setForm({ ...form, report_date: e.target.value })} />
                                    </Field>
                                    <Field label={t('common.branch')} error={errors.branch_id}>
                                        <Select className="h-10" required value={form.branch_id} disabled={!!editingId || save.isPending} onChange={(e) => setForm({ ...form, branch_id: e.target.value })}>
                                            <option value="">{t('common.branch')}</option>
                                            {lookups?.branches.map((branch) => <option key={branch.id} value={branch.id}>{name(branch)}</option>)}
                                        </Select>
                                    </Field>
                                    <Field label={t('report.currency')} error={errors.revenue_currency}>
                                        <Select className="h-10" value={form.revenue_currency} disabled={save.isPending} onChange={(e) => setForm({ ...form, revenue_currency: e.target.value })}>
                                            <option value="USD">USD ($)</option><option value="KHR">KHR (៛)</option>
                                        </Select>
                                    </Field>
                                </div>

                                <div className="grid gap-4 border-t border-line pt-6 sm:grid-cols-2">
                                    <Field label={t('sales.totalReceipts')} error={errors.total_receipts}>
                                        <div className="relative">
                                            <ReceiptText className="pointer-events-none absolute left-4 top-1/2 size-5 -translate-y-1/2 text-muted" />
                                            <Input className="h-14 pl-12 text-2xl font-semibold tabular" type="number" inputMode="numeric" required min="0" max="99999999" step="1" placeholder="0" value={form.total_receipts} disabled={save.isPending} onChange={(e) => setForm({ ...form, total_receipts: e.target.value })} />
                                        </div>
                                    </Field>
                                    <Field label={t('report.salesRevenue')} error={errors.sales_revenue}>
                                        <div className="relative">
                                            <span className="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 text-lg text-muted">{form.revenue_currency === 'USD' ? '$' : '៛'}</span>
                                            <Input className="h-14 pl-10 text-2xl font-semibold tabular" type="number" inputMode="decimal" required min="0" max="999999999999.99" step="0.01" placeholder="0.00" value={form.sales_revenue} disabled={save.isPending} onChange={(e) => setForm({ ...form, sales_revenue: e.target.value })} />
                                        </div>
                                    </Field>
                                </div>

                                <div className="rounded-xl border border-line bg-surface-2 p-4">
                                    <div className="mb-4 flex items-center justify-between gap-3">
                                        <h3 className="text-sm font-medium">{t('sales.salesChannels')}</h3>
                                        <span className="text-xs text-muted">{t('sales.includedInTotal')}</span>
                                    </div>
                                    <div className="grid gap-4 sm:grid-cols-2">
                                        <Field label={<span className="flex items-center gap-2"><Globe className="size-3.5 text-primary" />{t('sales.onlineReceipts')}</span>} error={errors.online_receipts}>
                                            <Input className="h-11 text-base tabular" type="number" inputMode="numeric" required min="0" max={form.total_receipts || '99999999'} step="1" placeholder="0" value={form.online_receipts} disabled={save.isPending} onChange={(e) => setForm({ ...form, online_receipts: e.target.value })} />
                                        </Field>
                                        <Field label={<span className="flex items-center gap-2"><Store className="size-3.5 text-success" />{t('sales.inStoreReceipts')}</span>}>
                                            <Input className="h-11 border-dashed bg-neutral-soft/50 text-base tabular" type="number" readOnly value={inStoreReceipts} placeholder="–" aria-describedby="in-store-explanation" />
                                        </Field>
                                    </div>
                                    <div className="mt-4 flex h-1.5 overflow-hidden rounded-full bg-line" aria-hidden="true">
                                        {inStoreReceipts !== '' && totalReceipts > 0 && <><span className="bg-primary transition-all" style={{ width: `${onlineShare}%` }} /><span className="bg-success transition-all" style={{ width: `${100 - onlineShare}%` }} /></>}
                                    </div>
                                    <p id="in-store-explanation" className="mt-2.5 text-xs leading-relaxed text-muted">{t('sales.inStoreHint')}</p>
                                </div>

                                <Field label={<span>{t('common.note')} <span className="ml-1 text-xs font-normal text-muted">({t('sales.optional')})</span></span>} error={errors.note}>
                                    <Input className="h-10" maxLength={2000} placeholder={t('sales.notePlaceholder')} value={form.note} disabled={save.isPending} onChange={(e) => setForm({ ...form, note: e.target.value })} />
                                </Field>
                            </CardBody>
                            <div className="flex flex-wrap items-center justify-between gap-3 border-t border-line bg-surface-2 px-6 py-4">
                                <span className="text-xs text-muted">{t('sales.oneReportPerDay')}</span>
                                <div className="flex gap-2">
                                    {editingId && <Button type="button" variant="secondary" disabled={save.isPending} onClick={reset}><X /> {t('common.cancel')}</Button>}
                                    <Button className="px-5" size="lg" type="submit" loading={save.isPending}><Save /> {t('common.save')}</Button>
                                </div>
                            </div>
                        </form>
                    </Card>
                )}

                <div className="space-y-5">
                    {can('reports.create') && (
                        <Card className="border-primary/15 bg-primary-soft/25">
                            <CardBody className="p-5">
                                <div className="mb-5 flex items-center gap-2 text-sm font-medium"><Wallet className="size-4 text-primary" />{t('sales.entryPreview')}</div>
                                <div className="mb-1 text-xs text-muted">{t('report.salesRevenue')}</div>
                                <div className="break-all text-3xl font-semibold tracking-tight tabular">{fmt(form.sales_revenue)} <span className="text-sm font-medium text-muted">{form.revenue_currency}</span></div>
                                <div className="mt-5 grid grid-cols-2 gap-3 border-t border-primary/10 pt-4">
                                    <div><div className="mb-1 text-xs text-muted">{t('sales.onlineReceipts')}</div><div className="text-lg font-semibold tabular">{fmt(form.online_receipts)}</div></div>
                                    <div><div className="mb-1 text-xs text-muted">{t('sales.inStoreReceipts')}</div><div className="text-lg font-semibold tabular">{fmt(inStoreReceipts)}</div></div>
                                </div>
                                <div className="mt-4 flex items-end justify-between gap-3 rounded-lg border border-primary/10 bg-surface/80 p-3">
                                    <div><div className="text-xs font-medium">Commission</div><div className="mt-1 text-xs text-muted tabular">{validTotal ? `${fmt(totalReceipts)} × 0.5` : '– × 0.5'}</div></div>
                                    <div className="text-xl font-semibold text-primary tabular">{validTotal ? fmt(totalReceipts * 0.5) : '–'}</div>
                                </div>
                            </CardBody>
                        </Card>
                    )}
                    {can('reports.export') && (
                        <Card>
                            <CardHeader title={<span className="flex items-center gap-2"><FileDown className="size-4 text-muted" />{t('sales.monthlyExport')}</span>} description={t('sales.exportDescription')} divider />
                            <CardBody className="space-y-4">
                                <Field label={t('sales.exportMonth')}>
                                    <Input className="h-10" type="month" required value={exportMonth} onChange={(e) => setExportMonth(e.target.value || today().slice(0, 7))} />
                                </Field>
                                <div className="flex items-start justify-between gap-2 text-xs"><span className="text-muted">{t('common.branch')}</span><span className="text-right font-medium">{selectedBranch ? name(selectedBranch) : t('common.allBranches')}</span></div>
                                <div className="grid grid-cols-1 gap-2 min-[380px]:grid-cols-2 xl:grid-cols-1 [&>button]:h-10">
                                    <ExportButtons url="/sales-reports/export" params={clean({ month: exportMonth, branch_id: filters.branch_id })} formats={['xlsx', 'pdf']} />
                                </div>
                                <div className="flex items-center gap-2 text-xs text-muted"><span className="size-1.5 rounded-full bg-success" />{t('sales.a4Export')}</div>
                            </CardBody>
                        </Card>
                    )}
                </div>
            </div>

            <Card className="shadow-sm">
                <CardHeader
                    className="px-6 py-5"
                    title={<span className="flex items-center gap-2.5"><span className="flex size-9 items-center justify-center rounded-xl bg-neutral-soft"><ListFilter className="size-4.5 text-muted" /></span>{t('sales.history')}</span>}
                    description={t('sales.historyDescription')}
                    actions={list.data?.meta && <span className="rounded-full border border-line bg-surface-2 px-3 py-1 text-xs text-muted tabular">{fmt(list.data.meta.total)} {t('sales.records')}</span>}
                    divider
                />
                <div className="grid gap-3 border-b border-line bg-surface-2/70 px-6 py-4 sm:grid-cols-3">
                    <Field label={t('common.branch')}><BranchSelect className="h-10" value={filters.branch_id} onChange={(value) => set('branch_id', value)} /></Field>
                    <Field label={t('common.from')}><Input className="h-10" type="date" value={filters.from} onChange={(e) => set('from', e.target.value)} /></Field>
                    <Field label={t('common.to')}><Input className="h-10" type="date" min={filters.from || undefined} value={filters.to} onChange={(e) => set('to', e.target.value)} /></Field>
                </div>
                {list.isLoading ? <Skeleton className="m-6 h-48" /> : list.isError ? (
                    <div role="alert" className="flex flex-wrap items-center justify-between gap-3 p-6 text-sm text-danger">{errorMessage(list.error)}<Button variant="secondary" onClick={() => list.refetch()}>{t('sales.retry')}</Button></div>
                ) : !list.data?.data.length ? <EmptyState title={t('sales.noReports')} description={t('sales.emptyDescription')} icon={<ReceiptText className="size-6" />} /> : (
                    <>
                        <Table className="[&_th]:h-14 [&_th]:max-w-36 [&_th]:whitespace-normal [&_th]:leading-relaxed [&_td]:h-16">
                            <thead className="bg-surface-2/40"><tr>
                                <Th>{t('common.date')}</Th><Th>{t('common.branch')}</Th>
                                <Th className="text-right">{t('sales.totalReceipts')}</Th>
                                <Th className="text-right">{t('report.salesRevenue')}</Th>
                                <Th className="text-right">{t('sales.onlineReceipts')}</Th>
                                <Th className="text-right">{t('sales.inStoreReceipts')}</Th>
                                <Th>{t('common.note')}</Th><Th>{t('common.createdBy')}</Th><Th aria-label={t('common.edit')} />
                            </tr></thead>
                            <tbody>{list.data.data.map((report) => (
                                <Tr key={report.id}>
                                    <Td className="font-medium">{fmtDate(report.report_date)}</Td>
                                    <Td><span className="rounded-md bg-neutral-soft px-2 py-1 text-xs font-medium">{name(report.branch)}</span></Td>
                                    <Td className="text-right font-medium tabular">{fmt(report.total_receipts)}</Td>
                                    <Td className="text-right font-semibold tabular">{fmt(report.sales_revenue)} <span className="ml-1 text-[10px] font-medium text-muted">{report.revenue_currency}</span></Td>
                                    <Td className="text-right text-muted tabular">{fmt(report.online_receipts)}</Td>
                                    <Td className="text-right text-muted tabular">{fmt(report.in_store_receipts)}</Td>
                                    <Td><span className="block max-w-36 truncate text-xs text-muted" title={report.note ?? undefined}>{report.note || '–'}</span></Td>
                                    <Td className="text-xs text-muted">{report.creator.name}</Td>
                                    <Td>{report.can_update && <Button variant="ghost" size="icon" onClick={() => edit(report)} aria-label={`${t('common.edit')} ${fmtDate(report.report_date)}`}><Pencil /></Button>}</Td>
                                </Tr>
                            ))}</tbody>
                        </Table>
                        {list.data.meta && <Pagination page={list.data.meta.current_page} lastPage={list.data.meta.last_page} total={list.data.meta.total} onPage={setPage} />}
                    </>
                )}
            </Card>
        </div>
    );
}

import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, Send, Save, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { Navigate, useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';
import { ProductPicker } from '@/components/ProductPicker';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field, Input, Select } from '@/components/ui/form';
import { PageHeader, Skeleton, Stat } from '@/components/ui/misc';
import { api, errorMessage, validationErrors, type ValidationErrors } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useLookups } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import type { FreeSource, ProductType, Report } from '@/lib/types';
import { cn, fmt, today } from '@/lib/utils';

interface Line {
    key: number;
    brand_id: number | null;
    product_id: number | null;
    product_type: ProductType;
    free_source: FreeSource | '';
    quantity: string;
    purchase_price: string;
    remark: string;
}

/** Product line columns on wide screens: #, product, type, qty, price, remark, delete. */
const LINE_GRID = 'xl:grid-cols-[1.25rem_minmax(0,2fr)_11.5rem_6rem_7rem_minmax(0,1fr)_2rem]';

/** Field label for narrow screens, where the column headings are hidden. */
function CellLabel({ children }: { children: ReactNode }) {
    return <span className="mb-1 block text-xs font-medium text-muted xl:hidden">{children}</span>;
}

/** Type and free source combined into one choice. */
type LineKind = 'PURCHASED' | FreeSource;
const lineKind = (l: Line): LineKind => (l.product_type === 'PURCHASED' ? 'PURCHASED' : l.free_source || 'EXTERNAL');

let seq = 0;
const blank = (type: ProductType = 'PURCHASED'): Line => ({
    key: ++seq,
    brand_id: null,
    product_id: null,
    product_type: type,
    free_source: type === 'FREE' ? 'EXTERNAL' : '',
    quantity: '',
    purchase_price: '',
    remark: '',
});

export default function ReportFormPage() {
    const { id } = useParams();
    const editing = !!id;
    const { t, name } = useI18n();
    const { can, user } = useAuth();
    const navigate = useNavigate();
    const qc = useQueryClient();
    const { data: lookups } = useLookups();

    const { data: existing, isLoading } = useQuery({
        queryKey: ['report', id],
        queryFn: async () => (await api.get<{ data: Report }>(`/reports/${id}`)).data.data,
        enabled: editing,
    });

    const [date, setDate] = useState(today());
    const [branchId, setBranchId] = useState('');
    const [note, setNote] = useState('');
    const [lines, setLines] = useState<Line[]>([blank()]);
    const [errors, setErrors] = useState<ValidationErrors>({});
    const [saving, setSaving] = useState<'draft' | 'submit' | null>(null);
    const pickers = useRef(new Map<number, HTMLInputElement>());
    const qtys = useRef(new Map<number, HTMLInputElement>());
    const focusKey = useRef<{ key: number; field: 'picker' | 'qty' } | null>(null);

    // Default to the only branch the user has, or load the report being edited.
    useEffect(() => {
        if (!editing && lookups?.branches.length && !branchId) setBranchId(String(lookups.branches[0].id));
    }, [editing, lookups, branchId]);

    useEffect(() => {
        if (!existing) return;
        setDate(existing.report_date);
        setBranchId(String(existing.branch?.id ?? ''));
        setNote(existing.note ?? '');
        setLines(
            (existing.items ?? []).map((i) => ({
                key: ++seq,
                brand_id: i.brand_id,
                product_id: i.product_id,
                product_type: i.product_type,
                free_source: i.free_source ?? '',
                quantity: String(i.quantity),
                purchase_price: i.purchase_price === null ? '' : String(i.purchase_price),
                remark: i.remark ?? '',
            })),
        );
    }, [existing]);

    useEffect(() => {
        const target = focusKey.current;
        if (!target) return;
        (target.field === 'picker' ? pickers.current : qtys.current).get(target.key)?.focus();
        focusKey.current = null;
    });

    // Restrict products to brands assigned to the branch (when the branch has assignments).
    const products = useMemo(() => {
        if (!lookups) return [];
        const bid = Number(branchId);
        const assigned = lookups.brands.filter((b) => b.branch_ids.includes(bid)).map((b) => b.id);
        const anyAssignment = lookups.brands.some((b) => b.branch_ids.includes(bid));
        return anyAssignment ? lookups.products.filter((p) => p.brand_id === null || assigned.includes(p.brand_id)) : lookups.products;
    }, [lookups, branchId]);

    const brandName = useCallback((bid: number | null) => (bid === null ? '' : (lookups?.brands.find((b) => b.id === bid)?.name ?? '')), [lookups]);

    const update = (key: number, patch: Partial<Line>) => setLines((ls) => ls.map((l) => (l.key === key ? { ...l, ...patch } : l)));
    const addLine = (type?: ProductType) => {
        const prev = lines[lines.length - 1];
        const line = blank(type ?? prev?.product_type ?? 'PURCHASED');
        focusKey.current = { key: line.key, field: 'picker' };
        setLines((ls) => [...ls, line]);
    };
    const removeLine = (key: number) => setLines((ls) => (ls.length === 1 ? [blank()] : ls.filter((l) => l.key !== key)));

    const totals = useMemo(() => {
        const sum = (f: (l: Line) => boolean) => lines.filter(f).reduce((s, l) => s + (Number(l.quantity) || 0), 0);
        const purchased = sum((l) => l.product_type === 'PURCHASED');
        const fromPurchase = sum((l) => l.product_type === 'FREE' && l.free_source === 'FROM_PURCHASE');
        const external = sum((l) => l.product_type === 'FREE' && l.free_source === 'EXTERNAL');
        return { purchased, fromPurchase, external, total: purchased + fromPurchase + external };
    }, [lines]);

    const save = useCallback(
        async (submit: boolean) => {
            const filled = lines.filter((l) => l.product_id);
            if (!filled.length) {
                toast.error(t('report.addLine'));
                return;
            }
            setSaving(submit ? 'submit' : 'draft');
            setErrors({});
            const payload = {
                report_date: date,
                ...(editing ? {} : { branch_id: Number(branchId) }),
                note: note || null,
                submit,
                items: filled.map((l) => ({
                    brand_id: l.brand_id,
                    product_id: l.product_id,
                    product_type: l.product_type,
                    free_source: l.product_type === 'FREE' ? l.free_source || null : null,
                    quantity: l.quantity === '' ? null : Number(l.quantity),
                    purchase_price: l.product_type === 'PURCHASED' && l.purchase_price !== '' ? Number(l.purchase_price) : null,
                    remark: l.remark || null,
                })),
            };
            try {
                const res = editing ? await api.put<{ data: Report }>(`/reports/${id}`, payload) : await api.post<{ data: Report }>('/reports', payload);
                toast.success(submit ? t('report.submitted') : t('report.created'));
                qc.invalidateQueries({ queryKey: ['reports'] });
                qc.invalidateQueries({ queryKey: ['report', String(res.data.data.id)] });
                navigate(`/reports/${res.data.data.id}`);
            } catch (e) {
                const v = validationErrors(e);
                // Server errors are indexed over the filled lines only; map them back to row keys.
                const mapped: ValidationErrors = {};
                Object.entries(v).forEach(([k, msg]) => {
                    const m = /^items\.(\d+)\.(.+)$/.exec(k);
                    mapped[m ? `${filled[Number(m[1])]?.key}.${m[2]}` : k] = msg;
                });
                setErrors(mapped);
                toast.error(Object.keys(v).length ? Object.values(v)[0][0] : errorMessage(e));
            } finally {
                setSaving(null);
            }
        },
        [lines, date, editing, branchId, note, id, navigate, qc, t],
    );

    useEffect(() => {
        const onKey = (e: KeyboardEvent) => {
            if ((e.ctrlKey || e.metaKey) && e.key.toLowerCase() === 's') {
                e.preventDefault();
                if (!saving) save(false);
            }
        };
        window.addEventListener('keydown', onKey);
        return () => window.removeEventListener('keydown', onKey);
    }, [save, saving]);

    if (editing && isLoading) return <Skeleton className="h-96" />;
    if (editing && existing && !existing.can?.update) return <Navigate to={`/reports/${id}`} replace />;

    const stats = [
        { label: t('qty.purchased'), value: fmt(totals.purchased) },
        ...(totals.fromPurchase ? [{ label: t('qty.fromPurchase'), value: fmt(totals.fromPurchase) }] : []),
        { label: t('qty.external'), value: fmt(totals.external) },
        { label: t('qty.total'), value: fmt(totals.total) },
    ];
    const filledCount = lines.filter((l) => l.product_id).length;
    const err = (key: number, field: string) => errors[`${key}.${field}`]?.[0];

    return (
        <>
            <PageHeader
                title={editing ? `${t('report.edit')} · ${existing?.report_number}` : t('report.new')}
                actions={editing && existing?.status === 'REJECTED' ? <Badge tone="danger">{t('report.rejected')}</Badge> : undefined}
            />

            {existing?.rejection_reason && existing.status === 'REJECTED' && (
                <div className="mb-4 rounded-2xl border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-danger">
                    <span className="font-medium">{t('report.reason')}:</span> {existing.rejection_reason}
                </div>
            )}

            <Card className="mb-4">
                <CardHeader title={t('report.details')} divider />
                <CardBody className="grid grid-cols-2 gap-4 lg:grid-cols-[11rem_15rem_1fr]">
                    <Field label={t('common.date')} error={errors.report_date}>
                        <Input type="date" value={date} max={today()} onChange={(e) => setDate(e.target.value)} required />
                    </Field>
                    <Field label={t('common.branch')} error={errors.branch_id}>
                        <Select value={branchId} onChange={(e) => setBranchId(e.target.value)} disabled={editing}>
                            {lookups?.branches.map((b) => (
                                <option key={b.id} value={b.id}>
                                    {name(b)}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label={t('common.note')} error={errors.note} className="col-span-2 lg:col-span-1">
                        <Input value={note} onChange={(e) => setNote(e.target.value)} maxLength={2000} />
                    </Field>
                </CardBody>
            </Card>

            {/* overflow-visible lets the product search list open over the content below. */}
            <Card className="overflow-visible">
                <CardHeader
                    title={
                        <span className="flex items-center gap-2">
                            {t('report.lines')}
                            <Badge className="tabular">{filledCount}</Badge>
                        </span>
                    }
                    description={<span className="hidden sm:inline">{t('report.shortcuts')}</span>}
                />
                <div className={cn('hidden gap-3 border-y border-line bg-surface-2 px-5 py-2 text-xs font-medium text-muted xl:grid', LINE_GRID)}>
                    <span>#</span>
                    <span>{t('common.product')}</span>
                    <span>{t('common.type')}</span>
                    <span className="text-right">{t('common.quantity')}</span>
                    <span className="text-right">{t('common.price')}</span>
                    <span>{t('common.remark')}</span>
                    <span />
                </div>
                <div className="divide-y divide-line border-t border-line xl:border-t-0">
                    {lines.map((l, idx) => {
                        const product = lookups?.products.find((p) => p.id === l.product_id);
                        return (
                            <div key={l.key} className={cn('relative grid grid-cols-2 items-start gap-3 px-5 py-4 sm:grid-cols-[minmax(0,1fr)_6rem_7.5rem] xl:py-3', LINE_GRID)}>
                                <span className="hidden pt-2 text-xs text-muted tabular xl:block">{idx + 1}</span>
                                <div className="col-span-2 pr-10 sm:col-span-3 xl:col-span-1 xl:pr-0">
                                    <CellLabel>
                                        {t('common.product')} {idx + 1}
                                    </CellLabel>
                                    <ProductPicker
                                        ref={(el) => {
                                            if (el) pickers.current.set(l.key, el);
                                            else pickers.current.delete(l.key);
                                        }}
                                        products={products}
                                        brandName={brandName}
                                        value={l.product_id}
                                        invalid={!!(err(l.key, 'product_id') || err(l.key, 'brand_id'))}
                                        placeholder={t('report.pickProduct')}
                                        onSelect={(p) => {
                                            update(l.key, {
                                                product_id: p.id,
                                                brand_id: p.brand_id,
                                                purchase_price: l.purchase_price || (p.default_purchase_price !== null ? String(p.default_purchase_price) : ''),
                                            });
                                            focusKey.current = { key: l.key, field: 'qty' };
                                        }}
                                    />
                                    {product && (
                                        <div className="mt-1.5 truncate text-xs text-muted">
                                            {[product.code, brandName(product.brand_id), product.unit].filter(Boolean).join(' · ')}
                                        </div>
                                    )}
                                    {(err(l.key, 'product_id') || err(l.key, 'brand_id')) && (
                                        <div className="mt-1 text-xs text-danger">{err(l.key, 'product_id') ?? err(l.key, 'brand_id')}</div>
                                    )}
                                </div>
                                {/* One control for type + free source, so the two can never disagree. */}
                                <div className="col-span-2 min-w-0 sm:col-span-1">
                                    <CellLabel>{t('common.type')}</CellLabel>
                                    <Select
                                        aria-label={t('common.type')}
                                        aria-invalid={!!err(l.key, 'free_source')}
                                        value={lineKind(l)}
                                        onChange={(e) => {
                                            const kind = e.target.value as LineKind;
                                            update(l.key, kind === 'PURCHASED' ? { product_type: 'PURCHASED', free_source: '' } : { product_type: 'FREE', free_source: kind });
                                        }}
                                    >
                                        <option value="PURCHASED">{t('type.PURCHASED')}</option>
                                        {/* No longer offered; kept only for older reports that already use it. */}
                                        {lineKind(l) === 'FROM_PURCHASE' && <option value="FROM_PURCHASE">{t('source.FROM_PURCHASE')}</option>}
                                        <option value="EXTERNAL">{t('source.EXTERNAL')}</option>
                                    </Select>
                                    {err(l.key, 'free_source') && <div className="mt-1 text-xs text-danger">{err(l.key, 'free_source')}</div>}
                                </div>
                                <div>
                                    <CellLabel>{t('common.quantity')}</CellLabel>
                                    <Input
                                        ref={(el) => {
                                            if (el) qtys.current.set(l.key, el);
                                            else qtys.current.delete(l.key);
                                        }}
                                        type="number"
                                        inputMode="decimal"
                                        min="0"
                                        step="any"
                                        placeholder="0"
                                        aria-label={t('common.quantity')}
                                        className="tabular text-right"
                                        aria-invalid={!!err(l.key, 'quantity')}
                                        value={l.quantity}
                                        onChange={(e) => update(l.key, { quantity: e.target.value })}
                                        onKeyDown={(e) => {
                                            if (e.key === 'Enter') {
                                                e.preventDefault();
                                                if (idx === lines.length - 1) addLine();
                                                else focusKey.current = { key: lines[idx + 1].key, field: 'picker' };
                                                setLines((ls) => [...ls]);
                                            }
                                        }}
                                    />
                                    {err(l.key, 'quantity') && <div className="mt-1 text-xs text-danger">{err(l.key, 'quantity')}</div>}
                                </div>
                                <div className={cn(l.product_type === 'FREE' && 'hidden sm:block')}>
                                    <CellLabel>{t('common.price')}</CellLabel>
                                    {l.product_type === 'PURCHASED' ? (
                                        <Input
                                            type="number"
                                            inputMode="decimal"
                                            min="0"
                                            step="any"
                                            placeholder="0.00"
                                            aria-label={t('common.price')}
                                            className="tabular text-right"
                                            aria-invalid={!!err(l.key, 'purchase_price')}
                                            value={l.purchase_price}
                                            onChange={(e) => update(l.key, { purchase_price: e.target.value })}
                                        />
                                    ) : (
                                        <div className="flex h-9 items-center justify-end pr-3 text-sm text-muted">–</div>
                                    )}
                                    {err(l.key, 'purchase_price') && <div className="mt-1 text-xs text-danger">{err(l.key, 'purchase_price')}</div>}
                                </div>
                                <Input
                                    className="col-span-2 sm:col-span-3 xl:col-span-1"
                                    placeholder={t('common.remark')}
                                    aria-label={t('common.remark')}
                                    value={l.remark}
                                    maxLength={500}
                                    onChange={(e) => update(l.key, { remark: e.target.value })}
                                />
                                <Button variant="ghost" size="icon" className="absolute top-9 right-4 text-muted hover:text-danger xl:static xl:mt-0.5" onClick={() => removeLine(l.key)} aria-label={t('common.delete')}>
                                    <Trash2 />
                                </Button>
                            </div>
                        );
                    })}
                </div>
                <div className="flex flex-wrap gap-2 border-t border-line px-5 py-3.5">
                    <Button variant="secondary" size="sm" onClick={() => addLine('PURCHASED')}>
                        <Plus /> {t('report.addPurchased')}
                    </Button>
                    <Button variant="secondary" size="sm" onClick={() => addLine('FREE')}>
                        <Plus /> {t('report.addFree')}
                    </Button>
                </div>
                {/* Wide screens show the totals in the action bar instead. */}
                <div className="grid grid-cols-2 gap-4 rounded-b-[13px] border-t border-line bg-surface-2 px-5 py-4 sm:flex sm:gap-12 xl:hidden">
                    {stats.map((s) => (
                        <Stat key={s.label} {...s} />
                    ))}
                </div>
            </Card>

            <div className="sticky bottom-0 z-10 -mx-4 mt-4 flex flex-wrap items-center justify-end gap-2 border-t border-line bg-bg/85 px-4 py-3 backdrop-blur-xl sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
                {/* Keeps the totals in view while entering a long report. */}
                <dl className="mr-auto hidden divide-x divide-line xl:flex">
                    {stats.map((s) => (
                        <div key={s.label} className="px-5 first:pl-0">
                            <dt className="text-xs text-muted">{s.label}</dt>
                            <dd className="tabular text-base leading-tight font-semibold">{s.value}</dd>
                        </div>
                    ))}
                </dl>
                <Button variant="ghost" onClick={() => navigate(-1)}>
                    {t('common.cancel')}
                </Button>
                <Button variant="secondary" loading={saving === 'draft'} disabled={!!saving} onClick={() => save(false)}>
                    <Save /> {t('report.saveDraft')}
                </Button>
                {can('reports.submit') && (
                    <Button loading={saving === 'submit'} disabled={!!saving} onClick={() => save(true)}>
                        <Send /> {t(user?.require_approval ? 'report.submit' : 'report.submitNow')}
                    </Button>
                )}
            </div>
        </>
    );
}

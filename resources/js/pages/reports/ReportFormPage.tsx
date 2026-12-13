import { useQuery, useQueryClient } from '@tanstack/react-query';
import { Plus, Send, Save, Trash2 } from 'lucide-react';
import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { Navigate, useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';
import { ProductPicker } from '@/components/ProductPicker';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field, Input, Segmented, Select } from '@/components/ui/form';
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
const LINE_GRID = 'xl:grid-cols-[1.5rem_minmax(18rem,1fr)_19.5rem_6.5rem_7.5rem_minmax(8rem,13rem)_2rem]';

/** Type and free source combined into one choice. */
type LineKind = 'PURCHASED' | FreeSource;
const lineKind = (l: Line): LineKind => (l.product_type === 'PURCHASED' ? 'PURCHASED' : l.free_source || 'FROM_PURCHASE');

let seq = 0;
const blank = (type: ProductType = 'PURCHASED'): Line => ({
    key: ++seq,
    brand_id: null,
    product_id: null,
    product_type: type,
    free_source: '',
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
        if (line.product_type === 'FREE' && prev?.free_source) line.free_source = prev.free_source;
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

    const err = (key: number, field: string) => errors[`${key}.${field}`]?.[0];

    return (
        <>
            <PageHeader
                title={editing ? `${t('report.edit')} · ${existing?.report_number}` : t('report.new')}
                description={t('report.shortcuts')}
                actions={editing && existing?.status === 'REJECTED' ? <Badge tone="danger">{t('report.rejected')}</Badge> : undefined}
            />

            {existing?.rejection_reason && existing.status === 'REJECTED' && (
                <div className="mb-4 rounded-2xl border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-danger">
                    <span className="font-medium">{t('report.reason')}:</span> {existing.rejection_reason}
                </div>
            )}

            <Card className="mb-4">
                <CardBody className="grid gap-4 sm:grid-cols-3">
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
                    <Field label={t('common.note')}>
                        <Input value={note} onChange={(e) => setNote(e.target.value)} maxLength={2000} />
                    </Field>
                </CardBody>
            </Card>

            {/* overflow-visible lets the product search list open over the content below. */}
            <Card className="overflow-visible">
                <CardHeader
                    title={`${t('report.lines')} (${lines.filter((l) => l.product_id).length})`}
                    actions={
                        <>
                            <Button size="sm" variant="soft" onClick={() => addLine('PURCHASED')}>
                                <Plus /> {t('type.PURCHASED')}
                            </Button>
                            <Button size="sm" variant="soft" onClick={() => addLine('FREE')}>
                                <Plus /> {t('type.FREE')}
                            </Button>
                        </>
                    }
                />
                <div className={cn('hidden gap-3 border-y border-line px-5 py-2.5 text-xs font-medium text-muted xl:grid', LINE_GRID)}>
                    <span>#</span>
                    <span>{t('common.product')}</span>
                    <span>{t('common.type')}</span>
                    <span className="text-right">{t('common.quantity')}</span>
                    <span className="text-right">{t('common.price')}</span>
                    <span>{t('common.remark')}</span>
                    <span />
                </div>
                <div className="divide-y divide-line">
                    {lines.map((l, idx) => {
                        const product = lookups?.products.find((p) => p.id === l.product_id);
                        return (
                            <div key={l.key} className={cn('relative grid grid-cols-2 gap-3 px-5 py-3.5 sm:grid-cols-[1fr_7rem_8rem] xl:items-start', LINE_GRID)}>
                                <span className="hidden pt-2 text-xs text-muted tabular xl:block">{idx + 1}</span>
                                <div className="col-span-2 pr-10 sm:col-span-3 xl:col-span-1 xl:pr-0">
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
                                        <div className="mt-1 truncate pl-1 text-[11px] text-muted">
                                            {[product.code, brandName(product.brand_id), product.unit].filter(Boolean).join(' · ')}
                                        </div>
                                    )}
                                    {(err(l.key, 'product_id') || err(l.key, 'brand_id')) && (
                                        <div className="mt-1 text-xs text-danger">{err(l.key, 'product_id') ?? err(l.key, 'brand_id')}</div>
                                    )}
                                </div>
                                {/* One control for type + free source: a single click instead of two. */}
                                <div className="col-span-2 pt-0.5 sm:col-span-1">
                                    <Segmented<LineKind>
                                        size="sm"
                                        value={lineKind(l)}
                                        onChange={(v) =>
                                            update(l.key, v === 'PURCHASED' ? { product_type: 'PURCHASED', free_source: '' } : { product_type: 'FREE', free_source: v })
                                        }
                                        options={[
                                            { value: 'PURCHASED', label: t('type.PURCHASED') },
                                            { value: 'FROM_PURCHASE', label: t('source.FROM_PURCHASE') },
                                            { value: 'EXTERNAL', label: t('source.EXTERNAL') },
                                        ]}
                                    />
                                    {err(l.key, 'free_source') && <div className="mt-1 text-xs text-danger">{err(l.key, 'free_source')}</div>}
                                </div>
                                <div>
                                    <Input
                                        ref={(el) => {
                                            if (el) qtys.current.set(l.key, el);
                                            else qtys.current.delete(l.key);
                                        }}
                                        type="number"
                                        inputMode="decimal"
                                        min="0"
                                        step="any"
                                        placeholder={t('common.quantity')}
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
                                <div>
                                    {l.product_type === 'PURCHASED' ? (
                                        <Input
                                            type="number"
                                            inputMode="decimal"
                                            min="0"
                                            step="any"
                                            placeholder="0.00"
                                            className="tabular text-right"
                                            value={l.purchase_price}
                                            onChange={(e) => update(l.key, { purchase_price: e.target.value })}
                                        />
                                    ) : (
                                        <div className="hidden h-9 items-center justify-end text-xs text-muted sm:flex">—</div>
                                    )}
                                </div>
                                <Input
                                    className="col-span-2 sm:col-span-3 xl:col-span-1"
                                    placeholder={t('common.remark')}
                                    value={l.remark}
                                    maxLength={500}
                                    onChange={(e) => update(l.key, { remark: e.target.value })}
                                />
                                <Button variant="ghost" size="icon" className="absolute top-4 right-4 text-muted hover:text-danger xl:static xl:mt-0.5" onClick={() => removeLine(l.key)} aria-label={t('common.delete')}>
                                    <Trash2 />
                                </Button>
                            </div>
                        );
                    })}
                </div>
                <div className="px-5 py-3">
                    <Button variant="ghost" size="sm" onClick={() => addLine()}>
                        <Plus /> {t('report.addLine')}
                    </Button>
                </div>
                <div className="grid grid-cols-2 gap-4 rounded-b-[13px] border-t border-line bg-surface-2 px-5 py-4 sm:grid-cols-4">
                    <Stat label={t('qty.purchased')} value={fmt(totals.purchased)} tone="primary" />
                    <Stat label={t('qty.fromPurchase')} value={fmt(totals.fromPurchase)} tone="success" />
                    <Stat label={t('qty.external')} value={fmt(totals.external)} tone="success" />
                    <Stat label={t('qty.total')} value={fmt(totals.total)} />
                </div>
            </Card>

            <div className="sticky bottom-0 z-10 -mx-4 mt-4 flex flex-wrap justify-end gap-2 border-t border-line bg-bg/85 px-4 py-3 backdrop-blur-xl sm:-mx-6 sm:px-6 lg:-mx-8 lg:px-8">
                <Button variant="secondary" onClick={() => navigate(-1)}>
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

import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { CheckCircle2, FileDown, Plus, Upload } from 'lucide-react';
import { toast } from 'sonner';
import { useState } from 'react';
import { BrandSelect } from '@/components/shared';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Checkbox, Field, Input, Segmented, Select } from '@/components/ui/form';
import { EmptyState, FilterBar, PageHeader, Pagination, Skeleton } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { api, download, errorMessage } from '@/lib/api';
import { useLookups } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import { fmt } from '@/lib/utils';
import { RowActions, useResource } from './crud';

interface Product {
    id: number;
    code: string;
    name: string;
    name_km: string | null;
    brand_id: number | null;
    product_category_id: number | null;
    product_unit_id: number;
    default_purchase_price: string | null;
    is_active: boolean;
    brand: { name: string } | null;
    unit: { name: string };
    category: { name: string } | null;
}

interface Simple {
    id: number;
    name: string;
    name_km: string | null;
    symbol?: string | null;
    is_active: boolean;
    products_count: number;
}

function ProductsTab() {
    const { t } = useI18n();
    const [filters, setFilters] = useState({ search: '', brand_id: '' });
    const [page, setPage] = useState(1);
    const { list, rows, pagination, save, remove, errors, setErrors } = useResource<Product>('/products', filters, page);
    const { data: lookups } = useLookups();
    const { data: allBrands } = useQuery({ queryKey: ['all-brands'], queryFn: async () => (await api.get('/brands', { params: { per_page: 500 } })).data.data as { id: number; name: string }[] });
    const { data: units } = useQuery({ queryKey: ['/product-units'], queryFn: async () => (await api.get<Simple[]>('/product-units')).data });
    const { data: categories } = useQuery({ queryKey: ['/product-categories'], queryFn: async () => (await api.get<Simple[]>('/product-categories')).data });
    const [form, setForm] = useState<Record<string, string | boolean | number | undefined> | null>(null);
    const [importing, setImporting] = useState(false);

    const edit = (p?: Product) => {
        setErrors({});
        setForm(
            p
                ? { id: p.id, code: p.code, name: p.name, name_km: p.name_km ?? '', brand_id: p.brand_id ? String(p.brand_id) : '', product_unit_id: String(p.product_unit_id), product_category_id: p.product_category_id ? String(p.product_category_id) : '', default_purchase_price: p.default_purchase_price ?? '', is_active: p.is_active }
                : { code: '', name: '', name_km: '', brand_id: '', product_unit_id: String(units?.[0]?.id ?? ''), product_category_id: '', default_purchase_price: '', is_active: true },
        );
    };
    const f = (k: string) => String(form?.[k] ?? '');

    return (
        <>
            <div className="mb-4 flex flex-wrap items-start justify-between gap-2">
                <div className="grid flex-1 grid-cols-2 gap-2 sm:flex sm:flex-none">
                    <Input placeholder={t('common.search')} value={filters.search} onChange={(e) => { setFilters({ ...filters, search: e.target.value }); setPage(1); }} className="sm:w-56" />
                    <BrandSelect value={filters.brand_id} onChange={(v) => { setFilters({ ...filters, brand_id: v }); setPage(1); }} className="sm:w-44" />
                </div>
                <div className="flex gap-2">
                    <Button variant="secondary" onClick={() => download('/products/import-template').catch((e) => toast.error(errorMessage(e)))}>
                        <FileDown /> Template
                    </Button>
                    <Button variant="secondary" onClick={() => setImporting(true)}>
                        <Upload /> Import
                    </Button>
                    <Button onClick={() => edit()}>
                        <Plus /> {t('common.new')}
                    </Button>
                </div>
            </div>
            <ImportDialog open={importing} onOpenChange={setImporting} units={units ?? []} />
            <Card>
                {list.isLoading ? (
                    <Skeleton className="m-5 h-48" />
                ) : !rows.length ? (
                    <EmptyState title={t('common.noData')} description={lookups?.brands.length ? undefined : 'Create a brand first.'} />
                ) : (
                    <>
                        <Table>
                            <thead>
                                <tr>
                                    <Th>{t('common.code')}</Th>
                                    <Th>{t('common.name')}</Th>
                                    <Th>{t('common.brand')}</Th>
                                    <Th>Category</Th>
                                    <Th>{t('common.unit')}</Th>
                                    <Th className="text-right">{t('common.price')}</Th>
                                    <Th>{t('common.status')}</Th>
                                    <Th />
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((p) => (
                                    <Tr key={p.id}>
                                        <Td className="font-mono text-xs">{p.code}</Td>
                                        <Td>
                                            <div className="font-medium">{p.name}</div>
                                            {p.name_km && <div className="text-xs text-muted">{p.name_km}</div>}
                                        </Td>
                                        <Td className={p.brand ? '' : 'text-muted'}>{p.brand?.name ?? '—'}</Td>
                                        <Td className="text-muted">{p.category?.name ?? '—'}</Td>
                                        <Td className="text-muted">{p.unit?.name}</Td>
                                        <Td className="text-right tabular">{fmt(p.default_purchase_price)}</Td>
                                        <Td>{p.is_active ? <Badge tone="success">{t('common.active')}</Badge> : <Badge>{t('common.inactive')}</Badge>}</Td>
                                        <Td>
                                            <RowActions label={p.name} onEdit={() => edit(p)} onDelete={() => remove.mutate(p.id)} />
                                        </Td>
                                    </Tr>
                                ))}
                            </tbody>
                        </Table>
                        {pagination && <Pagination page={pagination.page} lastPage={pagination.last} total={pagination.total} onPage={setPage} />}
                    </>
                )}
            </Card>
            <Dialog
                open={!!form}
                onOpenChange={(v) => !v && setForm(null)}
                title={form?.id ? t('common.edit') : t('common.new')}
                size="lg"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setForm(null)}>{t('common.cancel')}</Button>
                        <Button
                            loading={save.isPending}
                            onClick={() =>
                                form &&
                                save.mutate(
                                    { ...form, brand_id: f('brand_id') || null, product_category_id: f('product_category_id') || null, default_purchase_price: f('default_purchase_price') || null } as never,
                                    { onSuccess: () => setForm(null) },
                                )
                            }
                        >
                            {t('common.save')}
                        </Button>
                    </>
                }
            >
                {form && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={t('common.code')} error={errors.code}>
                            <Input value={f('code')} onChange={(e) => setForm({ ...form, code: e.target.value })} />
                        </Field>
                        <Field label={t('common.brand')} error={errors.brand_id}>
                            <Select value={f('brand_id')} onChange={(e) => setForm({ ...form, brand_id: e.target.value })}>
                                <option value="">No brand</option>
                                {allBrands?.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                            </Select>
                        </Field>
                        <Field label={t('common.name')} error={errors.name}>
                            <Input value={f('name')} onChange={(e) => setForm({ ...form, name: e.target.value })} />
                        </Field>
                        <Field label={t('common.nameKm')}>
                            <Input value={f('name_km')} onChange={(e) => setForm({ ...form, name_km: e.target.value })} />
                        </Field>
                        <Field label={t('common.unit')} error={errors.product_unit_id}>
                            <Select value={f('product_unit_id')} onChange={(e) => setForm({ ...form, product_unit_id: e.target.value })}>
                                {units?.map((u) => <option key={u.id} value={u.id}>{u.name}</option>)}
                            </Select>
                        </Field>
                        <Field label="Category">
                            <Select value={f('product_category_id')} onChange={(e) => setForm({ ...form, product_category_id: e.target.value })}>
                                <option value="">—</option>
                                {categories?.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                            </Select>
                        </Field>
                        <Field label={t('common.price')} error={errors.default_purchase_price} hint="Pre-filled on new report lines; staff can change it.">
                            <Input type="number" min="0" step="any" value={f('default_purchase_price')} onChange={(e) => setForm({ ...form, default_purchase_price: e.target.value })} />
                        </Field>
                        <div className="flex items-end pb-2">
                            <Checkbox label={t('common.active')} checked={!!form.is_active} onChange={(v) => setForm({ ...form, is_active: v })} />
                        </div>
                    </div>
                )}
            </Dialog>
        </>
    );
}

interface ImportResult {
    ok: boolean;
    created: number;
    updated: number;
    skipped: number;
    errors: { row: number; message: string }[];
}

/** Upload an Excel/CSV file with NAME and SKU. Nothing is imported if any row is invalid. */
function ImportDialog({ open, onOpenChange, units }: { open: boolean; onOpenChange: (v: boolean) => void; units: Simple[] }) {
    const { t } = useI18n();
    const qc = useQueryClient();
    const [file, setFile] = useState<File | null>(null);
    const [unitId, setUnitId] = useState('');
    const [updateExisting, setUpdateExisting] = useState(false);
    const [result, setResult] = useState<ImportResult | null>(null);

    const unit = unitId || String(units.find((u) => u.name === 'Piece')?.id ?? units[0]?.id ?? '');

    const run = useMutation({
        mutationFn: async () => {
            const fd = new FormData();
            fd.append('file', file!);
            fd.append('product_unit_id', unit);
            fd.append('update_existing', updateExisting ? '1' : '0');
            try {
                return (await api.post<ImportResult>('/products/import', fd)).data;
            } catch (e) {
                const data = (e as { response?: { data?: ImportResult & { errors?: unknown } } }).response?.data;
                // Row errors come back as a 422 with the same result shape; other failures are rethrown.
                if (data && Array.isArray(data.errors)) return data;
                throw e;
            }
        },
        onSuccess: (r) => {
            setResult(r);
            if (r.ok) {
                toast.success(`Imported: ${r.created} new, ${r.updated} updated`);
                qc.invalidateQueries({ queryKey: ['/products'] });
                qc.invalidateQueries({ queryKey: ['all-brands'] });
                qc.invalidateQueries({ queryKey: ['lookups'] });
            }
        },
        onError: (e) => toast.error(errorMessage(e)),
    });

    const close = (v: boolean) => {
        if (!v) {
            setFile(null);
            setResult(null);
        }
        onOpenChange(v);
    };

    return (
        <Dialog
            open={open}
            onOpenChange={close}
            title="Import products"
            description="Excel (.xlsx) or CSV with the columns NAME and SKU."
            size="lg"
            footer={
                result?.ok ? (
                    <Button onClick={() => close(false)}>{t('common.close')}</Button>
                ) : (
                    <>
                        <Button variant="secondary" onClick={() => close(false)}>
                            {t('common.cancel')}
                        </Button>
                        <Button disabled={!file || !unit} loading={run.isPending} onClick={() => run.mutate()}>
                            <Upload /> Import
                        </Button>
                    </>
                )
            }
        >
            {result?.ok ? (
                <div className="flex flex-col items-center gap-3 py-4 text-center">
                    <CheckCircle2 className="size-10 text-success" strokeWidth={1.5} />
                    <div className="text-base font-semibold">Import complete</div>
                    <div className="grid w-full max-w-sm grid-cols-3 gap-2">
                        {[
                            ['Created', result.created],
                            ['Updated', result.updated],
                            ['Skipped', result.skipped],
                        ].map(([l, n]) => (
                            <div key={l} className="rounded-xl bg-surface-2 py-3">
                                <div className="tabular text-xl font-semibold">{n}</div>
                                <div className="text-xs text-muted">{l}</div>
                            </div>
                        ))}
                    </div>
                    <p className="text-[13px] text-muted">Products were added without a brand — assign one with Edit when needed.</p>
                </div>
            ) : (
                <div className="space-y-4">
                    <ol className="space-y-1 text-[13px] text-muted">
                        <li>
                            1.{' '}
                            <button className="text-primary hover:underline cursor-pointer" onClick={() => download('/products/import-template').catch((e) => toast.error(errorMessage(e)))}>
                                Download the template
                            </button>{' '}
                            and fill one product per row.
                        </li>
                        <li>2. SKU becomes the product code. Brand is optional and can be set later with Edit.</li>
                        <li>3. If any row has a problem, nothing is imported and the rows are listed below.</li>
                    </ol>

                    <label className="flex cursor-pointer flex-col items-center justify-center gap-1 rounded-xl border border-dashed border-line-strong px-4 py-6 text-center hover:bg-surface-2">
                        <FileDown className="size-6 text-muted" strokeWidth={1.5} />
                        <span className="text-sm font-medium">{file ? file.name : 'Choose a file'}</span>
                        <span className="text-xs text-muted">.xlsx or .csv, up to 5,000 rows</span>
                        <input
                            type="file"
                            accept=".xlsx,.csv"
                            hidden
                            onChange={(e) => {
                                setFile(e.target.files?.[0] ?? null);
                                setResult(null);
                                e.target.value = '';
                            }}
                        />
                    </label>

                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label="Unit for new products">
                            <Select value={unit} onChange={(e) => setUnitId(e.target.value)}>
                                {units.map((u) => (
                                    <option key={u.id} value={u.id}>
                                        {u.name}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <div className="sm:col-span-2">
                            <Checkbox label="Update the name of products whose SKU already exists" checked={updateExisting} onChange={setUpdateExisting} />
                        </div>
                    </div>

                    {result && !result.ok && (
                        <div className="overflow-hidden rounded-xl border border-danger/40">
                            <div className="bg-danger-soft px-4 py-2 text-[13px] font-medium text-danger">
                                Nothing was imported — fix {result.errors.length} problem{result.errors.length > 1 ? 's' : ''} and upload again.
                            </div>
                            <div className="max-h-56 overflow-y-auto">
                                <Table>
                                    <tbody>
                                        {result.errors.map((e, i) => (
                                            <Tr key={i}>
                                                <Td className="w-20 text-muted">Row {e.row}</Td>
                                                <Td className="whitespace-normal">{e.message}</Td>
                                            </Tr>
                                        ))}
                                    </tbody>
                                </Table>
                            </div>
                        </div>
                    )}
                </div>
            )}
        </Dialog>
    );
}

function SimpleTab({ url, withSymbol }: { url: string; withSymbol?: boolean }) {
    const { t } = useI18n();
    const { list, rows, save, remove, errors, setErrors } = useResource<Simple>(url);
    const [form, setForm] = useState<{ id?: number; name: string; name_km: string; symbol: string; is_active: boolean } | null>(null);

    return (
        <>
            <FilterBar>
                <div className="flex-1" />
                <Button onClick={() => { setErrors({}); setForm({ name: '', name_km: '', symbol: '', is_active: true }); }}>
                    <Plus /> {t('common.new')}
                </Button>
            </FilterBar>
            <Card>
                {list.isLoading ? (
                    <Skeleton className="m-5 h-32" />
                ) : !rows.length ? (
                    <EmptyState title={t('common.noData')} />
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th>{t('common.name')}</Th>
                                <Th>{t('common.nameKm')}</Th>
                                {withSymbol && <Th>Symbol</Th>}
                                <Th className="text-right">{t('nav.products')}</Th>
                                <Th>{t('common.status')}</Th>
                                <Th />
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((r) => (
                                <Tr key={r.id}>
                                    <Td className="font-medium">{r.name}</Td>
                                    <Td>{r.name_km}</Td>
                                    {withSymbol && <Td className="text-muted">{r.symbol}</Td>}
                                    <Td className="text-right tabular">{r.products_count}</Td>
                                    <Td>{r.is_active ? <Badge tone="success">{t('common.active')}</Badge> : <Badge>{t('common.inactive')}</Badge>}</Td>
                                    <Td>
                                        <RowActions
                                            label={r.name}
                                            onEdit={() => { setErrors({}); setForm({ id: r.id, name: r.name, name_km: r.name_km ?? '', symbol: r.symbol ?? '', is_active: r.is_active }); }}
                                            onDelete={() => remove.mutate(r.id)}
                                        />
                                    </Td>
                                </Tr>
                            ))}
                        </tbody>
                    </Table>
                )}
            </Card>
            <Dialog
                open={!!form}
                onOpenChange={(v) => !v && setForm(null)}
                title={form?.id ? t('common.edit') : t('common.new')}
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setForm(null)}>{t('common.cancel')}</Button>
                        <Button loading={save.isPending} onClick={() => form && save.mutate(form, { onSuccess: () => setForm(null) })}>{t('common.save')}</Button>
                    </>
                }
            >
                {form && (
                    <div className="space-y-4">
                        <Field label={t('common.name')} error={errors.name}>
                            <Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
                        </Field>
                        <Field label={t('common.nameKm')}>
                            <Input value={form.name_km} onChange={(e) => setForm({ ...form, name_km: e.target.value })} />
                        </Field>
                        {withSymbol && (
                            <Field label="Symbol">
                                <Input value={form.symbol} onChange={(e) => setForm({ ...form, symbol: e.target.value })} />
                            </Field>
                        )}
                        <Checkbox label={t('common.active')} checked={form.is_active} onChange={(v) => setForm({ ...form, is_active: v })} />
                    </div>
                )}
            </Dialog>
        </>
    );
}

export default function ProductsPage() {
    const { t } = useI18n();
    const [tab, setTab] = useState<'products' | 'categories' | 'units'>('products');
    return (
        <>
            <PageHeader
                title={t('products.title')}
                actions={
                    <Segmented
                        value={tab}
                        onChange={setTab}
                        options={[
                            { value: 'products', label: t('nav.products') },
                            { value: 'categories', label: 'Categories' },
                            { value: 'units', label: 'Units' },
                        ]}
                    />
                }
            />
            {tab === 'products' && <ProductsTab />}
            {tab === 'categories' && <SimpleTab url="/product-categories" />}
            {tab === 'units' && <SimpleTab url="/product-units" withSymbol />}
        </>
    );
}

import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Checkbox, Field, Input } from '@/components/ui/form';
import { EmptyState, FilterBar, PageHeader, Pagination, Skeleton } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { useLookups } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import { ChipSelect, RowActions, useResource } from './crud';

interface Brand {
    id: number;
    code: string;
    name: string;
    description: string | null;
    is_active: boolean;
    products_count: number;
    branches: { id: number; name: string }[];
}

const empty = { code: '', name: '', description: '', is_active: true, branch_ids: [] as number[] };

export default function BrandsPage() {
    const { t } = useI18n();
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const { list, rows, pagination, save, remove, errors, setErrors } = useResource<Brand>('/brands', { search }, page);
    const { data: lookups } = useLookups();
    const [form, setForm] = useState<(typeof empty & { id?: number }) | null>(null);

    const edit = (b?: Brand) => {
        setErrors({});
        setForm(b ? { id: b.id, code: b.code, name: b.name, description: b.description ?? '', is_active: b.is_active, branch_ids: b.branches.map((x) => x.id) } : { ...empty });
    };

    return (
        <>
            <PageHeader title={t('brands.title')} actions={<Button onClick={() => edit()}><Plus /> {t('common.new')}</Button>} />
            <FilterBar>
                <Input placeholder={t('common.search')} value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} className="sm:w-64" />
            </FilterBar>
            <Card>
                {list.isLoading ? (
                    <Skeleton className="m-5 h-48" />
                ) : !rows.length ? (
                    <EmptyState title={t('common.noData')} />
                ) : (
                    <>
                        <Table>
                            <thead>
                                <tr>
                                    <Th>{t('common.code')}</Th>
                                    <Th>{t('common.name')}</Th>
                                    <Th>{t('nav.branches')}</Th>
                                    <Th className="text-right">{t('nav.products')}</Th>
                                    <Th>{t('common.status')}</Th>
                                    <Th />
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((b) => (
                                    <Tr key={b.id}>
                                        <Td className="font-mono text-xs">{b.code}</Td>
                                        <Td>
                                            <div className="font-medium">{b.name}</div>
                                            {b.description && <div className="text-xs text-muted">{b.description}</div>}
                                        </Td>
                                        <Td className="max-w-64 truncate text-muted">{b.branches.map((x) => x.name).join(', ') || '—'}</Td>
                                        <Td className="text-right tabular">{b.products_count}</Td>
                                        <Td>{b.is_active ? <Badge tone="success">{t('common.active')}</Badge> : <Badge>{t('common.inactive')}</Badge>}</Td>
                                        <Td>
                                            <RowActions label={b.name} onEdit={() => edit(b)} onDelete={() => remove.mutate(b.id)} />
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
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setForm(null)}>{t('common.cancel')}</Button>
                        <Button loading={save.isPending} onClick={() => form && save.mutate(form, { onSuccess: () => setForm(null) })}>{t('common.save')}</Button>
                    </>
                }
            >
                {form && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={t('common.code')} error={errors.code}>
                            <Input value={form.code} onChange={(e) => setForm({ ...form, code: e.target.value.toUpperCase() })} />
                        </Field>
                        <Field label={t('common.name')} error={errors.name}>
                            <Input value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} />
                        </Field>
                        <Field label="Description" className="sm:col-span-2">
                            <Input value={form.description} onChange={(e) => setForm({ ...form, description: e.target.value })} />
                        </Field>
                        <Field label={t('nav.branches')} hint="Branches allowed to report this brand." className="sm:col-span-2">
                            <ChipSelect options={(lookups?.branches ?? []).map((b) => ({ id: b.id, label: b.name }))} value={form.branch_ids} onChange={(v) => setForm({ ...form, branch_ids: v })} />
                        </Field>
                        <Checkbox label={t('common.active')} checked={form.is_active} onChange={(v) => setForm({ ...form, is_active: v })} />
                    </div>
                )}
            </Dialog>
        </>
    );
}

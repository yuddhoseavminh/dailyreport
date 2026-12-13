import { useQuery } from '@tanstack/react-query';
import { Plus } from 'lucide-react';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Checkbox, Field, Input } from '@/components/ui/form';
import { EmptyState, FilterBar, PageHeader, Pagination, Skeleton } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { api } from '@/lib/api';
import { useI18n } from '@/lib/i18n';
import { ChipSelect, RowActions, useResource } from './crud';

interface Branch {
    id: number;
    code: string;
    name: string;
    name_km: string | null;
    address: string | null;
    phone: string | null;
    is_active: boolean;
    reports_count: number;
    telegram_groups_count: number;
    brands: { id: number; name: string }[];
    users: { id: number; name: string }[];
}

const empty = { code: '', name: '', name_km: '', address: '', phone: '', is_active: true, brand_ids: [] as number[], user_ids: [] as number[] };

export default function BranchesPage() {
    const { t } = useI18n();
    const [search, setSearch] = useState('');
    const [page, setPage] = useState(1);
    const { list, rows, pagination, save, remove, errors, setErrors } = useResource<Branch>('/branches', { search }, page);
    const [form, setForm] = useState<(typeof empty & { id?: number }) | null>(null);

    const { data: brands } = useQuery({ queryKey: ['all-brands'], queryFn: async () => (await api.get('/brands', { params: { per_page: 500 } })).data.data as { id: number; name: string }[] });
    const { data: users } = useQuery({
        queryKey: ['all-users'],
        queryFn: async () => (await api.get('/users', { params: { per_page: 500 } })).data.data as { id: number; name: string; role: { name: string } | null }[],
        retry: false,
    });

    const edit = (b?: Branch) => {
        setErrors({});
        setForm(
            b
                ? { id: b.id, code: b.code, name: b.name, name_km: b.name_km ?? '', address: b.address ?? '', phone: b.phone ?? '', is_active: b.is_active, brand_ids: b.brands.map((x) => x.id), user_ids: b.users.map((x) => x.id) }
                : { ...empty },
        );
    };

    return (
        <>
            <PageHeader
                title={t('branches.title')}
                actions={
                    <Button onClick={() => edit()}>
                        <Plus /> {t('common.new')}
                    </Button>
                }
            />
            <FilterBar>
                <Input placeholder={t('common.search')} value={search} onChange={(e) => { setSearch(e.target.value); setPage(1); }} className="sm:w-64" />
            </FilterBar>
            <Card>
                {list.isLoading ? (
                    <Skeleton className="m-5 h-48" />
                ) : !rows.length ? (
                    <EmptyState title={t('common.noData')} action={<Button onClick={() => edit()}><Plus /> {t('common.new')}</Button>} />
                ) : (
                    <>
                        <Table>
                            <thead>
                                <tr>
                                    <Th>{t('common.code')}</Th>
                                    <Th>{t('common.name')}</Th>
                                    <Th>{t('nav.brands')}</Th>
                                    <Th>{t('nav.users')}</Th>
                                    <Th className="text-right">Reports</Th>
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
                                            {b.name_km && <div className="text-xs text-muted">{b.name_km}</div>}
                                        </Td>
                                        <Td className="max-w-56 truncate text-muted">{b.brands.length ? b.brands.map((x) => x.name).join(', ') : 'All brands'}</Td>
                                        <Td className="text-muted">{b.users.length}</Td>
                                        <Td className="text-right tabular">{b.reports_count}</Td>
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
                size="lg"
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
                        <Field label={t('common.nameKm')} error={errors.name_km}>
                            <Input value={form.name_km} onChange={(e) => setForm({ ...form, name_km: e.target.value })} />
                        </Field>
                        <Field label="Phone" error={errors.phone}>
                            <Input value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} />
                        </Field>
                        <Field label="Address" error={errors.address} className="sm:col-span-2">
                            <Input value={form.address} onChange={(e) => setForm({ ...form, address: e.target.value })} />
                        </Field>
                        <Field label={t('nav.brands')} hint="Leave empty to allow every brand." className="sm:col-span-2">
                            <ChipSelect options={(brands ?? []).map((b) => ({ id: b.id, label: b.name }))} value={form.brand_ids} onChange={(v) => setForm({ ...form, brand_ids: v })} />
                        </Field>
                        {users && (
                            <Field label={t('nav.users')} hint="Users assigned here can only see this branch's data." className="sm:col-span-2">
                                <ChipSelect options={users.map((u) => ({ id: u.id, label: `${u.name}${u.role ? ` · ${u.role.name}` : ''}` }))} value={form.user_ids} onChange={(v) => setForm({ ...form, user_ids: v })} />
                            </Field>
                        )}
                        <Checkbox label={t('common.active')} checked={form.is_active} onChange={(v) => setForm({ ...form, is_active: v })} />
                    </div>
                )}
            </Dialog>
        </>
    );
}

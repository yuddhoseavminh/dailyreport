import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Eye, EyeOff, Plus } from 'lucide-react';
import { Fragment, useState } from 'react';
import { Link } from 'react-router-dom';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Checkbox, Field, Input, Segmented, Select } from '@/components/ui/form';
import { EmptyState, FilterBar, PageHeader, Pagination, Skeleton } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { api, errorMessage } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useI18n } from '@/lib/i18n';
import { fmtDateTime } from '@/lib/utils';
import { ChipSelect, RowActions, useResource } from './crud';

interface UserRow {
    id: number;
    name: string;
    username: string | null;
    email: string | null;
    phone: string | null;
    locale: string;
    is_active: boolean;
    all_branches: boolean;
    last_login_at: string | null;
    role_id: number;
    role: { id: number; slug: string; name: string } | null;
    branches: { id: number; code: string; name: string }[];
}

interface Role {
    id: number;
    slug: string;
    name: string;
    description: string;
    users_count: number;
    permissions: string[];
}

interface RolesResponse {
    roles: Role[];
    permissions: { id: number; slug: string; name: string; group: string }[];
}

/** Chip id for "All branches"; real branch ids start at 1. */
const ALL_BRANCHES = 0;

function useRoles() {
    return useQuery({ queryKey: ['roles'], queryFn: async () => (await api.get<RolesResponse>('/roles')).data });
}

function UsersTab() {
    const { t } = useI18n();
    const [filters, setFilters] = useState({ search: '', role_id: '', branch_id: '' });
    const [page, setPage] = useState(1);
    const { list, rows, pagination, save, remove, errors, setErrors } = useResource<UserRow>('/users', filters, page);
    const { data: roles } = useRoles();
    const { data: branches } = useQuery({ queryKey: ['all-branches'], queryFn: async () => (await api.get('/branches', { params: { per_page: 500 } })).data.data as { id: number; name: string }[] });
    const [form, setForm] = useState<Record<string, unknown> | null>(null);

    const [showPassword, setShowPassword] = useState(false);

    const edit = (u?: UserRow) => {
        setShowPassword(false);
        setErrors({});
        setForm(
            u
                ? { id: u.id, name: u.name, username: u.username ?? '', email: u.email ?? '', phone: u.phone ?? '', role_id: String(u.role_id), is_active: u.is_active, locale: u.locale, all_branches: u.all_branches, branch_ids: u.branches.map((b) => b.id), password: '' }
                : { name: '', username: '', role_id: String(roles?.roles.find((r) => r.slug === 'staff')?.id ?? ''), is_active: true, all_branches: false, branch_ids: [], password: '' },
        );
    };
    const s = (k: string) => String(form?.[k] ?? '');
    const role = roles?.roles.find((r) => String(r.id) === s('role_id'));
    const isSuperAdmin = role?.slug === 'super_admin';
    // "All branches" is the first chip; picking it clears single branches and the other way round.
    const chooseBranches = (ids: number[]) => {
        const all = ids.includes(ALL_BRANCHES) && !form?.all_branches;
        setForm({ ...form, all_branches: all, branch_ids: all ? [] : ids.filter((id) => id !== ALL_BRANCHES) });
    };

    return (
        <>
            <FilterBar>
                <Input placeholder={t('common.search')} value={filters.search} onChange={(e) => { setFilters({ ...filters, search: e.target.value }); setPage(1); }} className="sm:w-56" />
                <Select value={filters.role_id} onChange={(e) => { setFilters({ ...filters, role_id: e.target.value }); setPage(1); }} aria-label="Role">
                    <option value="">All roles</option>
                    {roles?.roles.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
                </Select>
                <Select value={filters.branch_id} onChange={(e) => { setFilters({ ...filters, branch_id: e.target.value }); setPage(1); }} aria-label={t('common.branch')}>
                    <option value="">{t('common.allBranches')}</option>
                    {branches?.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                </Select>
                <div className="flex-1" />
                <Button onClick={() => edit()}><Plus /> {t('common.new')}</Button>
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
                                    <Th>{t('common.name')}</Th>
                                    <Th>Role</Th>
                                    <Th>{t('nav.branches')}</Th>
                                    <Th>Last login</Th>
                                    <Th>{t('common.status')}</Th>
                                    <Th />
                                </tr>
                            </thead>
                            <tbody>
                                {rows.map((u) => (
                                    <Tr key={u.id}>
                                        <Td>
                                            <div className="font-medium">{u.name}</div>
                                            <div className="text-xs text-muted">{[u.username && `ID: ${u.username}`, u.email].filter(Boolean).join(' · ')}</div>
                                        </Td>
                                        <Td><Badge tone="primary">{u.role?.name ?? '—'}</Badge></Td>
                                        <Td className="max-w-60 truncate text-muted">{u.all_branches || u.role?.slug === 'super_admin' ? t('common.allBranches') : u.branches.map((b) => b.name).join(', ') || '—'}</Td>
                                        <Td className="whitespace-nowrap text-muted">{fmtDateTime(u.last_login_at)}</Td>
                                        <Td>{u.is_active ? <Badge tone="success">{t('common.active')}</Badge> : <Badge>{t('common.inactive')}</Badge>}</Td>
                                        <Td><RowActions label={u.name} onEdit={() => edit(u)} onDelete={() => remove.mutate(u.id)} /></Td>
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
                title={form?.id ? t('users.edit') : t('users.new')}
                size="lg"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setForm(null)}>{t('common.cancel')}</Button>
                        <Button loading={save.isPending} onClick={() => form && save.mutate(form as never, { onSuccess: () => setForm(null) })}>{t('common.save')}</Button>
                    </>
                }
            >
                {form && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={t('common.name')} error={errors.name}>
                            <Input autoFocus autoComplete="off" value={s('name')} onChange={(e) => setForm({ ...form, name: e.target.value })} />
                        </Field>
                        <Field label={t('users.id')} error={errors.username} hint={t('users.idHint')}>
                            <Input autoComplete="off" autoCapitalize="none" value={s('username')} onChange={(e) => setForm({ ...form, username: e.target.value })} />
                        </Field>
                        <Field label={t('auth.password')} error={errors.password} hint={form.id ? t('users.passwordKeep') : isSuperAdmin ? t('users.passwordHintAdmin') : t('users.passwordHint')}>
                            <div className="relative">
                                <Input type={showPassword ? 'text' : 'password'} autoComplete="new-password" className="pr-10" value={s('password')} onChange={(e) => setForm({ ...form, password: e.target.value })} />
                                <button
                                    type="button"
                                    className="absolute inset-y-0 right-0 flex w-10 cursor-pointer items-center justify-center text-muted hover:text-fg"
                                    onClick={() => setShowPassword(!showPassword)}
                                    aria-label={showPassword ? t('users.hidePassword') : t('users.showPassword')}
                                >
                                    {showPassword ? <EyeOff className="size-4" /> : <Eye className="size-4" />}
                                </button>
                            </div>
                        </Field>
                        <Field label={t('users.role')} error={errors.role_id} hint={role?.description}>
                            <Select value={s('role_id')} onChange={(e) => setForm({ ...form, role_id: e.target.value })}>
                                {roles?.roles.map((r) => <option key={r.id} value={r.id}>{r.name}</option>)}
                            </Select>
                        </Field>
                        <div className="space-y-1.5 sm:col-span-2">
                            <div className="text-[13px] font-medium text-fg/80">{t('common.branch')}</div>
                            {isSuperAdmin ? (
                                <p className="text-sm text-muted">{t('users.allBranches')}</p>
                            ) : (
                                <>
                                    <ChipSelect
                                        options={[{ id: ALL_BRANCHES, label: t('common.allBranches') }, ...(branches ?? []).map((b) => ({ id: b.id, label: b.name }))]}
                                        value={form.all_branches ? [ALL_BRANCHES] : (form.branch_ids as number[])}
                                        onChange={chooseBranches}
                                    />
                                    {errors.branch_ids ? (
                                        <p className="text-xs text-danger">{errors.branch_ids[0]}</p>
                                    ) : branches?.length === 0 ? (
                                        <p className="text-xs text-muted">{t('users.noBranches')} <Link to="/branches" className="font-medium text-primary hover:underline">{t('branches.title')}</Link></p>
                                    ) : (
                                        <p className="text-xs text-muted">{t('users.branchHint')}</p>
                                    )}
                                </>
                            )}
                        </div>
                        {!!form.id && (
                            <>
                                <Field label="Email" error={errors.email}><Input type="email" value={s('email')} onChange={(e) => setForm({ ...form, email: e.target.value })} /></Field>
                                <Field label="Phone" error={errors.phone}><Input value={s('phone')} onChange={(e) => setForm({ ...form, phone: e.target.value })} /></Field>
                                <Field label="Language">
                                    <Select value={s('locale')} onChange={(e) => setForm({ ...form, locale: e.target.value })}>
                                        <option value="en">English</option>
                                        <option value="km">ខ្មែរ</option>
                                    </Select>
                                </Field>
                                <div className="flex items-end pb-2">
                                    <Checkbox label={t('common.active')} checked={!!form.is_active} onChange={(v) => setForm({ ...form, is_active: v })} />
                                </div>
                            </>
                        )}
                    </div>
                )}
            </Dialog>
        </>
    );
}

function RolesTab() {
    const { data } = useRoles();
    const { user } = useAuth();
    const qc = useQueryClient();
    const editable = user?.role?.slug === 'super_admin';
    const update = useMutation({
        mutationFn: async ({ role, permissions }: { role: Role; permissions: string[] }) => api.put(`/roles/${role.id}`, { permissions }),
        onSuccess: () => {
            qc.invalidateQueries({ queryKey: ['roles'] });
            toast.success('Saved');
        },
        onError: (e) => toast.error(errorMessage(e)),
    });

    if (!data) return <Skeleton className="h-64" />;
    const groups = [...new Set(data.permissions.map((p) => p.group))];

    return (
        <Card>
            <CardHeader title="Role permissions" description={editable ? 'Changes apply immediately. Super Admin always has every permission.' : 'Only a Super Admin can change permissions.'} divider />
            <div>
                <Table>
                    <thead>
                        <tr>
                            <Th>Permission</Th>
                            {data.roles.map((r) => <Th key={r.id} className="text-center">{r.name}<div className="font-normal normal-case">{r.users_count} users</div></Th>)}
                        </tr>
                    </thead>
                    <tbody>
                        {groups.map((g) => (
                            <Fragment key={g}>
                                <tr><td colSpan={data.roles.length + 1} className="border-b border-line bg-surface-2 px-4 py-1.5 text-xs font-semibold text-muted uppercase">{g}</td></tr>
                                {data.permissions.filter((p) => p.group === g).map((p) => (
                                    <Tr key={p.slug}>
                                        <Td>{p.name}<div className="font-mono text-[11px] text-muted">{p.slug}</div></Td>
                                        {data.roles.map((r) => {
                                            const on = r.slug === 'super_admin' || r.permissions.includes(p.slug);
                                            return (
                                                <Td key={r.id} className="text-center">
                                                    <input
                                                        type="checkbox"
                                                        className="size-4 accent-[var(--primary)]"
                                                        checked={on}
                                                        disabled={!editable || r.slug === 'super_admin' || update.isPending}
                                                        onChange={() => update.mutate({ role: r, permissions: on ? r.permissions.filter((x) => x !== p.slug) : [...r.permissions, p.slug] })}
                                                        aria-label={`${r.name} ${p.name}`}
                                                    />
                                                </Td>
                                            );
                                        })}
                                    </Tr>
                                ))}
                            </Fragment>
                        ))}
                    </tbody>
                </Table>
            </div>
        </Card>
    );
}

export default function UsersPage() {
    const { t } = useI18n();
    const [tab, setTab] = useState<'users' | 'roles'>('users');
    return (
        <>
            <PageHeader title={t('users.title')} actions={<Segmented value={tab} onChange={setTab} options={[{ value: 'users', label: t('nav.users') }, { value: 'roles', label: 'Roles & permissions' }]} />} />
            {tab === 'users' ? <UsersTab /> : <RolesTab />}
        </>
    );
}

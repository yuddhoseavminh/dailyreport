import { keepPreviousData, useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { Badge } from '@/components/ui/badge';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Input } from '@/components/ui/form';
import { EmptyState, FilterBar, PageHeader, Pagination, Skeleton } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { api, clean } from '@/lib/api';
import { useFilters } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import { fmtDateTime } from '@/lib/utils';

interface Audit {
    id: number;
    action: string;
    auditable_type: string | null;
    auditable_id: number | null;
    description: string | null;
    old_values: Record<string, unknown> | null;
    new_values: Record<string, unknown> | null;
    ip_address: string | null;
    created_at: string;
    user: { name: string } | null;
    branch: { name: string } | null;
}

const tone = (action: string) =>
    action.includes('deleted') || action.includes('rejected') || action.includes('correction')
        ? 'danger'
        : action.includes('approved') || action.includes('created')
          ? 'success'
          : action.includes('updated') || action.includes('submitted')
            ? 'warning'
            : 'neutral';

export default function AuditLogsPage() {
    const { t } = useI18n();
    const { filters, set, page, setPage } = useFilters({ action: '', from: '', to: '' });
    const [open, setOpen] = useState<Audit | null>(null);
    const { data, isLoading } = useQuery({
        queryKey: ['audit', filters, page],
        queryFn: async () => (await api.get('/audit-logs', { params: { ...clean(filters), page } })).data,
        placeholderData: keepPreviousData,
    });

    return (
        <>
            <PageHeader title={t('audit.title')} description="Every change to reports, master data, users and settings." />
            <FilterBar>
                <Input placeholder="Action (e.g. report.)" value={filters.action} onChange={(e) => set('action', e.target.value)} className="sm:w-56" />
                <Input type="date" value={filters.from} onChange={(e) => set('from', e.target.value)} aria-label={t('common.from')} />
                <Input type="date" value={filters.to} onChange={(e) => set('to', e.target.value)} aria-label={t('common.to')} />
            </FilterBar>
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
                                    <Th>Time</Th>
                                    <Th>User</Th>
                                    <Th>Action</Th>
                                    <Th>Record</Th>
                                    <Th>{t('common.branch')}</Th>
                                    <Th>Details</Th>
                                    <Th>IP</Th>
                                </tr>
                            </thead>
                            <tbody>
                                {(data.data as Audit[]).map((a) => (
                                    <Tr key={a.id} className="cursor-pointer" onClick={() => setOpen(a)}>
                                        <Td className="whitespace-nowrap text-muted">{fmtDateTime(a.created_at)}</Td>
                                        <Td>{a.user?.name ?? 'System'}</Td>
                                        <Td><Badge tone={tone(a.action)}>{a.action}</Badge></Td>
                                        <Td className="text-muted">{a.auditable_type ? `${a.auditable_type} #${a.auditable_id}` : '—'}</Td>
                                        <Td className="text-muted">{a.branch?.name ?? '—'}</Td>
                                        <Td className="max-w-72 truncate text-xs text-muted">{a.description ?? (a.new_values ? Object.keys(a.new_values).join(', ') : '')}</Td>
                                        <Td className="font-mono text-xs text-muted">{a.ip_address}</Td>
                                    </Tr>
                                ))}
                            </tbody>
                        </Table>
                        <Pagination page={data.current_page} lastPage={data.last_page} total={data.total} onPage={setPage} />
                    </>
                )}
            </Card>
            <Dialog open={!!open} onOpenChange={(v) => !v && setOpen(null)} title={open?.action} description={open ? `${open.user?.name ?? 'System'} · ${fmtDateTime(open.created_at)}` : undefined} size="lg">
                {open && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        {(['old_values', 'new_values'] as const).map((k) => (
                            <div key={k}>
                                <div className="mb-1 text-xs font-medium text-muted">{k === 'old_values' ? 'Before' : 'After'}</div>
                                <pre className="max-h-96 overflow-auto rounded-xl bg-surface-2 p-3 text-xs">{open[k] ? JSON.stringify(open[k], null, 2) : '—'}</pre>
                            </div>
                        ))}
                    </div>
                )}
            </Dialog>
        </>
    );
}

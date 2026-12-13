import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { AlertTriangle, Bot, KeyRound, Plus, RefreshCw, Send, Zap } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Badge, StatusBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Checkbox, Field, Input, Segmented, Select } from '@/components/ui/form';
import { EmptyState, PageHeader, Pagination, Skeleton } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { api, errorMessage, validationErrors } from '@/lib/api';
import { useLookups } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import { fmtDateTime, thisMonth, today } from '@/lib/utils';
import { RowActions, useResource } from './crud';

interface Group {
    id: number;
    name: string;
    chat_id: string;
    type: 'MANAGEMENT' | 'BRANCH';
    branch_id: number | null;
    branch: { name: string } | null;
    report_types: string[];
    send_excel: boolean;
    send_pdf: boolean;
    is_active: boolean;
}

interface Log {
    id: number;
    notification_type: string;
    period: string;
    status: string;
    attempts: number;
    error: string | null;
    chat_id: string;
    sent_at: string | null;
    created_at: string;
    group: { name: string } | null;
    branch: { name: string } | null;
}

interface BotStatusData {
    configured: boolean;
    source: 'settings' | 'env' | null;
    masked_token: string | null;
    bot: { id: number; username: string; first_name: string } | null;
    error: string | null;
    stuck_pending: number;
}

function useBotStatus() {
    return useQuery({
        queryKey: ['tg-status'],
        queryFn: async () => (await api.get<BotStatusData>('/telegram/status')).data,
        refetchInterval: 15_000,
    });
}

/** Shown when deliveries sit in PENDING: the queue worker that sends them is not running. */
function QueueWarning() {
    const { data } = useBotStatus();
    if (!data?.stuck_pending) return null;
    return (
        <div className="flex items-start gap-3 rounded-xl border border-warning/40 bg-warning-soft px-4 py-3 text-[13px] text-warning">
            <AlertTriangle className="mt-0.5 size-4 shrink-0" />
            <div>
                <div className="font-semibold">
                    {data.stuck_pending} {data.stuck_pending === 1 ? 'delivery is' : 'deliveries are'} waiting to be sent
                </div>
                <div className="mt-0.5 text-fg/70">
                    Messages are sent by the background queue worker, which does not seem to be running. On the server, make sure the worker is started
                    (Supervisor, see the deployment guide) — locally, run <code className="rounded bg-surface px-1">composer run dev</code> or{' '}
                    <code className="rounded bg-surface px-1">php artisan queue:work</code>. Waiting deliveries are sent automatically once it runs.
                </div>
            </div>
        </div>
    );
}

/** Bot connection card. The token is write-only: admins can set or replace it, but it is never shown again. */
function BotStatus() {
    const qc = useQueryClient();
    const [editing, setEditing] = useState(false);
    const [token, setToken] = useState('');
    const [error, setError] = useState<string | null>(null);
    const { data, isLoading } = useBotStatus();

    const save = useMutation({
        mutationFn: async () => (await api.put<BotStatusData>('/telegram/token', { token: token.trim() })).data,
        onSuccess: (d) => {
            qc.setQueryData(['tg-status'], d);
            qc.invalidateQueries({ queryKey: ['settings'] });
            toast.success(`Connected to @${d.bot?.username}`);
            setEditing(false);
            setToken('');
        },
        onError: (e) => {
            // Telegram's own rejection is more useful than the generic field message.
            const message = errorMessage(e);
            setError(message.startsWith('Telegram') ? message : (validationErrors(e).token?.[0] ?? message));
        },
    });
    const remove = useMutation({
        mutationFn: async () => (await api.delete<BotStatusData>('/telegram/token')).data,
        onSuccess: (d) => {
            qc.setQueryData(['tg-status'], d);
            qc.invalidateQueries({ queryKey: ['settings'] });
            toast.success('Bot token removed');
        },
        onError: (e) => toast.error(errorMessage(e)),
    });

    if (isLoading) return <Skeleton className="h-28" />;
    const bot = data?.bot;

    return (
        <Card className="p-4">
            <div className="flex items-start gap-3">
                <div className={`flex size-10 shrink-0 items-center justify-center rounded-xl ${bot ? 'bg-success-soft text-success' : 'bg-danger-soft text-danger'}`}>
                    <Bot className="size-5" />
                </div>
                <div className="min-w-0 flex-1 text-sm">
                    {bot ? (
                        <>
                            <div className="font-medium">@{bot.username} connected</div>
                            <div className="mt-0.5 text-xs text-muted">
                                Token {data?.masked_token} · {data?.source === 'settings' ? 'set by an admin' : 'from the server .env file'}
                            </div>
                        </>
                    ) : (
                        <>
                            <div className="font-medium text-danger">{data?.configured ? 'Bot token rejected by Telegram' : 'Bot not connected'}</div>
                            <div className="mt-0.5 text-xs text-muted">{data?.error ?? 'Add the bot token from @BotFather, then add the bot to each Telegram group.'}</div>
                        </>
                    )}
                    <div className="mt-3 flex flex-wrap gap-2">
                        <Button
                            size="sm"
                            variant={bot ? 'secondary' : 'primary'}
                            onClick={() => {
                                setEditing(true);
                                setError(null);
                            }}
                        >
                            <KeyRound /> {data?.configured ? 'Change token' : 'Set bot token'}
                        </Button>
                        {data?.source === 'settings' && (
                            <Button size="sm" variant="ghost" className="text-danger" loading={remove.isPending} onClick={() => remove.mutate()}>
                                Remove
                            </Button>
                        )}
                    </div>
                </div>
            </div>

            <Dialog
                open={editing}
                onOpenChange={(v) => {
                    setEditing(v);
                    if (!v) setToken('');
                }}
                title="Telegram bot token"
                description="Checked with Telegram before saving. Stored encrypted on the server and never shown again."
                size="sm"
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setEditing(false)}>
                            Cancel
                        </Button>
                        <Button loading={save.isPending} disabled={token.trim().length < 20} onClick={() => save.mutate()}>
                            Verify & save
                        </Button>
                    </>
                }
            >
                <div className="space-y-3">
                    <ol className="space-y-1 text-[13px] text-muted">
                        <li>1. In Telegram, open @BotFather and send /newbot (or /token for an existing bot).</li>
                        <li>2. Copy the token it gives you and paste it below.</li>
                    </ol>
                    <Field label="Bot token" error={error ?? undefined}>
                        <Input
                            type="password"
                            autoComplete="off"
                            spellCheck={false}
                            placeholder="123456789:AA…"
                            value={token}
                            onChange={(e) => {
                                setToken(e.target.value);
                                setError(null);
                            }}
                            onKeyDown={(e) => {
                                if (e.key === 'Enter' && token.trim().length >= 20) save.mutate();
                            }}
                        />
                    </Field>
                </div>
            </Dialog>
        </Card>
    );
}

function SendNow() {
    const qc = useQueryClient();
    const [type, setType] = useState<'DAILY' | 'MONTHLY'>('DAILY');
    const [date, setDate] = useState(today());
    const [month, setMonth] = useState(thisMonth());
    const send = useMutation({
        mutationFn: async () => (await api.post('/telegram/send', type === 'DAILY' ? { type, date } : { type, month })).data as { queued: number; skipped: number },
        onSuccess: (r) => {
            toast.success(`Queued ${r.queued}, skipped ${r.skipped} (already sent).`);
            qc.invalidateQueries({ queryKey: ['tg-logs'] });
        },
        onError: (e) => toast.error(errorMessage(e)),
    });
    return (
        <Card>
            <CardHeader title="Send now" description="Runs the same job as the schedule. Periods that were already sent to a group are skipped." />
            <CardBody className="flex flex-wrap items-end gap-2">
                <Segmented value={type} onChange={setType} options={[{ value: 'DAILY', label: 'Daily' }, { value: 'MONTHLY', label: 'Monthly' }]} />
                {type === 'DAILY' ? (
                    <Input type="date" className="w-auto" value={date} max={today()} onChange={(e) => setDate(e.target.value)} />
                ) : (
                    <Input type="month" className="w-auto" value={month} max={thisMonth()} onChange={(e) => setMonth(e.target.value)} />
                )}
                <Button loading={send.isPending} onClick={() => send.mutate()}>
                    <Send /> Send
                </Button>
            </CardBody>
        </Card>
    );
}

function Groups() {
    const { t } = useI18n();
    const { data: lookups } = useLookups();
    const { list, rows, save, remove, errors, setErrors } = useResource<Group>('/telegram/groups');
    const [form, setForm] = useState<Partial<Group> | null>(null);
    const test = useMutation({
        mutationFn: async (id: number) => api.post(`/telegram/groups/${id}/test`),
        onSuccess: () => toast.success('Test message sent'),
        onError: (e) => toast.error(errorMessage(e)),
    });

    return (
        <Card>
            <CardHeader
                title="Group mapping"
                description="Management groups receive the consolidated daily report. Branch groups only ever receive their own branch."
                actions={
                    <Button size="sm" onClick={() => { setErrors({}); setForm({ type: 'BRANCH', report_types: ['DAILY', 'MONTHLY'], send_excel: true, send_pdf: true, is_active: true, name: '', chat_id: '' }); }}>
                        <Plus /> {t('common.new')}
                    </Button>
                }
                divider
            />
            <div>
                {list.isLoading ? (
                    <Skeleton className="m-5 h-32" />
                ) : !rows.length ? (
                    <EmptyState title="No Telegram groups yet" description="Add the bot to a group, then map its chat ID here." />
                ) : (
                    <Table>
                        <thead>
                            <tr>
                                <Th>{t('common.name')}</Th>
                                <Th>Chat ID</Th>
                                <Th>{t('common.type')}</Th>
                                <Th>{t('common.branch')}</Th>
                                <Th>Reports</Th>
                                <Th>Files</Th>
                                <Th>{t('common.status')}</Th>
                                <Th />
                            </tr>
                        </thead>
                        <tbody>
                            {rows.map((g) => (
                                <Tr key={g.id}>
                                    <Td className="font-medium">{g.name}</Td>
                                    <Td className="font-mono text-xs">{g.chat_id}</Td>
                                    <Td><Badge tone={g.type === 'MANAGEMENT' ? 'primary' : 'neutral'}>{g.type}</Badge></Td>
                                    <Td>{g.branch?.name ?? '—'}</Td>
                                    <Td className="text-xs">{g.report_types.join(', ')}</Td>
                                    <Td className="text-xs text-muted">{[g.send_excel && 'Excel', g.send_pdf && 'PDF'].filter(Boolean).join(', ') || '—'}</Td>
                                    <Td>{g.is_active ? <Badge tone="success">{t('common.active')}</Badge> : <Badge>{t('common.inactive')}</Badge>}</Td>
                                    <Td>
                                        <div className="flex justify-end">
                                            <Button size="icon" variant="ghost" title="Send test message" onClick={() => test.mutate(g.id)}>
                                                <Zap />
                                            </Button>
                                            <RowActions label={g.name} onEdit={() => { setErrors({}); setForm(g); }} onDelete={() => remove.mutate(g.id)} />
                                        </div>
                                    </Td>
                                </Tr>
                            ))}
                        </tbody>
                    </Table>
                )}
            </div>
            <Dialog
                open={!!form}
                onOpenChange={(v) => !v && setForm(null)}
                title={form?.id ? t('common.edit') : t('common.new')}
                footer={
                    <>
                        <Button variant="secondary" onClick={() => setForm(null)}>{t('common.cancel')}</Button>
                        <Button
                            loading={save.isPending}
                            onClick={() => form && save.mutate({ ...form, branch_id: form.type === 'BRANCH' ? form.branch_id : null } as never, { onSuccess: () => setForm(null) })}
                        >
                            {t('common.save')}
                        </Button>
                    </>
                }
            >
                {form && (
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Field label={t('common.name')} error={errors.name}><Input value={form.name ?? ''} onChange={(e) => setForm({ ...form, name: e.target.value })} /></Field>
                        <Field label="Chat ID" error={errors.chat_id} hint="e.g. -1001234567890"><Input value={form.chat_id ?? ''} onChange={(e) => setForm({ ...form, chat_id: e.target.value.trim() })} /></Field>
                        <Field label={t('common.type')}>
                            <Segmented value={form.type ?? 'BRANCH'} onChange={(v) => setForm({ ...form, type: v, report_types: v === 'MANAGEMENT' ? ['DAILY'] : form.report_types })} options={[{ value: 'BRANCH', label: 'Branch' }, { value: 'MANAGEMENT', label: 'Management' }]} />
                        </Field>
                        {form.type === 'BRANCH' && (
                            <Field label={t('common.branch')} error={errors.branch_id}>
                                <Select value={form.branch_id ?? ''} onChange={(e) => setForm({ ...form, branch_id: Number(e.target.value) || null })}>
                                    <option value="">—</option>
                                    {lookups?.branches.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                                </Select>
                            </Field>
                        )}
                        <Field label="Report types" error={errors.report_types} className="sm:col-span-2">
                            <div className="flex gap-4">
                                {['DAILY', ...(form.type === 'BRANCH' ? ['MONTHLY'] : [])].map((rt) => (
                                    <Checkbox
                                        key={rt}
                                        label={rt === 'DAILY' ? 'Daily (9 PM)' : 'Monthly (end of month)'}
                                        checked={!!form.report_types?.includes(rt)}
                                        onChange={(v) => setForm({ ...form, report_types: v ? [...(form.report_types ?? []), rt] : (form.report_types ?? []).filter((x) => x !== rt) })}
                                    />
                                ))}
                            </div>
                        </Field>
                        <div className="flex flex-wrap gap-4 sm:col-span-2">
                            <Checkbox label="Attach Excel" checked={!!form.send_excel} onChange={(v) => setForm({ ...form, send_excel: v })} />
                            <Checkbox label="Attach PDF" checked={!!form.send_pdf} onChange={(v) => setForm({ ...form, send_pdf: v })} />
                            <Checkbox label={t('common.active')} checked={!!form.is_active} onChange={(v) => setForm({ ...form, is_active: v })} />
                        </div>
                    </div>
                )}
            </Dialog>
        </Card>
    );
}

function Logs() {
    const qc = useQueryClient();
    const [status, setStatus] = useState('');
    const [page, setPage] = useState(1);
    const { data, isLoading } = useQuery({
        queryKey: ['tg-logs', status, page],
        queryFn: async () => (await api.get('/telegram/logs', { params: { status: status || undefined, page } })).data,
        placeholderData: keepPreviousData,
        refetchInterval: 15_000,
    });
    const retry = useMutation({
        mutationFn: async (id: number) => api.post(`/telegram/logs/${id}/retry`),
        onSuccess: () => {
            toast.success('Retry queued');
            qc.invalidateQueries({ queryKey: ['tg-logs'] });
        },
        onError: (e) => toast.error(errorMessage(e)),
    });

    return (
        <Card>
            <CardHeader
                title="Delivery history"
                actions={
                    <Select value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }} className="h-8 w-36 text-xs">
                        <option value="">All</option>
                        {['SENT', 'FAILED', 'PENDING', 'SENDING'].map((s) => <option key={s}>{s}</option>)}
                    </Select>
                }
            divider />
            <div>
                {isLoading ? (
                    <Skeleton className="m-5 h-32" />
                ) : !data?.data.length ? (
                    <EmptyState title="No deliveries yet" />
                ) : (
                    <>
                        <Table>
                            <thead>
                                <tr>
                                    <Th>Created</Th>
                                    <Th>Type</Th>
                                    <Th>Period</Th>
                                    <Th>Group</Th>
                                    <Th>Status</Th>
                                    <Th className="text-right">Attempts</Th>
                                    <Th>Sent / Error</Th>
                                    <Th />
                                </tr>
                            </thead>
                            <tbody>
                                {(data.data as Log[]).map((l) => (
                                    <Tr key={l.id}>
                                        <Td className="whitespace-nowrap text-muted">{fmtDateTime(l.created_at)}</Td>
                                        <Td className="text-xs">{l.notification_type.replaceAll('_', ' ')}</Td>
                                        <Td className="tabular">{l.period}</Td>
                                        <Td>{l.group?.name}{l.branch && <div className="text-xs text-muted">{l.branch.name}</div>}</Td>
                                        <Td><StatusBadge status={l.status} /></Td>
                                        <Td className="text-right tabular">{l.attempts}</Td>
                                        <Td className="max-w-72 truncate text-xs" title={l.error ?? undefined}>
                                            {l.error ? <span className="text-danger">{l.error}</span> : <span className="text-muted">{fmtDateTime(l.sent_at)}</span>}
                                        </Td>
                                        <Td>
                                            {l.status === 'FAILED' && (
                                                <Button size="sm" variant="secondary" loading={retry.isPending && retry.variables === l.id} onClick={() => retry.mutate(l.id)}>
                                                    <RefreshCw /> Retry
                                                </Button>
                                            )}
                                        </Td>
                                    </Tr>
                                ))}
                            </tbody>
                        </Table>
                        <Pagination page={data.current_page} lastPage={data.last_page} total={data.total} onPage={setPage} />
                    </>
                )}
            </div>
        </Card>
    );
}

export default function TelegramPage() {
    const { t } = useI18n();
    return (
        <>
            <PageHeader title={t('telegram.title')} description="Daily reports go out at 21:00 Asia/Phnom_Penh; monthly reports on the last day of the month (see System Settings)." />
            <div className="space-y-4">
                <QueueWarning />
                <div className="grid gap-4 lg:grid-cols-2">
                    <BotStatus />
                    <SendNow />
                </div>
                <Groups />
                <Logs />
            </div>
        </>
    );
}

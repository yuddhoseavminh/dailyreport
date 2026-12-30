import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { ArrowLeft, CheckCircle2, Download, Eye, Paperclip, Pencil, RotateCcw, Send, Trash2, Upload, XCircle } from 'lucide-react';
import { useRef, useState } from 'react';
import { Link, useNavigate, useParams } from 'react-router-dom';
import { toast } from 'sonner';
import { StatusBadge, TypeBadge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { ConfirmDialog, Dialog } from '@/components/ui/dialog';
import { PageHeader, Skeleton, Stat } from '@/components/ui/misc';
import { Table, Td, Th, Tr } from '@/components/ui/table';
import { api, download, errorMessage } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useI18n } from '@/lib/i18n';
import type { Approval, Report, ReportItem } from '@/lib/types';
import { fmt, fmtBytes, fmtDate, fmtDateTime } from '@/lib/utils';

type Action = 'submit' | 'start-review' | 'approve' | 'reject' | 'request-correction' | 'delete';

export function ItemsTable({ items }: { items: ReportItem[] }) {
    const { t } = useI18n();
    return (
        <Table>
            <thead>
                <tr>
                    <Th>#</Th>
                    <Th>{t('common.brand')}</Th>
                    <Th>{t('common.product')}</Th>
                    <Th>{t('common.type')}</Th>
                    <Th className="text-right">{t('common.quantity')}</Th>
                    <Th>{t('common.unit')}</Th>
                    <Th className="text-right">{t('common.price')}</Th>
                    <Th>{t('common.remark')}</Th>
                </tr>
            </thead>
            <tbody>
                {items.map((i, k) => (
                    <Tr key={i.id ?? k}>
                        <Td className="text-muted tabular">{i.line_no ?? k + 1}</Td>
                        <Td>{i.brand_name ?? '–'}</Td>
                        <Td>
                            <div className="font-medium">{i.product_name}</div>
                            <div className="text-xs text-muted">{i.product_code}</div>
                        </Td>
                        <Td>
                            <TypeBadge type={i.product_type} source={i.free_source} />
                        </Td>
                        <Td className="text-right font-medium tabular">{fmt(i.quantity)}</Td>
                        <Td className="text-muted">{i.unit_name}</Td>
                        <Td className="text-right tabular">{fmt(i.purchase_price)}</Td>
                        <Td className="max-w-56 truncate text-muted">{i.remark ?? ''}</Td>
                    </Tr>
                ))}
            </tbody>
        </Table>
    );
}

function Timeline({ approvals, onSnapshot }: { approvals: Approval[]; onSnapshot: (a: Approval) => void }) {
    const { t } = useI18n();
    return (
        <ol className="relative space-y-4 border-l border-line pl-5">
            {approvals.map((a) => (
                <li key={a.id} className="relative">
                    <span className="absolute top-1.5 -left-[25px] size-2.5 rounded-full border-2 border-surface bg-primary" />
                    <div className="flex flex-wrap items-center gap-2 text-sm">
                        <span className="font-medium">{a.action.replaceAll('_', ' ').toLowerCase().replace(/^\w/, (c) => c.toUpperCase())}</span>
                        <StatusBadge status={a.to_status} />
                        <span className="text-xs text-muted">v{a.version}</span>
                    </div>
                    <div className="mt-0.5 text-xs text-muted">
                        {a.user?.name ?? 'System'} · {fmtDateTime(a.created_at)}
                    </div>
                    {a.comment && <div className="mt-1.5 rounded-xl bg-surface-2 px-3 py-2 text-sm">{a.comment}</div>}
                    {a.has_snapshot && (
                        <button className="mt-1 inline-flex items-center gap-1 text-xs text-primary hover:underline cursor-pointer" onClick={() => onSnapshot(a)}>
                            <Eye className="size-3.5" /> {t('report.version')} {a.snapshot?.version}
                        </button>
                    )}
                </li>
            ))}
        </ol>
    );
}

export default function ReportDetailPage() {
    const { id } = useParams();
    const { t, name } = useI18n();
    const { user } = useAuth();
    const navigate = useNavigate();
    const qc = useQueryClient();
    const fileRef = useRef<HTMLInputElement>(null);
    const [dialog, setDialog] = useState<Action | null>(null);
    const [snapshot, setSnapshot] = useState<Approval | null>(null);

    const { data: report, isLoading } = useQuery({
        queryKey: ['report', id],
        queryFn: async () => (await api.get<{ data: Report }>(`/reports/${id}`)).data.data,
    });

    const refresh = (r?: Report) => {
        if (r) qc.setQueryData(['report', id], r);
        qc.invalidateQueries({ queryKey: ['reports'] });
        qc.invalidateQueries({ queryKey: ['approvals-count'] });
    };

    const action = useMutation({
        mutationFn: async ({ type, reason }: { type: Action; reason?: string }) => {
            if (type === 'delete') return (await api.delete(`/reports/${id}`)).data;
            const body = type === 'approve' ? { comment: reason || null } : reason ? { reason } : {};
            return (await api.post<{ data: Report }>(`/reports/${id}/${type}`, body)).data.data;
        },
        onSuccess: (r, { type }) => {
            setDialog(null);
            if (type === 'delete') {
                refresh();
                toast.success(t('common.deleted'));
                navigate('/reports');
                return;
            }
            refresh(r as Report);
            toast.success(t(`status.${(r as Report).status}` as never));
        },
        onError: (e) => toast.error(errorMessage(e)),
    });

    const upload = useMutation({
        mutationFn: async (file: File) => {
            const fd = new FormData();
            fd.append('file', file);
            await api.post(`/reports/${id}/attachments`, fd);
        },
        onSuccess: () => qc.invalidateQueries({ queryKey: ['report', id] }),
        onError: (e) => toast.error(errorMessage(e)),
    });

    if (isLoading || !report) return <Skeleton className="h-96" />;

    const items = report.items ?? [];
    const sum = (f: (i: ReportItem) => boolean) => items.filter(f).reduce((s, i) => s + i.quantity, 0);
    const can = report.can;

    const dialogs: Record<Exclude<Action, 'start-review' | 'submit'>, { title: string; label: string; tone: 'primary' | 'danger' | 'success'; reason?: boolean; required?: boolean }> = {
        approve: { title: t('report.approve'), label: t('report.approve'), tone: 'success', reason: true },
        reject: { title: t('report.reject'), label: t('report.reject'), tone: 'danger', reason: true, required: true },
        'request-correction': { title: t('report.requestCorrection'), label: t('report.requestCorrection'), tone: 'danger', reason: true, required: true },
        delete: { title: t('common.delete'), label: t('common.delete'), tone: 'danger' },
    };
    const d = dialog && dialog in dialogs ? dialogs[dialog as keyof typeof dialogs] : null;

    return (
        <>
            <Link to="/reports" className="mb-3 inline-flex items-center gap-1 text-sm text-muted hover:text-fg">
                <ArrowLeft className="size-4" /> {t('nav.history')}
            </Link>
            <PageHeader
                title={
                    <span className="flex flex-wrap items-center gap-3">
                        {report.report_number} <StatusBadge status={report.status} />
                    </span>
                }
                description={`${name(report.branch)} · ${fmtDate(report.report_date)} · ${t('report.version')} ${report.version}`}
                actions={
                    <>
                        {can?.delete && (
                            <Button variant="ghost" className="text-danger" onClick={() => setDialog('delete')}>
                                <Trash2 /> {t('common.delete')}
                            </Button>
                        )}
                        {can?.update && (
                            <Button variant="secondary" asChild>
                                <Link to={`/reports/${report.id}/edit`}>
                                    <Pencil /> {t('common.edit')}
                                </Link>
                            </Button>
                        )}
                        {can?.submit && (
                            <Button loading={action.isPending && action.variables?.type === 'submit'} onClick={() => action.mutate({ type: 'submit' })}>
                                <Send /> {t(user?.require_approval ? 'report.submit' : 'report.submitNow')}
                            </Button>
                        )}
                        {can?.review && report.status !== 'UNDER_REVIEW' && (
                            <Button variant="secondary" loading={action.isPending && action.variables?.type === 'start-review'} onClick={() => action.mutate({ type: 'start-review' })}>
                                <Eye /> {t('report.startReview')}
                            </Button>
                        )}
                        {can?.review && (
                            <>
                                <Button variant="danger" onClick={() => setDialog('reject')}>
                                    <XCircle /> {t('report.reject')}
                                </Button>
                                <Button variant="success" onClick={() => setDialog('approve')}>
                                    <CheckCircle2 /> {t('report.approve')}
                                </Button>
                            </>
                        )}
                        {can?.reopen && (
                            <Button variant="secondary" onClick={() => setDialog('request-correction')}>
                                <RotateCcw /> {t('report.requestCorrection')}
                            </Button>
                        )}
                    </>
                }
            />

            {report.rejection_reason && report.status === 'REJECTED' && (
                <div className="mb-4 rounded-2xl border border-danger/30 bg-danger-soft px-4 py-3 text-sm text-danger">
                    <span className="font-medium">{t('report.rejected')}:</span> {report.rejection_reason}
                </div>
            )}

            <div className="grid gap-3 xl:grid-cols-[minmax(0,1fr)_300px]">
                <div className="min-w-0 space-y-3">
                    <Card>
                        <CardBody className="grid grid-cols-2 gap-4 sm:grid-cols-4">
                            <Stat label={t('qty.purchased')} value={fmt(sum((i) => i.product_type === 'PURCHASED'))} tone="primary" />
                            <Stat label={t('qty.fromPurchase')} value={fmt(sum((i) => i.free_source === 'FROM_PURCHASE'))} tone="success" />
                            <Stat label={t('qty.external')} value={fmt(sum((i) => i.free_source === 'EXTERNAL'))} tone="success" />
                            <Stat label={t('qty.total')} value={fmt(sum(() => true))} />
                        </CardBody>
                    </Card>
                    <Card>
                        <CardHeader title={`${t('report.lines')} (${items.length})`} divider />
            <div>
                            <ItemsTable items={items} />
                        </div>
                        {report.note && <div className="px-5 py-4 text-sm text-muted">{report.note}</div>}
                    </Card>
                </div>
                <div className="space-y-3">
                    <Card>
                        <CardBody className="space-y-2 text-sm">
                            <Row label={t('report.salesRevenue')} value={report.sales_revenue === null ? '–' : `${fmt(report.sales_revenue)} ${report.revenue_currency}`} />
                            <Row label={t('common.createdBy')} value={report.creator?.name} />
                            <Row label={t('status.SUBMITTED')} value={fmtDateTime(report.submitted_at)} />
                            <Row label={t('status.APPROVED')} value={report.approver ? `${report.approver.name} · ${fmtDateTime(report.approved_at)}` : '–'} />
                        </CardBody>
                    </Card>
                    <Card>
                        <CardHeader
                            title={t('report.attachments')}
                            actions={
                                can?.update && (
                                    <>
                                        <input
                                            ref={fileRef}
                                            type="file"
                                            hidden
                                            accept=".jpg,.jpeg,.png,.webp,.pdf,.xlsx,.xls,.csv"
                                            onChange={(e) => {
                                                const f = e.target.files?.[0];
                                                if (f) upload.mutate(f);
                                                e.target.value = '';
                                            }}
                                        />
                                        <Button size="sm" variant="soft" loading={upload.isPending} onClick={() => fileRef.current?.click()}>
                                            <Upload /> {t('report.upload')}
                                        </Button>
                                    </>
                                )
                            }
                        />
                        <CardBody className="space-y-1.5 pt-0">
                            {report.attachments?.length ? (
                                report.attachments.map((a) => (
                                    <button
                                        key={a.id}
                                        onClick={() => download(`/reports/${report.id}/attachments/${a.id}`).catch((e) => toast.error(errorMessage(e)))}
                                        className="flex w-full items-center gap-2 rounded-xl px-2 py-1.5 text-left text-sm hover:bg-neutral-soft cursor-pointer"
                                    >
                                        <Paperclip className="size-4 shrink-0 text-muted" />
                                        <span className="min-w-0 flex-1 truncate">{a.original_name}</span>
                                        <span className="text-xs text-muted">{fmtBytes(a.size)}</span>
                                        <Download className="size-4 text-muted" />
                                    </button>
                                ))
                            ) : (
                                <p className="text-sm text-muted">—</p>
                            )}
                        </CardBody>
                    </Card>
                    <Card>
                        <CardHeader title={t('report.history')} />
                        <CardBody className="pt-1">
                            <Timeline approvals={report.approvals ?? []} onSnapshot={setSnapshot} />
                        </CardBody>
                    </Card>
                </div>
            </div>

            {d && dialog && (
                <ConfirmDialog
                    open
                    onOpenChange={(v) => !v && setDialog(null)}
                    title={d.title}
                    description={dialog === 'delete' ? report.report_number : undefined}
                    confirmLabel={d.label}
                    tone={d.tone}
                    withReason={d.reason}
                    reasonRequired={d.required}
                    reasonLabel={d.required ? t('report.reason') : t('report.comment')}
                    loading={action.isPending}
                    onConfirm={(reason) => action.mutate({ type: dialog, reason })}
                />
            )}

            <Dialog open={!!snapshot} onOpenChange={(v) => !v && setSnapshot(null)} size="xl" title={`${t('report.version')} ${snapshot?.snapshot?.version ?? ''}`} description={snapshot?.comment ?? undefined}>
                {snapshot?.snapshot && <ItemsTable items={snapshot.snapshot.items} />}
            </Dialog>
        </>
    );
}

function Row({ label, value }: { label: string; value?: string | null }) {
    return (
        <div className="flex justify-between gap-3">
            <span className="text-muted">{label}</span>
            <span className="text-right">{value ?? '–'}</span>
        </div>
    );
}

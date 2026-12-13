import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { useEffect, useState } from 'react';
import { toast } from 'sonner';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Checkbox, Field, Input, Select } from '@/components/ui/form';
import { PageHeader, Skeleton } from '@/components/ui/misc';
import { api, errorMessage, validationErrors, type ValidationErrors } from '@/lib/api';
import { useI18n } from '@/lib/i18n';
import { fmtDateTime } from '@/lib/utils';

interface Schedule {
    id: number;
    type: string;
    name: string;
    run_time: string;
    timezone: string;
    is_active: boolean;
    last_period: string | null;
    last_run_at: string | null;
    last_status: string | null;
    last_message: string | null;
}

interface SettingsResponse {
    settings: Record<string, string>;
    schedules: Schedule[];
    environment: { timezone: string; queue: string; telegram_configured: boolean };
}

function ScheduleCard({ s }: { s: Schedule }) {
    const qc = useQueryClient();
    const [form, setForm] = useState({ run_time: s.run_time, is_active: s.is_active });
    const save = useMutation({
        mutationFn: async () => api.put(`/schedules/${s.id}`, form),
        onSuccess: () => {
            toast.success('Saved');
            qc.invalidateQueries({ queryKey: ['settings'] });
        },
        onError: (e) => toast.error(errorMessage(e)),
    });
    return (
        <div className="rounded-2xl border border-line p-4">
            <div className="flex items-center justify-between gap-2">
                <div className="font-medium">{s.name}</div>
                {s.last_status && <Badge tone={s.last_status === 'OK' ? 'success' : s.last_status === 'FAILED' ? 'danger' : 'warning'}>{s.last_status}</Badge>}
            </div>
            <div className="mt-1 text-xs text-muted">
                {s.type === 'DAILY' ? 'Every day' : 'Last day of each month'} at the time below ({s.timezone}). Last run: {s.last_period ?? 'never'} · {fmtDateTime(s.last_run_at)}
                {s.last_message && ` · ${s.last_message}`}
            </div>
            <div className="mt-3 flex flex-wrap items-end gap-3">
                <Field label="Run time">
                    <Input type="time" value={form.run_time} onChange={(e) => setForm({ ...form, run_time: e.target.value })} className="w-32" />
                </Field>
                <div className="pb-2">
                    <Checkbox label="Enabled" checked={form.is_active} onChange={(v) => setForm({ ...form, is_active: v })} />
                </div>
                <Button size="sm" variant="secondary" loading={save.isPending} onClick={() => save.mutate()}>
                    Save
                </Button>
            </div>
        </div>
    );
}

export default function SettingsPage() {
    const { t } = useI18n();
    const qc = useQueryClient();
    const { data } = useQuery({ queryKey: ['settings'], queryFn: async () => (await api.get<SettingsResponse>('/settings')).data });
    const [form, setForm] = useState<Record<string, string>>({});
    const [errors, setErrors] = useState<ValidationErrors>({});

    useEffect(() => {
        if (data) setForm(data.settings);
    }, [data]);

    const save = useMutation({
        mutationFn: async () => api.put('/settings', form),
        onSuccess: () => {
            setErrors({});
            toast.success(t('common.saved'));
            qc.invalidateQueries({ queryKey: ['settings'] });
            // The approval setting changes the menu and submit button for everyone.
            qc.invalidateQueries({ queryKey: ['me'] });
        },
        onError: (e) => {
            setErrors(validationErrors(e));
            toast.error(errorMessage(e));
        },
    });

    if (!data) return <Skeleton className="h-96" />;

    return (
        <>
            <PageHeader title={t('settings.title')} />
            <div className="grid gap-4 xl:grid-cols-2">
                <Card>
                    <CardHeader title="General" />
                    <CardBody className="space-y-4">
                        <Field label="Company name" error={errors.company_name} hint="Shown in Telegram messages, exports and the browser title.">
                            <Input value={form.company_name ?? ''} onChange={(e) => setForm({ ...form, company_name: e.target.value })} />
                        </Field>
                        <Field label="Report number prefix" error={errors.report_number_prefix} hint="Format: PREFIX-BRANCH-YYYYMMDD-00001">
                            <Input value={form.report_number_prefix ?? ''} onChange={(e) => setForm({ ...form, report_number_prefix: e.target.value.toUpperCase() })} className="w-40" />
                        </Field>
                        <Field label="Default language">
                            <Select value={form.default_locale ?? 'en'} onChange={(e) => setForm({ ...form, default_locale: e.target.value })} className="w-40">
                                <option value="en">English</option>
                                <option value="km">ខ្មែរ</option>
                            </Select>
                        </Field>
                        <div className="rounded-xl border border-line p-3">
                            <Checkbox
                                label="Reports require approval"
                                checked={form.require_approval === '1'}
                                onChange={(v) => setForm({ ...form, require_approval: v ? '1' : '0' })}
                            />
                            <p className="mt-1 pl-6 text-xs text-muted">
                                Off: purchased and free reports are approved as soon as they are submitted, and the Approval Center is hidden. On: an approver must approve each report before it counts.
                            </p>
                        </div>
                        <Button loading={save.isPending} onClick={() => save.mutate()}>
                            {t('common.save')}
                        </Button>
                    </CardBody>
                </Card>
                <Card>
                    <CardHeader title="Automation schedules" description="The server cron runs `php artisan schedule:run` every minute; these times decide when reports are sent." />
                    <CardBody className="space-y-3">
                        {data.schedules.map((s) => (
                            <ScheduleCard key={s.id} s={s} />
                        ))}
                    </CardBody>
                </Card>
                <Card>
                    <CardHeader title="Environment" description="Read-only. Timezone and queue come from the server .env file; the Telegram bot is set on the Telegram page." />
                    <CardBody className="space-y-2 text-sm">
                        <div className="flex justify-between"><span className="text-muted">Timezone</span><span>{data.environment.timezone}</span></div>
                        <div className="flex justify-between"><span className="text-muted">Queue driver</span><span>{data.environment.queue}</span></div>
                        <div className="flex justify-between">
                            <span className="text-muted">Telegram bot</span>
                            {data.environment.telegram_configured ? <Badge tone="success">Configured</Badge> : <Badge tone="danger">Not configured</Badge>}
                        </div>
                    </CardBody>
                </Card>
            </div>
        </>
    );
}

import type { ReactNode } from 'react';
import { useI18n, type TKey } from '@/lib/i18n';
import { cn } from '@/lib/utils';

type Tone = 'success' | 'warning' | 'danger' | 'neutral' | 'primary';

const tones: Record<Tone, string> = {
    success: 'bg-success-soft text-success',
    warning: 'bg-warning-soft text-warning',
    danger: 'bg-danger-soft text-danger',
    neutral: 'bg-neutral-soft text-muted',
    primary: 'bg-primary-soft text-primary',
};

export function Badge({ tone = 'neutral', children, className, dot }: { tone?: Tone; children: ReactNode; className?: string; dot?: boolean }) {
    return (
        <span className={cn('inline-flex items-center gap-1.5 rounded-md px-2 py-0.5 text-xs font-medium whitespace-nowrap', tones[tone], className)}>
            {dot && <span className="size-1.5 rounded-full bg-current" />}
            {children}
        </span>
    );
}

const statusTone: Record<string, Tone> = {
    APPROVED: 'success',
    SENT: 'success',
    SUBMITTED: 'warning',
    UNDER_REVIEW: 'warning',
    RESUBMITTED: 'warning',
    PENDING: 'warning',
    PARTIAL: 'warning',
    SENDING: 'primary',
    REJECTED: 'danger',
    FAILED: 'danger',
    MISSING: 'danger',
    DRAFT: 'neutral',
};

/** Report / branch / delivery status with the system colour language: green approved, orange pending, red rejected. */
export function StatusBadge({ status }: { status: string }) {
    const { t } = useI18n();
    return (
        <Badge tone={statusTone[status] ?? 'neutral'} dot>
            {t(`status.${status}` as TKey) ?? status}
        </Badge>
    );
}

export function TypeBadge({ type, source }: { type: string; source?: string | null }) {
    const { t } = useI18n();
    if (type === 'PURCHASED') return <Badge tone="primary">{t('type.PURCHASED')}</Badge>;
    return <Badge tone="success">{source ? t(`source.${source}` as TKey) : t('type.FREE')}</Badge>;
}

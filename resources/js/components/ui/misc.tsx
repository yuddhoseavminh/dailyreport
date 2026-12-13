import { ChevronLeft, ChevronRight, Inbox } from 'lucide-react';
import type { ReactNode } from 'react';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Button } from './button';

export function PageHeader({ title, description, actions }: { title: ReactNode; description?: ReactNode; actions?: ReactNode }) {
    return (
        <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
            <div className="min-w-0">
                <h1 className="text-[22px] leading-tight font-semibold tracking-tight">{title}</h1>
                {description && <p className="mt-1 text-sm text-muted">{description}</p>}
            </div>
            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}

export function Skeleton({ className }: { className?: string }) {
    return <div className={cn('animate-pulse rounded-lg bg-neutral-soft', className)} />;
}

export function EmptyState({ title, description, action, icon }: { title: ReactNode; description?: ReactNode; action?: ReactNode; icon?: ReactNode }) {
    return (
        <div className="flex flex-col items-center justify-center gap-1.5 px-6 py-12 text-center">
            <div className="mb-1 text-muted/70">{icon ?? <Inbox className="size-7" strokeWidth={1.5} />}</div>
            <p className="text-sm font-medium">{title}</p>
            {description && <p className="max-w-sm text-[13px] text-muted">{description}</p>}
            {action && <div className="mt-2">{action}</div>}
        </div>
    );
}

export function Pagination({ page, lastPage, total, onPage }: { page: number; lastPage: number; total?: number; onPage: (p: number) => void }) {
    const { t } = useI18n();
    return (
        <div className="flex items-center justify-between gap-2 border-t border-line px-5 py-2.5 text-[13px] text-muted">
            <span>
                {total !== undefined && `${total} rows`}
                {lastPage > 1 && ` · ${t('common.page')} ${page} ${t('common.of')} ${lastPage}`}
            </span>
            {lastPage > 1 && (
                <div className="flex gap-1">
                    <Button size="icon" variant="secondary" disabled={page <= 1} onClick={() => onPage(page - 1)} aria-label={t('common.prev')}>
                        <ChevronLeft />
                    </Button>
                    <Button size="icon" variant="secondary" disabled={page >= lastPage} onClick={() => onPage(page + 1)} aria-label={t('common.next')}>
                        <ChevronRight />
                    </Button>
                </div>
            )}
        </div>
    );
}

/** One row of compact filters: full width on phones, fixed widths from tablet up. */
export function FilterBar({ children }: { children: ReactNode }) {
    return <div className="mb-4 grid grid-cols-2 gap-2 sm:flex sm:flex-wrap sm:items-center [&>*]:min-w-0 sm:[&>*]:w-44">{children}</div>;
}

export function Stat({ label, value, tone, hint }: { label: ReactNode; value: ReactNode; tone?: 'success' | 'warning' | 'danger' | 'primary'; hint?: ReactNode }) {
    const color = tone ? { success: 'text-success', warning: 'text-warning', danger: 'text-danger', primary: 'text-primary' }[tone] : '';
    return (
        <div className="min-w-0">
            <div className="truncate text-[13px] text-muted">{label}</div>
            <div className={cn('tabular mt-1 text-xl font-semibold', color)}>{value}</div>
            {hint && <div className="mt-0.5 truncate text-xs text-muted">{hint}</div>}
        </div>
    );
}

/** A row of stats inside one card, separated by hairlines — calmer than many small cards. */
export function StatStrip({ children, className }: { children: ReactNode; className?: string }) {
    return (
        <div className={cn('card grid grid-cols-2 divide-line sm:flex sm:divide-x [&>*]:px-5 [&>*]:py-4 sm:[&>*]:flex-1', className)}>{children}</div>
    );
}

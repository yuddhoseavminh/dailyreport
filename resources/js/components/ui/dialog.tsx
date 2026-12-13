import * as D from '@radix-ui/react-dialog';
import { X } from 'lucide-react';
import { useState, type ReactNode } from 'react';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';
import { Button } from './button';
import { Field, Textarea } from './form';

export function Dialog({
    open,
    onOpenChange,
    title,
    description,
    children,
    footer,
    size = 'md',
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    title: ReactNode;
    description?: ReactNode;
    children?: ReactNode;
    footer?: ReactNode;
    size?: 'sm' | 'md' | 'lg' | 'xl';
}) {
    const width = { sm: 'max-w-sm', md: 'max-w-lg', lg: 'max-w-2xl', xl: 'max-w-4xl' }[size];
    return (
        <D.Root open={open} onOpenChange={onOpenChange}>
            <D.Portal>
                <D.Overlay className="fixed inset-0 z-50 bg-slate-950/40 backdrop-blur-[2px] data-[state=open]:animate-in" />
                <D.Content
                    className={cn(
                        'card fixed top-1/2 left-1/2 z-50 flex max-h-[90dvh] w-[calc(100%-2rem)] -translate-x-1/2 -translate-y-1/2 flex-col shadow-2xl focus:outline-none',
                        width,
                    )}
                >
                    <div className="flex items-start justify-between gap-4 border-b border-line px-5 py-4">
                        <div>
                            <D.Title className="text-base font-semibold">{title}</D.Title>
                            {description ? <D.Description className="mt-0.5 text-xs text-muted">{description}</D.Description> : <D.Description className="sr-only">{String(title)}</D.Description>}
                        </div>
                        <D.Close className="rounded-lg p-1 text-muted hover:bg-neutral-soft hover:text-fg cursor-pointer" aria-label="Close">
                            <X className="size-4" />
                        </D.Close>
                    </div>
                    <div className="overflow-y-auto px-5 py-4">{children}</div>
                    {footer && <div className="flex flex-wrap justify-end gap-2 border-t border-line px-5 py-3">{footer}</div>}
                </D.Content>
            </D.Portal>
        </D.Root>
    );
}

/** Confirmation dialog with an optional required reason field (used for reject / correction). */
export function ConfirmDialog({
    open,
    onOpenChange,
    title,
    description,
    confirmLabel,
    tone = 'primary',
    withReason,
    reasonLabel,
    reasonRequired,
    loading,
    onConfirm,
}: {
    open: boolean;
    onOpenChange: (v: boolean) => void;
    title: ReactNode;
    description?: ReactNode;
    confirmLabel: ReactNode;
    tone?: 'primary' | 'danger' | 'success';
    withReason?: boolean;
    reasonLabel?: ReactNode;
    reasonRequired?: boolean;
    loading?: boolean;
    onConfirm: (reason: string) => void;
}) {
    const { t } = useI18n();
    const [reason, setReason] = useState('');
    return (
        <Dialog
            open={open}
            onOpenChange={(v) => {
                if (!v) setReason('');
                onOpenChange(v);
            }}
            title={title}
            description={description}
            size="sm"
            footer={
                <>
                    <Button variant="secondary" onClick={() => onOpenChange(false)}>
                        {t('common.cancel')}
                    </Button>
                    <Button variant={tone} loading={loading} disabled={reasonRequired && reason.trim().length < 3} onClick={() => onConfirm(reason.trim())}>
                        {confirmLabel}
                    </Button>
                </>
            }
        >
            {withReason ? (
                <Field label={reasonLabel}>
                    <Textarea autoFocus value={reason} onChange={(e) => setReason(e.target.value)} rows={3} />
                </Field>
            ) : (
                <p className="text-sm text-muted">{description}</p>
            )}
        </Dialog>
    );
}

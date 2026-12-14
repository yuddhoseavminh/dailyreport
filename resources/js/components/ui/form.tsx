import { forwardRef, type InputHTMLAttributes, type ReactNode, type SelectHTMLAttributes, type TextareaHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

const control =
    'w-full rounded-lg border border-line-strong/70 bg-surface px-3 text-sm text-fg placeholder:text-muted/70 transition-shadow focus:outline-none focus:border-primary focus:ring-3 focus:ring-[var(--ring)] disabled:opacity-60 aria-[invalid=true]:border-danger';

export const Input = forwardRef<HTMLInputElement, InputHTMLAttributes<HTMLInputElement>>(({ className, ...props }, ref) => (
    <input ref={ref} className={cn(control, 'h-9', className)} {...props} />
));
Input.displayName = 'Input';

export const Select = forwardRef<HTMLSelectElement, SelectHTMLAttributes<HTMLSelectElement>>(({ className, children, ...props }, ref) => (
    <select
        ref={ref}
        className={cn(
            control,
            'h-9 appearance-none bg-[url("data:image/svg+xml,%3Csvg%20xmlns%3D%22http%3A//www.w3.org/2000/svg%22%20width%3D%2212%22%20height%3D%2212%22%20viewBox%3D%220%200%2024%2024%22%20fill%3D%22none%22%20stroke%3D%22%2394a3b8%22%20stroke-width%3D%222.5%22%3E%3Cpath%20d%3D%22m6%209%206%206%206-6%22/%3E%3C/svg%3E")] bg-[length:12px] bg-[right_0.75rem_center] bg-no-repeat pr-8',
            className,
        )}
        {...props}
    >
        {children}
    </select>
));
Select.displayName = 'Select';

export const Textarea = forwardRef<HTMLTextAreaElement, TextareaHTMLAttributes<HTMLTextAreaElement>>(({ className, ...props }, ref) => (
    <textarea ref={ref} className={cn(control, 'min-h-20 py-2', className)} {...props} />
));
Textarea.displayName = 'Textarea';

export function Field({ label, error, hint, children, className }: { label: ReactNode; error?: string | string[]; hint?: ReactNode; children: ReactNode; className?: string }) {
    const message = Array.isArray(error) ? error[0] : error;
    return (
        <label className={cn('block space-y-1.5', className)}>
            <span className="block text-[13px] font-medium text-fg/80">{label}</span>
            {children}
            {message ? <span className="block text-xs text-danger">{message}</span> : hint ? <span className="block text-xs text-muted">{hint}</span> : null}
        </label>
    );
}

export function Checkbox({ label, checked, onChange, disabled }: { label: ReactNode; checked: boolean; onChange: (v: boolean) => void; disabled?: boolean }) {
    return (
        <label className="inline-flex cursor-pointer items-center gap-2 text-sm select-none">
            <input
                type="checkbox"
                className="size-4 rounded border-line-strong accent-[var(--primary)]"
                checked={checked}
                disabled={disabled}
                onChange={(e) => onChange(e.target.checked)}
            />
            {label}
        </label>
    );
}

/** iOS-style segmented control — fast to tap on tablets. */
export function Segmented<T extends string>({
    value,
    onChange,
    options,
    size = 'md',
}: {
    value: T;
    onChange: (v: T) => void;
    options: { value: T; label: ReactNode }[];
    size?: 'sm' | 'md';
}) {
    return (
        <div className="inline-flex rounded-lg bg-neutral-soft p-0.5" role="radiogroup">
            {options.map((o) => (
                <button
                    key={o.value}
                    type="button"
                    role="radio"
                    aria-checked={value === o.value}
                    onClick={() => onChange(o.value)}
                    className={cn(
                        'rounded-md font-medium transition-all cursor-pointer whitespace-nowrap',
                        size === 'sm' ? 'px-2.5 py-1 text-xs' : 'px-3 py-1 text-[13px]',
                        value === o.value ? 'bg-surface text-fg shadow-sm' : 'text-muted hover:text-fg',
                    )}
                >
                    {o.label}
                </button>
            ))}
        </div>
    );
}

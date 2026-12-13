import type { HTMLAttributes, ReactNode } from 'react';
import { cn } from '@/lib/utils';

export function Card({ className, ...props }: HTMLAttributes<HTMLDivElement>) {
    return <div className={cn('card overflow-hidden', className)} {...props} />;
}

/** Section title row. Pass `divider` when a table or list follows directly. */
export function CardHeader({
    title,
    description,
    actions,
    className,
    divider,
}: {
    title: ReactNode;
    description?: ReactNode;
    actions?: ReactNode;
    className?: string;
    divider?: boolean;
}) {
    return (
        <div className={cn('flex flex-wrap items-center justify-between gap-3 px-5 py-4', divider && 'border-b border-line', className)}>
            <div className="min-w-0">
                <h3 className="text-[15px] font-semibold">{title}</h3>
                {description && <p className="mt-0.5 text-[13px] text-muted">{description}</p>}
            </div>
            {actions && <div className="flex flex-wrap items-center gap-2">{actions}</div>}
        </div>
    );
}

export function CardBody({ className, ...props }: HTMLAttributes<HTMLDivElement>) {
    return <div className={cn('p-5', className)} {...props} />;
}

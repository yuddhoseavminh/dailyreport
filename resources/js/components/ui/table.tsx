import type { HTMLAttributes, TdHTMLAttributes, ThHTMLAttributes } from 'react';
import { cn } from '@/lib/utils';

export function Table({ className, ...props }: HTMLAttributes<HTMLTableElement>) {
    return (
        <div className="overflow-x-auto">
            <table className={cn('w-full border-collapse text-sm', className)} {...props} />
        </div>
    );
}

/** Quiet header: small muted label, hairline divider, no fill. */
export function Th({ className, ...props }: ThHTMLAttributes<HTMLTableCellElement>) {
    return <th className={cn('h-10 border-b border-line px-4 text-left text-xs font-medium whitespace-nowrap text-muted first:pl-5 last:pr-5', className)} {...props} />;
}

/** Cells never wrap by default so rows stay one line; the table scrolls horizontally on small screens. */
export function Td({ className, ...props }: TdHTMLAttributes<HTMLTableCellElement>) {
    return <td className={cn('h-12 border-b border-line px-4 py-2 align-middle whitespace-nowrap first:pl-5 last:pr-5', className)} {...props} />;
}

export function Tr({ className, ...props }: HTMLAttributes<HTMLTableRowElement>) {
    return <tr className={cn('transition-colors last:[&>td]:border-b-0 hover:bg-surface-2', className)} {...props} />;
}

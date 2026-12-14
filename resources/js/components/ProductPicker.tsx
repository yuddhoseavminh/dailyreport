import { Search } from 'lucide-react';
import { forwardRef, useEffect, useMemo, useRef, useState } from 'react';
import { useI18n } from '@/lib/i18n';
import type { Lookups } from '@/lib/types';
import { cn } from '@/lib/utils';

type Product = Lookups['products'][number];

/** Keyboard-first product search: type a name or code, arrows to move, Enter to pick. */
export const ProductPicker = forwardRef<
    HTMLInputElement,
    {
        products: Product[];
        brandName: (id: number | null) => string;
        value: number | null;
        onSelect: (p: Product) => void;
        placeholder: string;
        invalid?: boolean;
    }
>(({ products, brandName, value, onSelect, placeholder, invalid }, ref) => {
    const { t } = useI18n();
    const selected = products.find((p) => p.id === value);
    const [query, setQuery] = useState('');
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const listRef = useRef<HTMLUListElement>(null);

    const results = useMemo(() => {
        const q = query.trim().toLowerCase();
        if (!q) return products.slice(0, 30);
        const exact = products.filter((p) => p.code.toLowerCase() === q);
        const rest = products.filter(
            (p) =>
                p.code.toLowerCase() !== q &&
                (p.code.toLowerCase().includes(q) || p.name.toLowerCase().includes(q) || p.name_km?.includes(q) || brandName(p.brand_id).toLowerCase().includes(q)),
        );
        return [...exact, ...rest].slice(0, 30);
    }, [query, products, brandName]);

    useEffect(() => setActive(0), [query]);
    useEffect(() => {
        listRef.current?.children[active]?.scrollIntoView({ block: 'nearest' });
    }, [active]);

    const pick = (p: Product) => {
        onSelect(p);
        setQuery('');
        setOpen(false);
    };

    return (
        <div className="relative">
            <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-muted" />
            <input
                ref={ref}
                className={cn(
                    'h-9 w-full rounded-lg border bg-surface pr-3 pl-9 text-sm text-fg placeholder:text-muted/70 transition-shadow focus:border-primary focus:ring-3 focus:ring-[var(--ring)] focus:outline-none',
                    invalid ? 'border-danger' : 'border-line-strong/70',
                )}
                aria-label={placeholder}
                aria-invalid={invalid}
                placeholder={selected ? selected.name : placeholder}
                title={selected ? `${selected.code} · ${selected.name}` : undefined}
                value={open ? query : selected ? selected.name : query}
                onFocus={(e) => {
                    setOpen(true);
                    e.target.select();
                }}
                onBlur={() => setTimeout(() => setOpen(false), 120)}
                onChange={(e) => {
                    setQuery(e.target.value);
                    setOpen(true);
                }}
                onKeyDown={(e) => {
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        setActive((a) => Math.min(a + 1, results.length - 1));
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        setActive((a) => Math.max(a - 1, 0));
                    } else if (e.key === 'Enter' && open && results[active]) {
                        e.preventDefault();
                        pick(results[active]);
                    } else if (e.key === 'Escape') {
                        setOpen(false);
                    }
                }}
                role="combobox"
                aria-expanded={open}
                aria-autocomplete="list"
            />
            {open && (
                <ul ref={listRef} role="listbox" className="card absolute z-30 mt-1 max-h-80 w-full min-w-[min(28rem,calc(100vw-2rem))] overflow-y-auto p-1 shadow-xl">
                    {results.length === 0 && <li className="px-3 py-2 text-sm text-muted">{t('report.noProducts')}</li>}
                    {results.map((p, i) => (
                        <li
                            key={p.id}
                            role="option"
                            aria-selected={i === active}
                            onMouseDown={(e) => {
                                e.preventDefault();
                                pick(p);
                            }}
                            onMouseEnter={() => setActive(i)}
                            className={cn('flex cursor-pointer items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm', i === active && 'bg-primary-soft')}
                        >
                            <span className="min-w-0">
                                <span className="line-clamp-2 block font-medium leading-snug">{p.name}</span>
                                <span className="mt-0.5 block truncate text-xs text-muted">
                                    {[p.code, brandName(p.brand_id)].filter(Boolean).join(' · ')}
                                </span>
                            </span>
                            <span className="shrink-0 text-xs text-muted">{p.unit}</span>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
});
ProductPicker.displayName = 'ProductPicker';

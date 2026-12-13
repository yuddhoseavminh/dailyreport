import { clsx, type ClassValue } from 'clsx';
import { twMerge } from 'tailwind-merge';

export function cn(...inputs: ClassValue[]) {
    return twMerge(clsx(inputs));
}

const numberFormat = new Intl.NumberFormat('en-US', { maximumFractionDigits: 2 });
const compactFormat = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 });

export function fmt(value: number | string | null | undefined): string {
    if (value === null || value === undefined || value === '') return '–';
    return numberFormat.format(Number(value));
}

export function fmtCompact(value: number): string {
    return Math.abs(value) >= 10000 ? compactFormat.format(value) : numberFormat.format(value);
}

/** Local calendar date as Y-m-d (not UTC, so late-evening entries keep the right day). */
export function today(): string {
    return localDate(new Date());
}

export function localDate(d: Date): string {
    const pad = (n: number) => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

export function thisMonth(): string {
    return today().slice(0, 7);
}

export function fmtDate(value?: string | null): string {
    if (!value) return '–';
    const d = new Date(value.length === 10 ? `${value}T00:00:00` : value);
    return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric' });
}

export function fmtDateTime(value?: string | null): string {
    if (!value) return '–';
    return new Date(value).toLocaleString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', hour: '2-digit', minute: '2-digit' });
}

export function fmtBytes(size: number): string {
    if (size < 1024) return `${size} B`;
    if (size < 1024 * 1024) return `${(size / 1024).toFixed(1)} KB`;
    return `${(size / 1024 / 1024).toFixed(1)} MB`;
}

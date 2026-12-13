import type { ReactNode } from 'react';
import {
    Area,
    AreaChart,
    Bar,
    BarChart,
    CartesianGrid,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from 'recharts';
import { fmt, fmtCompact } from '@/lib/utils';

/** Only two validated series exist system-wide: Purchased (blue) and Free (aqua). */
export const SERIES = {
    purchased: 'var(--series-purchased)',
    free: 'var(--series-free)',
};

const axis = { stroke: 'var(--muted)', fontSize: 11, tickLine: false, axisLine: false } as const;

export function Legend({ items }: { items: { label: ReactNode; color: string }[] }) {
    return (
        <div className="flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
            {items.map((i, k) => (
                <span key={k} className="inline-flex items-center gap-1.5">
                    <span className="size-2.5 rounded-[3px]" style={{ background: i.color }} />
                    {i.label}
                </span>
            ))}
        </div>
    );
}

type Extra = { label: string; key: string }[];

interface TooltipItem {
    dataKey?: string | number;
    name?: string;
    value?: number;
    color?: string;
    payload: Record<string, number>;
}

interface ChartTooltipProps {
    active?: boolean;
    payload?: TooltipItem[];
    label?: string | number;
    extra?: Extra;
    labelFormat?: (l: string) => string;
}

function ChartTooltip({ active, payload, label, extra, labelFormat }: ChartTooltipProps) {
    if (!active || !payload?.length) return null;
    const row = payload[0].payload;
    return (
        <div className="card min-w-40 px-3 py-2 text-xs shadow-lg">
            <div className="mb-1 font-medium">{labelFormat ? labelFormat(String(label)) : label}</div>
            {payload.map((p) => (
                <div key={String(p.dataKey)} className="flex items-center justify-between gap-4 py-0.5">
                    <span className="inline-flex items-center gap-1.5 text-muted">
                        <span className="size-2 rounded-[2px]" style={{ background: p.color }} />
                        {p.name}
                    </span>
                    <span className="tabular font-medium text-fg">{fmt(p.value)}</span>
                </div>
            ))}
            {extra?.map((e) => (
                <div key={e.key} className="flex justify-between gap-4 py-0.5 text-muted">
                    <span>{e.label}</span>
                    <span className="tabular text-fg">{fmt(row[e.key])}</span>
                </div>
            ))}
        </div>
    );
}

interface SeriesDef {
    key: string;
    label: string;
    color: string;
}

/** Stacked purchased / free columns over a category or time axis. */
export function StackedBars({
    data,
    xKey,
    series,
    extra,
    height = 260,
    labelFormat,
    tickFormat,
    horizontal,
}: {
    data: Record<string, unknown>[];
    xKey: string;
    series: SeriesDef[];
    extra?: Extra;
    height?: number;
    labelFormat?: (l: string) => string;
    tickFormat?: (l: string) => string;
    horizontal?: boolean;
}) {
    const last = series.length - 1;
    return (
        <ResponsiveContainer width="100%" height={height}>
            <BarChart data={data} layout={horizontal ? 'vertical' : 'horizontal'} margin={{ top: 4, right: 8, bottom: 0, left: horizontal ? 8 : -12 }} barCategoryGap="28%">
                <CartesianGrid stroke="var(--grid)" vertical={!!horizontal} horizontal={!horizontal} />
                {horizontal ? (
                    <>
                        <XAxis type="number" {...axis} tickFormatter={(v) => fmtCompact(v)} />
                        <YAxis type="category" dataKey={xKey} {...axis} width={110} tickFormatter={tickFormat} />
                    </>
                ) : (
                    <>
                        <XAxis dataKey={xKey} {...axis} tickFormatter={tickFormat} minTickGap={12} />
                        <YAxis {...axis} tickFormatter={(v) => fmtCompact(v)} width={48} />
                    </>
                )}
                <Tooltip cursor={{ fill: 'var(--neutral-soft)', opacity: 0.6 }} content={<ChartTooltip extra={extra} labelFormat={labelFormat} />} />
                {series.map((s, i) => (
                    <Bar
                        key={s.key}
                        dataKey={s.key}
                        name={s.label}
                        stackId="a"
                        fill={s.color}
                        stroke="var(--surface)"
                        strokeWidth={2}
                        maxBarSize={36}
                        radius={i === last ? (horizontal ? [0, 4, 4, 0] : [4, 4, 0, 0]) : 0}
                    />
                ))}
            </BarChart>
        </ResponsiveContainer>
    );
}

/** Trend lines with a soft area fill; crosshair tooltip. */
export function TrendArea({
    data,
    xKey,
    series,
    extra,
    height = 260,
    labelFormat,
    tickFormat,
}: {
    data: Record<string, unknown>[];
    xKey: string;
    series: SeriesDef[];
    extra?: Extra;
    height?: number;
    labelFormat?: (l: string) => string;
    tickFormat?: (l: string) => string;
}) {
    return (
        <ResponsiveContainer width="100%" height={height}>
            <AreaChart data={data} margin={{ top: 4, right: 8, bottom: 0, left: -12 }}>
                <defs>
                    {series.map((s) => (
                        <linearGradient key={s.key} id={`fill-${s.key}`} x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stopColor={s.color} stopOpacity={0.18} />
                            <stop offset="100%" stopColor={s.color} stopOpacity={0} />
                        </linearGradient>
                    ))}
                </defs>
                <CartesianGrid stroke="var(--grid)" vertical={false} />
                <XAxis dataKey={xKey} {...axis} tickFormatter={tickFormat} minTickGap={16} />
                <YAxis {...axis} tickFormatter={(v) => fmtCompact(v)} width={48} />
                <Tooltip cursor={{ stroke: 'var(--line-strong)', strokeWidth: 1 }} content={<ChartTooltip extra={extra} labelFormat={labelFormat} />} />
                {series.map((s) => (
                    <Area
                        key={s.key}
                        type="monotone"
                        dataKey={s.key}
                        name={s.label}
                        stroke={s.color}
                        strokeWidth={2}
                        fill={`url(#fill-${s.key})`}
                        dot={false}
                        activeDot={{ r: 4, strokeWidth: 2, stroke: 'var(--surface)' }}
                    />
                ))}
            </AreaChart>
        </ResponsiveContainer>
    );
}

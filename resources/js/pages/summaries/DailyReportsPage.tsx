import { useQuery } from '@tanstack/react-query';
import { BrandSelect, BranchSelect, ExportButtons } from '@/components/shared';
import { Input } from '@/components/ui/form';
import { FilterBar, PageHeader } from '@/components/ui/misc';
import { api, clean } from '@/lib/api';
import { useFilters } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import type { Summary } from '@/lib/types';
import { today } from '@/lib/utils';
import { SummaryView } from './SummaryView';

export default function DailyReportsPage() {
    const { t } = useI18n();
    const { filters, set } = useFilters({ date: today(), branch_id: '', brand_id: '' });
    const params = clean(filters);

    const { data, isLoading } = useQuery({
        queryKey: ['summary-daily', params],
        queryFn: async () => (await api.get<Summary>('/summaries/daily', { params })).data,
    });

    return (
        <>
            <PageHeader title={t('daily.title')} description={t('dash.officialNote')} actions={<ExportButtons url="/summaries/daily/export" params={params} />} />
            <FilterBar>
                <Input type="date" value={filters.date} max={today()} onChange={(e) => set('date', e.target.value)} aria-label={t('common.date')} />
                <BranchSelect value={filters.branch_id} onChange={(v) => set('branch_id', v)} />
                <BrandSelect value={filters.brand_id} onChange={(v) => set('brand_id', v)} />
            </FilterBar>
            <SummaryView summary={data} loading={isLoading} />
        </>
    );
}

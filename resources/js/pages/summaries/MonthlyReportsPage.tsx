import { useQuery } from '@tanstack/react-query';
import { BrandSelect, BranchSelect, ExportButtons } from '@/components/shared';
import { Input } from '@/components/ui/form';
import { FilterBar, PageHeader } from '@/components/ui/misc';
import { api, clean } from '@/lib/api';
import { useFilters } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import type { Summary } from '@/lib/types';
import { thisMonth } from '@/lib/utils';
import { SummaryView } from './SummaryView';

export default function MonthlyReportsPage() {
    const { t } = useI18n();
    const { filters, set } = useFilters({ month: thisMonth(), branch_id: '', brand_id: '' });
    const params = clean(filters);

    const { data, isLoading } = useQuery({
        queryKey: ['summary-monthly', params],
        queryFn: async () => (await api.get<Summary>('/summaries/monthly', { params })).data,
    });

    return (
        <>
            <PageHeader
                title={t('monthly.title')}
                description={`${t('dash.officialNote')} Pick “${t('common.allBranches')}” to download every branch in one file.`}
                actions={<ExportButtons url="/summaries/monthly/export" params={params} />}
            />
            <FilterBar>
                <Input type="month" value={filters.month} max={thisMonth()} onChange={(e) => set('month', e.target.value)} aria-label={t('common.month')} />
                <BranchSelect value={filters.branch_id} onChange={(v) => set('branch_id', v)} />
                <BrandSelect value={filters.brand_id} onChange={(v) => set('brand_id', v)} />
            </FilterBar>
            <SummaryView summary={data} loading={isLoading} />
        </>
    );
}

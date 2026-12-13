import { useState } from 'react';
import { BranchSelect } from '@/components/shared';
import { Card } from '@/components/ui/card';
import { Input, Segmented } from '@/components/ui/form';
import { FilterBar, PageHeader } from '@/components/ui/misc';
import { useFilters } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import { ReportsTable } from './ReportHistoryPage';

/** Queue of reports waiting for a decision, plus recently decided ones. */
export default function ApprovalCenterPage() {
    const { t } = useI18n();
    const [tab, setTab] = useState<'queue' | 'APPROVED' | 'REJECTED'>('queue');
    const { filters, set, page, setPage } = useFilters({ branch_id: '', from: '', to: '' });

    const params = tab === 'queue' ? { ...filters, review_queue: 1, sort: 'submitted_at' } : { ...filters, status: tab, sort: '-report_date' };

    return (
        <>
            <PageHeader title={t('approvals.title')} />
            <FilterBar>
                <Segmented
                    value={tab}
                    onChange={(v) => {
                        setTab(v);
                        setPage(1);
                    }}
                    options={[
                        { value: 'queue', label: t('status.PENDING') },
                        { value: 'APPROVED', label: t('status.APPROVED') },
                        { value: 'REJECTED', label: t('status.REJECTED') },
                    ]}
                />
                <BranchSelect value={filters.branch_id} onChange={(v) => set('branch_id', v)} />
                <Input type="date" value={filters.from} onChange={(e) => set('from', e.target.value)} aria-label={t('common.from')} />
                <Input type="date" value={filters.to} onChange={(e) => set('to', e.target.value)} aria-label={t('common.to')} />
            </FilterBar>
            <Card>
                <ReportsTable params={params} page={page} onPage={setPage} empty={tab === 'queue' ? t('approvals.empty') : undefined} />
            </Card>
        </>
    );
}

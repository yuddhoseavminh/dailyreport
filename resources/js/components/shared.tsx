import { FileSpreadsheet, FileText } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { download, errorMessage } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useLookups } from '@/lib/hooks';
import { useI18n } from '@/lib/i18n';
import { Button } from './ui/button';
import { Select } from './ui/form';

export function BranchSelect({ value, onChange, allowAll = true, className }: { value: string; onChange: (v: string) => void; allowAll?: boolean; className?: string }) {
    const { t, name } = useI18n();
    const { data } = useLookups();
    return (
        <Select value={value} onChange={(e) => onChange(e.target.value)} className={className} aria-label={t('common.branch')}>
            {allowAll && <option value="">{t('common.allBranches')}</option>}
            {data?.branches.map((b) => (
                <option key={b.id} value={b.id}>
                    {name(b)}
                </option>
            ))}
        </Select>
    );
}

export function BrandSelect({ value, onChange, className }: { value: string; onChange: (v: string) => void; className?: string }) {
    const { t } = useI18n();
    const { data } = useLookups();
    return (
        <Select value={value} onChange={(e) => onChange(e.target.value)} className={className} aria-label={t('common.brand')}>
            <option value="">{t('common.allBrands')}</option>
            {data?.brands.map((b) => (
                <option key={b.id} value={b.id}>
                    {b.name}
                </option>
            ))}
        </Select>
    );
}

/** Excel + PDF download buttons, shown only to users with the export permission. */
export function ExportButtons({ url, params, formats = ['xlsx', 'pdf'] }: { url: string; params: Record<string, unknown>; formats?: ('xlsx' | 'pdf')[] }) {
    const { t } = useI18n();
    const { can } = useAuth();
    const [busy, setBusy] = useState<string | null>(null);
    if (!can('reports.export')) return null;

    const run = async (format: 'xlsx' | 'pdf') => {
        setBusy(format);
        try {
            await download(url, formats.length > 1 ? { ...params, format } : params);
        } catch (e) {
            toast.error(errorMessage(e));
        } finally {
            setBusy(null);
        }
    };

    return (
        <>
            {formats.includes('xlsx') && (
                <Button variant="secondary" loading={busy === 'xlsx'} onClick={() => run('xlsx')}>
                    <FileSpreadsheet className="text-success" /> {t('common.exportExcel')}
                </Button>
            )}
            {formats.includes('pdf') && (
                <Button variant="secondary" loading={busy === 'pdf'} onClick={() => run('pdf')}>
                    <FileText className="text-danger" /> {t('common.exportPdf')}
                </Button>
            )}
        </>
    );
}

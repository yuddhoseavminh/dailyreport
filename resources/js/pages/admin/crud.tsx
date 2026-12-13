import { keepPreviousData, useMutation, useQuery, useQueryClient } from '@tanstack/react-query';
import { Pencil, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import { Button } from '@/components/ui/button';
import { ConfirmDialog } from '@/components/ui/dialog';
import { api, clean, errorMessage, validationErrors, type ValidationErrors } from '@/lib/api';
import { useI18n } from '@/lib/i18n';

/** List + create/update/delete for a REST resource, with validation errors surfaced to the form. */
export function useResource<T extends { id: number }>(url: string, params: Record<string, unknown> = {}, page = 1) {
    const qc = useQueryClient();
    const { t } = useI18n();
    const [errors, setErrors] = useState<ValidationErrors>({});

    const list = useQuery({
        queryKey: [url, params, page],
        queryFn: async () => (await api.get(url, { params: { ...clean(params), page } })).data,
        placeholderData: keepPreviousData,
    });

    const invalidate = () => {
        qc.invalidateQueries({ queryKey: [url] });
        qc.invalidateQueries({ queryKey: ['lookups'] });
    };

    const save = useMutation({
        mutationFn: async (data: Partial<T> & Record<string, unknown>) =>
            data.id ? (await api.put(`${url}/${data.id}`, data)).data : (await api.post(url, data)).data,
        onMutate: () => setErrors({}),
        onSuccess: () => {
            toast.success(t('common.saved'));
            invalidate();
        },
        onError: (e) => {
            setErrors(validationErrors(e));
            toast.error(errorMessage(e));
        },
    });

    const remove = useMutation({
        mutationFn: async (id: number) => (await api.delete(`${url}/${id}`)).data,
        onSuccess: () => {
            toast.success(t('common.deleted'));
            invalidate();
        },
        onError: (e) => toast.error(errorMessage(e)),
    });

    // Paginated endpoints return {data, current_page...}; plain lists return an array.
    const raw = list.data;
    const rows: T[] = Array.isArray(raw) ? raw : (raw?.data ?? []);
    const pagination = Array.isArray(raw) || !raw ? null : { page: raw.current_page as number, last: raw.last_page as number, total: raw.total as number };

    return { list, rows, pagination, save, remove, errors, setErrors };
}

export function RowActions({ onEdit, onDelete, label }: { onEdit: () => void; onDelete?: () => void; label: string }) {
    const { t } = useI18n();
    const [confirm, setConfirm] = useState(false);
    return (
        <div className="flex justify-end gap-1">
            <Button size="icon" variant="ghost" onClick={onEdit} aria-label={t('common.edit')}>
                <Pencil />
            </Button>
            {onDelete && (
                <>
                    <Button size="icon" variant="ghost" className="text-muted hover:text-danger" onClick={() => setConfirm(true)} aria-label={t('common.delete')}>
                        <Trash2 />
                    </Button>
                    <ConfirmDialog
                        open={confirm}
                        onOpenChange={setConfirm}
                        title={`${t('common.delete')} ${label}?`}
                        description="The record is deactivated and hidden. Historical reports keep their data."
                        confirmLabel={t('common.delete')}
                        tone="danger"
                        onConfirm={() => {
                            setConfirm(false);
                            onDelete();
                        }}
                    />
                </>
            )}
        </div>
    );
}

/** Multi-select rendered as toggle chips — quick on touch screens, fine for tens of options. */
export function ChipSelect({ options, value, onChange }: { options: { id: number; label: string }[]; value: number[]; onChange: (v: number[]) => void }) {
    return (
        <div className="flex max-h-44 flex-wrap gap-1.5 overflow-y-auto rounded-xl border border-line p-2">
            {options.length === 0 && <span className="text-xs text-muted">—</span>}
            {options.map((o) => {
                const on = value.includes(o.id);
                return (
                    <button
                        key={o.id}
                        type="button"
                        onClick={() => onChange(on ? value.filter((v) => v !== o.id) : [...value, o.id])}
                        className={`rounded-full border px-2.5 py-1 text-xs transition-colors cursor-pointer ${on ? 'border-primary bg-primary-soft text-primary' : 'border-line text-muted hover:text-fg'}`}
                    >
                        {o.label}
                    </button>
                );
            })}
        </div>
    );
}

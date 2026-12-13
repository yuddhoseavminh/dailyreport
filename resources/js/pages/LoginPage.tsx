import { BarChart3 } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox, Field, Input } from '@/components/ui/form';
import { errorMessage, validationErrors } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useI18n } from '@/lib/i18n';
import { cn } from '@/lib/utils';

export default function LoginPage() {
    const { login } = useAuth();
    const { t, locale, setLocale } = useI18n();
    const [form, setForm] = useState({ login: '', password: '', remember: true });
    const [error, setError] = useState<string | null>(null);
    const [busy, setBusy] = useState(false);

    const submit = async (e: FormEvent) => {
        e.preventDefault();
        setBusy(true);
        setError(null);
        try {
            await login(form.login.trim(), form.password, form.remember);
        } catch (err) {
            const v = validationErrors(err);
            setError(v.login?.[0] ?? errorMessage(err));
        } finally {
            setBusy(false);
        }
    };

    return (
        <div className="flex min-h-dvh flex-col items-center justify-center px-4 py-10">
            <div className="absolute top-4 right-4 flex rounded-xl bg-neutral-soft p-0.5 text-xs font-medium">
                {(['en', 'km'] as const).map((l) => (
                    <button key={l} onClick={() => setLocale(l)} className={cn('rounded-[10px] px-2.5 py-1 cursor-pointer', locale === l ? 'bg-surface shadow-sm' : 'text-muted')}>
                        {l === 'en' ? 'EN' : 'ខ្មែរ'}
                    </button>
                ))}
            </div>
            <div className="mb-8 flex flex-col items-center text-center">
                <div className="mb-4 flex size-14 items-center justify-center rounded-2xl bg-primary text-primary-fg shadow-lg shadow-primary/20">
                    <BarChart3 className="size-7" />
                </div>
                <h1 className="text-2xl font-semibold tracking-tight">KneaYerng</h1>
                <p className="mt-1 text-sm text-muted">{t('auth.subtitle')}</p>
            </div>
            <form onSubmit={submit} className="card w-full max-w-sm space-y-4 p-6">
                <h2 className="text-lg font-semibold">{t('auth.title')}</h2>
                {error && <div className="rounded-xl bg-danger-soft px-3 py-2 text-sm text-danger">{error}</div>}
                <Field label={t('auth.login')}>
                    <Input autoFocus autoComplete="username" required value={form.login} onChange={(e) => setForm({ ...form, login: e.target.value })} />
                </Field>
                <Field label={t('auth.password')}>
                    <Input type="password" autoComplete="current-password" required value={form.password} onChange={(e) => setForm({ ...form, password: e.target.value })} />
                </Field>
                <Checkbox label={t('auth.remember')} checked={form.remember} onChange={(v) => setForm({ ...form, remember: v })} />
                <Button type="submit" size="lg" className="w-full" loading={busy}>
                    {t('auth.submit')}
                </Button>
            </form>
            <p className="mt-6 text-xs text-muted">© {new Date().getFullYear()} KneaYerng</p>
        </div>
    );
}

import * as DM from '@radix-ui/react-dropdown-menu';
import { useQuery } from '@tanstack/react-query';
import {
    BarChart3,
    Building2,
    CalendarDays,
    CalendarRange,
    CheckCircle2,
    Gift,
    History,
    LayoutDashboard,
    LogOut,
    Menu,
    Monitor,
    Moon,
    Package,
    PlusCircle,
    Send,
    Settings,
    ShieldCheck,
    ShoppingCart,
    Sun,
    Tags,
    Users,
    X,
} from 'lucide-react';
import { useEffect, useState, type ComponentType } from 'react';
import { NavLink, Outlet, useLocation } from 'react-router-dom';
import { api } from '@/lib/api';
import { useAuth } from '@/lib/auth';
import { useI18n, type TKey } from '@/lib/i18n';
import { useTheme } from '@/lib/theme';
import { cn } from '@/lib/utils';

interface NavItem {
    to: string;
    label: TKey;
    icon: ComponentType<{ className?: string }>;
    perms: string[];
    badge?: 'approvals';
}

const NAV: { label: TKey; items: NavItem[] }[] = [
    { label: 'nav.overview', items: [{ to: '/', label: 'nav.dashboard', icon: LayoutDashboard, perms: ['dashboard.view'] }] },
    {
        label: 'nav.reporting',
        items: [
            { to: '/sales-reports', label: 'nav.salesReports', icon: BarChart3, perms: ['reports.view'] },
            { to: '/reports/new', label: 'nav.createReport', icon: PlusCircle, perms: ['reports.create'] },
            { to: '/approvals', label: 'nav.approvals', icon: CheckCircle2, perms: ['reports.review'], badge: 'approvals' },
            { to: '/reports', label: 'nav.history', icon: History, perms: ['reports.view'] },
        ],
    },
    {
        label: 'nav.analytics',
        items: [
            { to: '/daily', label: 'nav.daily', icon: CalendarDays, perms: ['reports.view'] },
            { to: '/monthly', label: 'nav.monthly', icon: CalendarRange, perms: ['reports.view'] },
            { to: '/purchased', label: 'nav.purchased', icon: ShoppingCart, perms: ['reports.view'] },
            { to: '/free', label: 'nav.free', icon: Gift, perms: ['reports.view'] },
        ],
    },
    {
        label: 'nav.master',
        items: [
            { to: '/branches', label: 'nav.branches', icon: Building2, perms: ['branches.manage'] },
            { to: '/brands', label: 'nav.brands', icon: Tags, perms: ['brands.manage'] },
            { to: '/products', label: 'nav.products', icon: Package, perms: ['products.manage'] },
        ],
    },
    {
        label: 'nav.system',
        items: [
            { to: '/users', label: 'nav.users', icon: Users, perms: ['users.manage'] },
            { to: '/telegram', label: 'nav.telegram', icon: Send, perms: ['telegram.manage'] },
            { to: '/audit-logs', label: 'nav.audit', icon: ShieldCheck, perms: ['audit.view'] },
            { to: '/settings', label: 'nav.settings', icon: Settings, perms: ['settings.manage'] },
        ],
    },
];

function Sidebar({ onNavigate }: { onNavigate?: () => void }) {
    const { t } = useI18n();
    const { can, user } = useAuth();
    const { data: pending } = useQuery({
        queryKey: ['approvals-count'],
        queryFn: async () => (await api.get('/reports', { params: { review_queue: 1, per_page: 5 } })).data.meta.total as number,
        enabled: can('reports.review') && !!user?.require_approval,
        refetchInterval: 60_000,
    });

    return (
        <nav className="flex h-full flex-col">
            <div className="flex h-14 shrink-0 items-center gap-2.5 border-b border-line px-5">
                <div className="flex size-7 items-center justify-center rounded-lg bg-primary text-primary-fg">
                    <BarChart3 className="size-4" />
                </div>
                <div className="leading-tight">
                    <div className="text-sm font-semibold">KneaYerng</div>
                    <div className="text-[11px] text-muted">Reporting</div>
                </div>
            </div>
            <div className="flex-1 space-y-5 overflow-y-auto px-3 py-4">
            {NAV.map((group) => {
                // The Approval Center is only needed when reports require approval.
                const items = group.items.filter((i) => can(...i.perms) && (i.badge !== 'approvals' || !!user?.require_approval));
                if (!items.length) return null;
                return (
                    <div key={group.label}>
                        {group.label !== 'nav.overview' && <div className="px-2.5 pb-1.5 text-xs font-medium text-muted">{t(group.label)}</div>}
                        <ul className="space-y-0.5">
                            {items.map((item) => (
                                <li key={item.to}>
                                    <NavLink
                                        to={item.to}
                                        end={item.to === '/' || item.to === '/reports'}
                                        onClick={onNavigate}
                                        className={({ isActive }) =>
                                            cn(
                                                'flex h-9 items-center gap-2.5 rounded-lg px-2.5 text-sm transition-colors',
                                                isActive ? 'bg-primary-soft font-medium text-primary' : 'text-fg/75 hover:bg-neutral-soft hover:text-fg',
                                            )
                                        }
                                    >
                                        <item.icon className="size-4 shrink-0" />
                                        <span className="truncate">{t(item.label)}</span>
                                        {item.badge === 'approvals' && !!pending && (
                                            <span className="ml-auto rounded-md bg-warning-soft px-1.5 text-xs font-semibold text-warning tabular">{pending}</span>
                                        )}
                                    </NavLink>
                                </li>
                            ))}
                        </ul>
                    </div>
                );
            })}
            </div>
        </nav>
    );
}

function TopBar({ onMenu }: { onMenu: () => void }) {
    const { user, logout } = useAuth();
    const { t, locale, setLocale } = useI18n();
    const { theme, setTheme } = useTheme();
    const ThemeIcon = theme === 'dark' ? Moon : theme === 'light' ? Sun : Monitor;

    const changeLocale = (l: 'en' | 'km') => {
        setLocale(l);
        api.put('/auth/profile', { locale: l }).catch(() => {});
    };

    const menuItem = 'flex cursor-pointer items-center gap-2 rounded-lg px-2.5 py-2 text-sm outline-none data-[highlighted]:bg-neutral-soft';
    const menuContent = 'card z-50 min-w-44 p-1 shadow-xl';

    return (
        <header className="sticky top-0 z-30 flex h-14 items-center gap-1.5 border-b border-line bg-surface/90 px-4 backdrop-blur-xl sm:px-6">
            <button className="-ml-1 rounded-lg p-2 text-muted hover:bg-neutral-soft lg:hidden cursor-pointer" onClick={onMenu} aria-label="Open menu">
                <Menu className="size-5" />
            </button>
            <div className="flex-1" />
            <div className="mr-1 flex rounded-lg bg-neutral-soft p-0.5 text-xs font-medium">
                {(['en', 'km'] as const).map((l) => (
                    <button
                        key={l}
                        onClick={() => changeLocale(l)}
                        className={cn('rounded-md px-2.5 py-1 cursor-pointer', locale === l ? 'bg-surface text-fg shadow-sm' : 'text-muted hover:text-fg')}
                    >
                        {l === 'en' ? 'EN' : 'ខ្មែរ'}
                    </button>
                ))}
            </div>
            <DM.Root>
                <DM.Trigger className="rounded-lg p-2 text-muted hover:bg-neutral-soft hover:text-fg cursor-pointer" aria-label="Theme">
                    <ThemeIcon className="size-4" />
                </DM.Trigger>
                <DM.Portal>
                    <DM.Content align="end" sideOffset={6} className={menuContent}>
                        {(
                            [
                                ['light', Sun, 'theme.light'],
                                ['dark', Moon, 'theme.dark'],
                                ['system', Monitor, 'theme.system'],
                            ] as const
                        ).map(([value, Icon, label]) => (
                            <DM.Item key={value} className={menuItem} onSelect={() => setTheme(value)}>
                                <Icon className="size-4" /> {t(label)}
                                {theme === value && <span className="ml-auto text-primary">•</span>}
                            </DM.Item>
                        ))}
                    </DM.Content>
                </DM.Portal>
            </DM.Root>
            <DM.Root>
                <DM.Trigger className="flex items-center gap-2 rounded-lg py-1 pr-2 pl-1 hover:bg-neutral-soft cursor-pointer">
                    <span className="flex size-7 items-center justify-center rounded-full bg-primary-soft text-[11px] font-semibold text-primary">
                        {user?.name.split(' ').map((p) => p[0]).slice(0, 2).join('').toUpperCase()}
                    </span>
                    <span className="hidden text-sm font-medium sm:block">{user?.name}</span>
                </DM.Trigger>
                <DM.Portal>
                    <DM.Content align="end" sideOffset={6} className={cn(menuContent, 'w-60')}>
                        <div className="px-2.5 py-2">
                            <div className="text-sm font-medium">{user?.name}</div>
                            <div className="text-xs text-primary">{user?.role?.name}</div>
                            <div className="text-xs text-muted">{user?.email ?? user?.username}</div>
                            <div className="mt-1.5 text-xs text-muted">
                                {user?.all_branches ? t('common.allBranches') : user?.branches.map((b) => b.name).join(', ') || '—'}
                            </div>
                        </div>
                        <DM.Separator className="my-1 h-px bg-line" />
                        <DM.Item className={cn(menuItem, 'text-danger')} onSelect={() => logout()}>
                            <LogOut className="size-4" /> {t('auth.logout')}
                        </DM.Item>
                    </DM.Content>
                </DM.Portal>
            </DM.Root>
        </header>
    );
}

export function AppLayout() {
    const [open, setOpen] = useState(false);
    const location = useLocation();
    useEffect(() => setOpen(false), [location.pathname]);

    return (
        <div className="min-h-dvh lg:pl-60">
            <aside className="fixed inset-y-0 left-0 z-40 hidden w-60 border-r border-line bg-surface lg:block">
                <Sidebar />
            </aside>
            {open && (
                <div className="fixed inset-0 z-40 lg:hidden">
                    <div className="absolute inset-0 bg-slate-950/40" onClick={() => setOpen(false)} />
                    <aside className="absolute inset-y-0 left-0 w-64 max-w-[85vw] border-r border-line bg-surface shadow-2xl">
                        <button className="absolute top-4 right-3 rounded-lg p-1.5 text-muted hover:bg-neutral-soft cursor-pointer" onClick={() => setOpen(false)} aria-label="Close menu">
                            <X className="size-5" />
                        </button>
                        <Sidebar onNavigate={() => setOpen(false)} />
                    </aside>
                </div>
            )}
            <div className="min-w-0">
                <TopBar onMenu={() => setOpen(true)} />
                <main className="mx-auto max-w-[1320px] px-4 py-6 sm:px-6 lg:px-8">
                    <Outlet />
                </main>
            </div>
        </div>
    );
}


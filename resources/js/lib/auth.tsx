import { useQuery, useQueryClient } from '@tanstack/react-query';
import { createContext, useCallback, useContext, useEffect, type ReactNode } from 'react';
import { api, ensureCsrfCookie } from './api';
import { useI18n } from './i18n';
import type { User } from './types';

interface Auth {
    user: User | null;
    loading: boolean;
    login: (login: string, password: string, remember: boolean) => Promise<void>;
    logout: () => Promise<void>;
    can: (...permissions: string[]) => boolean;
}

const AuthContext = createContext<Auth | null>(null);

export function AuthProvider({ children }: { children: ReactNode }) {
    const qc = useQueryClient();
    const { setLocale } = useI18n();

    const { data: user, isLoading } = useQuery({
        queryKey: ['me'],
        queryFn: async () => {
            try {
                return (await api.get<{ user: User }>('/auth/me')).data.user;
            } catch {
                return null;
            }
        },
        staleTime: 5 * 60_000,
    });

    useEffect(() => {
        const onExpired = () => qc.setQueryData(['me'], null);
        window.addEventListener('auth:expired', onExpired);
        return () => window.removeEventListener('auth:expired', onExpired);
    }, [qc]);

    const login = useCallback(
        async (login: string, password: string, remember: boolean) => {
            await ensureCsrfCookie();
            const { data } = await api.post<{ user: User }>('/auth/login', { login, password, remember });
            setLocale(data.user.locale);
            qc.setQueryData(['me'], data.user);
        },
        [qc, setLocale],
    );

    const logout = useCallback(async () => {
        try {
            await api.post('/auth/logout');
        } finally {
            qc.clear();
            qc.setQueryData(['me'], null);
        }
    }, [qc]);

    const can = useCallback(
        (...permissions: string[]) => !!user && (user.role?.slug === 'super_admin' || permissions.some((p) => user.permissions.includes(p))),
        [user],
    );

    return <AuthContext.Provider value={{ user: user ?? null, loading: isLoading, login, logout, can }}>{children}</AuthContext.Provider>;
}

export function useAuth() {
    const ctx = useContext(AuthContext);
    if (!ctx) throw new Error('useAuth outside provider');
    return ctx;
}

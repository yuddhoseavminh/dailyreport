import { useQuery } from '@tanstack/react-query';
import { useState } from 'react';
import { api } from './api';
import type { Lookups } from './types';

export function useLookups() {
    return useQuery({
        queryKey: ['lookups'],
        queryFn: async () => (await api.get<Lookups>('/lookups')).data,
        staleTime: 5 * 60_000,
    });
}

/** Filter state that resets pagination whenever a filter changes. */
export function useFilters<T extends Record<string, string>>(initial: T) {
    const [filters, setFilters] = useState<T>(initial);
    const [page, setPage] = useState(1);
    const set = (key: keyof T, value: string) => {
        setFilters((f) => ({ ...f, [key]: value }));
        setPage(1);
    };
    return { filters, set, page, setPage };
}

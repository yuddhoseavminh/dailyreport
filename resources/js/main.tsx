import { QueryClient, QueryClientProvider } from '@tanstack/react-query';
import { StrictMode } from 'react';
import { createRoot } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { Toaster } from 'sonner';
import { App } from './App';
import { AuthProvider } from './lib/auth';
import { I18nProvider } from './lib/i18n';
import { ThemeProvider } from './lib/theme';

// After an update, a page that was already open asks for files that no longer exist: reload it once.
window.addEventListener('vite:preloadError', () => {
    const last = Number(sessionStorage.getItem('reloaded-at') ?? 0);
    if (Date.now() - last < 10_000) return;
    sessionStorage.setItem('reloaded-at', String(Date.now()));
    window.location.reload();
});

const queryClient = new QueryClient({
    defaultOptions: {
        queries: { retry: 1, refetchOnWindowFocus: false, staleTime: 30_000 },
    },
});

createRoot(document.getElementById('app')!).render(
    <StrictMode>
        <ThemeProvider>
            <I18nProvider>
                <QueryClientProvider client={queryClient}>
                    <BrowserRouter>
                        <AuthProvider>
                            <App />
                            <Toaster position="top-right" richColors closeButton />
                        </AuthProvider>
                    </BrowserRouter>
                </QueryClientProvider>
            </I18nProvider>
        </ThemeProvider>
    </StrictMode>,
);

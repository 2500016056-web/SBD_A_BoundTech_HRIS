import React, { useCallback, useEffect, useRef, useState } from 'react';

const STORAGE_KEY = 'boundtech-theme';
const PAGE_BG = { light: '#FCFCFE', dark: '#0B1018' };

function readStoredTheme() {
    try {
        const stored = window.localStorage.getItem(STORAGE_KEY);
        return stored === 'light' || stored === 'dark' ? stored : null;
    } catch {
        return null;
    }
}

function readInitialTheme() {
    if (typeof window === 'undefined') {
        return 'light';
    }
    const stored = readStoredTheme();
    if (stored) {
        return stored;
    }
    return window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches
        ? 'dark'
        : 'light';
}

/**
 * Tema terang/gelap untuk Landing dan portal pendaftaran.
 * Pilihan disimpan di localStorage; tanpa pilihan, mengikuti preferensi sistem.
 *
 * @param {{ enabled?: boolean }} options
 * @returns {{ theme: 'light'|'dark', isDark: boolean, toggleTheme: () => void, themeClassName: string }}
 */
export function useTheme({ enabled = true } = {}) {
    const [theme, setTheme] = useState(readInitialTheme);
    const [switching, setSwitching] = useState(false);
    const switchTimer = useRef(null);

    useEffect(() => {
        if (!enabled || typeof window === 'undefined' || !window.matchMedia) {
            return undefined;
        }
        const mq = window.matchMedia('(prefers-color-scheme: dark)');
        const onChange = (event) => {
            if (!readStoredTheme()) {
                setTheme(event.matches ? 'dark' : 'light');
            }
        };
        mq.addEventListener('change', onChange);
        return () => mq.removeEventListener('change', onChange);
    }, [enabled]);

    useEffect(() => {
        if (!enabled || typeof document === 'undefined') {
            return undefined;
        }
        const root = document.documentElement;
        const previousBg = root.style.backgroundColor;
        const previousScheme = root.style.colorScheme;
        root.style.backgroundColor = PAGE_BG[theme];
        root.style.colorScheme = theme;
        return () => {
            root.style.backgroundColor = previousBg;
            root.style.colorScheme = previousScheme;
        };
    }, [enabled, theme]);

    useEffect(() => () => clearTimeout(switchTimer.current), []);

    const toggleTheme = useCallback(() => {
        setSwitching(true);
        clearTimeout(switchTimer.current);
        switchTimer.current = setTimeout(() => setSwitching(false), 420);
        setTheme((previous) => {
            const next = previous === 'dark' ? 'light' : 'dark';
            try {
                window.localStorage.setItem(STORAGE_KEY, next);
            } catch {
                /* localStorage tidak tersedia: pilihan hanya berlaku di sesi ini */
            }
            return next;
        });
    }, []);

    const isDark = enabled && theme === 'dark';

    return {
        theme,
        isDark,
        toggleTheme,
        themeClassName: `${isDark ? 'cd-dark' : ''} ${enabled && switching ? 'cd-theme-switching' : ''}`.trim(),
    };
}

/**
 * Tombol ikon bulat. `variant="sky"` untuk header transparan di atas hero biru.
 */
export function ThemeToggle({ isDark, onToggle, variant = 'default', className = '' }) {
    const label = isDark ? 'Gunakan mode terang' : 'Gunakan mode gelap';
    const iconBase =
        'absolute h-[18px] w-[18px] transition-[transform,opacity] duration-[320ms] ease-[cubic-bezier(0.22,1,0.36,1)] motion-reduce:transition-none';

    return (
        <button
            type="button"
            onClick={onToggle}
            aria-label={label}
            aria-pressed={isDark}
            title={label}
            className={`relative inline-flex h-10 w-10 shrink-0 items-center justify-center overflow-hidden rounded-full border transition-colors duration-[160ms] ease-[cubic-bezier(0.22,1,0.36,1)] focus-visible:outline-2 focus-visible:outline-offset-2 ${
                variant === 'sky'
                    ? 'border-white/25 bg-white/[0.12] text-white hover:bg-white/[0.2] focus-visible:outline-white'
                    : 'border-(--cd-ink)/[0.12] bg-(--cd-card) text-(--cd-ink) hover:border-(--cd-ink)/[0.2] hover:bg-(--cd-surface) focus-visible:outline-(--cd-primary)'
            } ${className}`}
        >
            <svg
                className={`${iconBase} ${isDark ? 'rotate-0 scale-100 opacity-100' : '-rotate-90 scale-50 opacity-0'}`}
                viewBox="0 0 20 20"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.6"
                strokeLinecap="round"
                aria-hidden="true"
            >
                <circle cx="10" cy="10" r="3.5" />
                <path d="M10 2.5V4M10 16V17.5M2.5 10H4M16 10H17.5M4.7 4.7L5.76 5.76M14.24 14.24L15.3 15.3M4.7 15.3L5.76 14.24M14.24 5.76L15.3 4.7" />
            </svg>
            <svg
                className={`${iconBase} ${isDark ? 'rotate-90 scale-50 opacity-0' : 'rotate-0 scale-100 opacity-100'}`}
                viewBox="0 0 20 20"
                fill="none"
                stroke="currentColor"
                strokeWidth="1.6"
                strokeLinecap="round"
                strokeLinejoin="round"
                aria-hidden="true"
            >
                <path d="M16.5 12.2A6.75 6.75 0 0 1 7.8 3.5 6.75 6.75 0 1 0 16.5 12.2Z" />
            </svg>
        </button>
    );
}

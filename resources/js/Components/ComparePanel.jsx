import React, { memo, useCallback, useEffect, useId, useLayoutEffect, useMemo, useReducer, useRef, useState } from 'react';
import { useRemember } from '@inertiajs/react';

/* ============================================================================
   TOKEN & HELPER BERSAMA (dipakai juga oleh FlashSale.jsx)
   ============================================================================ */
export const MODE_COLOR = { '2PL': '#1257E3', OCC: '#0B1220' };
export const ROLLBACK_COLOR = '#C5221F';
export const PHASE_WAIT_COLOR = '#DCEBFD';

export const MODE_NAME = { '2PL': 'Strict 2PL', OCC: 'OCC' };

export const ALASAN_LABEL = {
    kuota_habis: 'Kuota habis',
    konflik_versi: 'Konflik versi',
    lock_timeout: 'Lock timeout',
    deadlock: 'Deadlock',
    nama_duplikat: 'Nama duplikat',
    lowongan_tutup: 'Lowongan tutup',
    error: 'Error',
};

/** Arti fase per protokol (waktu_mulai -> waktu_validasi -> waktu_selesai). */
export const PHASE_SEMANTICS = {
    '2PL': {
        boundary: 'Dapat lock',
        phase1: 'menunggu lock',
        phase2: 'menahan lock',
        phase1Long: 'Fase 1: antre menunggu Exclusive Lock (SELECT ... FOR UPDATE).',
        phase2Long: 'Fase 2: lock dipegang selama jeda, tulis, dan commit.',
    },
    OCC: {
        boundary: 'Selesai baca',
        phase1: 'baca + jeda',
        phase2: 'validasi + commit',
        phase1Long: 'Fase 1: kerja optimistik, membaca snapshot versi lalu jeda tanpa lock.',
        phase2Long: 'Fase 2: validasi versi lalu commit, atau rollback bila versi berubah.',
    },
};

export function parseTs(ts) {
    if (!ts || typeof ts !== 'string') {
        return null;
    }
    const parsed = Date.parse(ts.trim().replace(' ', 'T'));
    return Number.isNaN(parsed) ? null : parsed;
}

export function formatDurasi(ms) {
    if (ms === null || ms === undefined || !Number.isFinite(Number(ms))) {
        return '—';
    }
    const value = Number(ms);
    if (Math.abs(value) >= 1000) {
        return `${(value / 1000).toFixed(2)} dtk`;
    }
    return `${Math.round(value)} ms`;
}

function formatAngka(value) {
    if (value === null || value === undefined || !Number.isFinite(Number(value))) {
        return '—';
    }
    return String(value);
}

function formatPersen(value) {
    if (value === null || value === undefined || !Number.isFinite(Number(value))) {
        return '—';
    }
    return `${Number(value).toFixed(1)}%`;
}

function formatThroughput(value) {
    if (value === null || value === undefined || !Number.isFinite(Number(value))) {
        return '—';
    }
    return `${Number(value).toFixed(2)} /dtk`;
}

function formatTanggal(ts) {
    const ms = parseTs(ts);
    if (ms === null) {
        return ts || '—';
    }
    const d = new Date(ms);
    const pad = (n) => String(n).padStart(2, '0');
    return `${pad(d.getDate())}/${pad(d.getMonth() + 1)} ${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
}

/** Waktu klien yang berdetak hanya selama `active` (untuk transaksi Waiting). */
export function useNowTicker(active, intervalMs = 250) {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        if (!active) {
            return undefined;
        }
        setNow(Date.now());
        const timer = setInterval(() => setNow(Date.now()), intervalMs);
        return () => clearInterval(timer);
    }, [active, intervalMs]);

    return now;
}

/* Salinan dari Landing.jsx: Reduced Motion, Save-Data, atau perangkat <= 4 core */
export function useCalmMode() {
    const [calm, setCalm] = useState(false);

    useEffect(() => {
        if (typeof window === 'undefined') {
            return undefined;
        }

        const evaluate = () => {
            const reduced =
                window.matchMedia &&
                window.matchMedia('(prefers-reduced-motion: reduce)').matches;
            const saveData = Boolean(navigator.connection && navigator.connection.saveData);
            const lowCores =
                typeof navigator.hardwareConcurrency === 'number' &&
                navigator.hardwareConcurrency <= 4;

            setCalm(Boolean(reduced || saveData || lowCores));
        };

        evaluate();

        if (!window.matchMedia) {
            return undefined;
        }
        const mq = window.matchMedia('(prefers-reduced-motion: reduce)');
        mq.addEventListener('change', evaluate);
        return () => mq.removeEventListener('change', evaluate);
    }, []);

    return calm;
}

/* Salinan dari Landing.jsx: reveal halus saat blok masuk layar */
export function RevealBlock({ children, className = '', delay = 0, calmMode = false }) {
    const ref = useRef(null);
    const [shown, setShown] = useState(calmMode);

    useEffect(() => {
        if (calmMode) {
            setShown(true);
            return undefined;
        }
        const el = ref.current;
        if (!el) {
            return undefined;
        }

        const observer = new IntersectionObserver(
            ([entry]) => {
                if (entry.isIntersecting) {
                    setShown(true);
                    observer.disconnect();
                }
            },
            { threshold: 0.1, rootMargin: '0px 0px -40px 0px' }
        );

        observer.observe(el);
        return () => observer.disconnect();
    }, [calmMode]);

    return (
        <div
            ref={ref}
            style={{ transitionDelay: calmMode ? '0ms' : `${delay}ms` }}
            className={`transition-all duration-[640ms] ease-[cubic-bezier(0.22,1,0.36,1)] ${
                shown ? 'translate-y-0 opacity-100' : 'translate-y-4 opacity-0'
            } ${className}`}
        >
            {children}
        </div>
    );
}

/** Lebar elemen via ResizeObserver. Mengembalikan callback ref, jadi aman bila elemennya berganti. */
function useElementWidth(fallback = 560) {
    const [element, setElement] = useState(null);
    const [width, setWidth] = useState(fallback);

    useLayoutEffect(() => {
        if (!element) {
            return undefined;
        }
        /* Ukur sebelum paint supaya frame pertama tidak memakai lebar fallback. */
        const initial = Math.round(element.getBoundingClientRect().width);
        if (initial > 0) {
            setWidth(initial);
        }
        if (typeof ResizeObserver === 'undefined') {
            return undefined;
        }
        const observer = new ResizeObserver(([entry]) => {
            const next = Math.round(entry.contentRect.width);
            if (next > 0) {
                setWidth(next);
            }
        });
        observer.observe(element);
        return () => observer.disconnect();
    }, [element]);

    return [setElement, width];
}

function niceStep(max, count) {
    if (!(max > 0)) {
        return 1;
    }
    const raw = max / Math.max(1, count);
    const magnitude = 10 ** Math.floor(Math.log10(raw));
    const normalized = raw / magnitude;
    const step = normalized <= 1 ? 1 : normalized <= 2 ? 2 : normalized <= 5 ? 5 : 10;
    return step * magnitude;
}

function niceCeil(max) {
    if (!(max > 0)) {
        return 1000;
    }
    const step = niceStep(max, 5);
    return Math.ceil(max / step) * step;
}

function buildTicks(domainMax, count) {
    const step = niceStep(domainMax, count);
    const ticks = [];
    for (let v = 0; v <= domainMax + step * 1e-6; v += step) {
        ticks.push(Math.round(v));
    }
    return ticks;
}

function formatAxis(ms) {
    if (ms >= 1000) {
        return `${Number((ms / 1000).toFixed(1))} dtk`;
    }
    return `${ms} ms`;
}

function safeId(raw) {
    return String(raw).replace(/[^a-zA-Z0-9_-]/g, '');
}

/* ============================================================================
   KOMPONEN UI KECIL
   ============================================================================ */
/* Kartu dashboard: sama dengan kartu lain di monitor (16px, border tipis, tanpa tray). */
function TrayCard({ labelledBy, children }) {
    return (
        <section
            aria-labelledby={labelledBy}
            className="rounded-[16px] border border-[#0B1220]/[0.08] bg-white p-5"
        >
            {children}
        </section>
    );
}

function CardHeader({ id, title, subtitle, right = null }) {
    return (
        <div className="flex flex-wrap items-start justify-between gap-3 border-b border-[#0B1220]/[0.08] pb-3">
            <div className="min-w-0 max-w-[620px]">
                <h3
                    id={id}
                    className="font-figtree text-[16px] font-semibold leading-[1.3] text-[#0B1220]"
                >
                    {title}
                </h3>
                {subtitle && (
                    <p className="mt-0.5 text-pretty text-[12px] leading-[1.5] text-[#5A6475]">
                        {subtitle}
                    </p>
                )}
            </div>
            {right}
        </div>
    );
}

export function ModeTag({ mode, className = '' }) {
    return (
        <span className={`inline-flex items-center gap-1.5 ${className}`}>
            <span
                aria-hidden="true"
                className={`inline-block h-2.5 w-2.5 ${mode === 'OCC' ? 'rounded-[3px]' : 'rounded-full'}`}
                style={{ backgroundColor: MODE_COLOR[mode] ?? '#7C8799' }}
            />
            <span className="font-medium text-[#0B1220]">{MODE_NAME[mode] ?? mode}</span>
        </span>
    );
}

function StatusBadge({ ok, okText = 'Lolos', failText = 'Gagal' }) {
    return (
        <span
            className={`inline-flex h-6 shrink-0 items-center gap-1.5 rounded-full px-2.5 text-[13px] font-medium ${
                ok ? 'bg-[#DFF5E4] text-[#176B39]' : 'bg-[#FDE7E5] text-[#C5221F]'
            }`}
        >
            {ok ? (
                <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                    <path d="M3.5 8.5L6.5 11.5L12.5 4.5" />
                </svg>
            ) : (
                <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" aria-hidden="true">
                    <path d="M4.5 4.5L11.5 11.5M11.5 4.5L4.5 11.5" />
                </svg>
            )}
            {ok ? okText : failText}
        </span>
    );
}

export function SegmentedControl({ options, value, onChange, ariaLabel, calmMode = false }) {
    const index = Math.max(
        0,
        options.findIndex((option) => option.value === value)
    );
    const count = options.length;

    return (
        <div
            role="radiogroup"
            aria-label={ariaLabel}
            className="relative inline-grid rounded-full bg-[#EEF2F8] p-1"
            style={{ gridTemplateColumns: `repeat(${count}, minmax(0, 1fr))` }}
        >
            <span
                aria-hidden="true"
                className={`pointer-events-none absolute inset-y-1 left-1 rounded-full border border-[#0B1220]/[0.08] bg-white ease-[cubic-bezier(0.22,1,0.36,1)] ${
                    calmMode ? '' : 'transition-transform duration-[320ms]'
                }`}
                style={{
                    width: `calc((100% - 8px) / ${count})`,
                    transform: `translateX(${index * 100}%)`,
                }}
            />
            {options.map((option) => {
                const selected = option.value === value;
                return (
                    <button
                        key={option.value}
                        type="button"
                        role="radio"
                        aria-checked={selected}
                        onClick={() => onChange(option.value)}
                        className={`relative z-10 h-8 whitespace-nowrap rounded-full px-3.5 text-[13px] font-medium transition-colors duration-[160ms] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1257E3] ${
                            selected ? 'text-[#0B1220]' : 'text-[#5A6475] hover:text-[#0B1220]'
                        }`}
                    >
                        {option.label}
                    </button>
                );
            })}
        </div>
    );
}

/* ============================================================================
   1. BUKTI KEBENARAN
   ============================================================================ */
function IntegrityCard({ integritas, ringkasan, kuotaAwal }) {
    const headingId = useId();

    if (!integritas) {
        return (
            <TrayCard labelledBy={headingId}>
                <CardHeader id={headingId} title="Bukti kebenaran data" />
                <p className="mt-5 rounded-[14px] border border-[#0B1220]/[0.08] bg-[#FCFCFE] p-5 text-[14px] text-[#5A6475]">
                    Data integritas tidak dikirim server untuk halaman ini.
                </p>
            </TrayCard>
        );
    }

    const committed2pl = Number(ringkasan?.['2PL']?.committed) || 0;
    const committedOcc = Number(ringkasan?.OCC?.committed) || 0;
    const n2pl = Number(ringkasan?.['2PL']?.n_request) || 0;
    const nOcc = Number(ringkasan?.OCC?.n_request) || 0;
    const selisih = Number(integritas.selisih) || 0;

    const checks = [
        {
            key: 'kuota',
            label: `Jumlah pelamar tidak melebihi kuota awal (${kuotaAwal})`,
            ok: Boolean(integritas.kuota_tidak_melebihi),
        },
        {
            key: 'sisa',
            label: 'Sisa kuota tidak negatif',
            ok: Boolean(integritas.sisa_tidak_negatif),
        },
        {
            key: 'ganda',
            label: 'Tidak ada nama pelamar ganda',
            ok: Boolean(integritas.tanpa_nama_ganda),
        },
        {
            key: 'selisih',
            label: `Selisih pelamar dan kursi terpakai = 0 (saat ini ${selisih})`,
            ok: selisih === 0,
        },
    ];
    const allPass = checks.every((check) => check.ok);

    let message;
    if (!allPass) {
        message = 'Ada syarat yang gagal pada state database saat ini. Periksa log transaksi untuk mencari penyebabnya.';
    } else if (n2pl === 0 && nOcc === 0) {
        message = 'Semua syarat terpenuhi, tetapi belum ada transaksi pada ronde ini.';
    } else if (n2pl === 0 || nOcc === 0) {
        message = `Semua syarat terpenuhi. Baru ${n2pl === 0 ? 'OCC' : 'Strict 2PL'} yang punya transaksi pada ronde ini.`;
    } else {
        message =
            'Kedua metode sama-sama aman: kuota tidak terlampaui, sisa tidak negatif, dan tidak ada nama ganda. Perbedaannya ada pada waktu dan penyebab gagal, bukan pada kebenaran data.';
    }

    return (
        <TrayCard labelledBy={headingId}>
            <CardHeader
                id={headingId}
                title="Bukti kebenaran data"
                subtitle="Diperiksa pada state database saat ini, mencakup transaksi kedua mode sejak reset terakhir."
                right={<StatusBadge ok={allPass} okText="Semua lolos" failText="Ada yang gagal" />}
            />

            <ul className="mt-6 divide-y divide-[#0B1220]/[0.08] rounded-[14px] border border-[#0B1220]/[0.08] bg-white">
                {checks.map((check) => (
                    <li key={check.key} className="flex items-center justify-between gap-3 px-4 py-3 text-[14px]">
                        <span className="text-[#0B1220]">{check.label}</span>
                        <StatusBadge ok={check.ok} />
                    </li>
                ))}
            </ul>

            <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
                {[
                    { key: '2PL', value: committed2pl, n: n2pl },
                    { key: 'OCC', value: committedOcc, n: nOcc },
                ].map((item) => (
                    <div key={item.key} className="rounded-[14px] border border-[#0B1220]/[0.08] bg-[#FCFCFE] p-4">
                        <ModeTag mode={item.key} className="text-[13px]" />
                        <p className="mt-2 flex items-baseline gap-1.5">
                            <span className="tabular-figures text-[24px] font-semibold leading-none tracking-[-0.03em] text-[#0B1220]">
                                {item.value}
                            </span>
                            <span className="tabular-figures text-[13px] text-[#5A6475]">
                                committed dari {item.n} request
                            </span>
                        </p>
                    </div>
                ))}
                <div className="rounded-[14px] border border-[#0B1220]/[0.08] bg-[#FCFCFE] p-4">
                    <span className="text-[13px] font-medium text-[#0B1220]">Total committed</span>
                    <p className="mt-2 flex items-baseline gap-1.5">
                        <span className="tabular-figures text-[24px] font-semibold leading-none tracking-[-0.03em] text-[#0B1220]">
                            {committed2pl + committedOcc}
                        </span>
                        <span className="tabular-figures text-[13px] text-[#5A6475]">
                            dari kuota {kuotaAwal}
                        </span>
                    </p>
                </div>
            </div>

            <p
                className={`mt-4 rounded-[14px] px-4 py-3 text-[14px] leading-[1.5] ${
                    allPass ? 'bg-[#DFF5E4] text-[#176B39]' : 'bg-[#FDE7E5] text-[#C5221F]'
                }`}
            >
                {message}
            </p>
        </TrayCard>
    );
}

/* ============================================================================
   2. TABEL BERDAMPINGAN
   ============================================================================ */
const METRIC_GROUPS = [
    {
        title: 'Hasil',
        rows: [
            { key: 'n_request', label: 'Jumlah request', fmt: formatAngka, better: null },
            { key: 'committed', label: 'Committed', fmt: formatAngka, better: null },
            { key: 'waiting', label: 'Masih berjalan', fmt: formatAngka, better: null },
            {
                key: 'tingkat_sukses',
                label: 'Tingkat sukses',
                hint: 'commit / (commit + rollback)',
                fmt: formatPersen,
                better: 'higher',
            },
            {
                key: 'throughput_per_detik',
                label: 'Throughput',
                hint: 'commit per detik makespan',
                fmt: formatThroughput,
                better: 'higher',
            },
            {
                key: 'makespan_ms',
                label: 'Makespan',
                hint: 'mulai pertama sampai selesai terakhir',
                fmt: formatDurasi,
                better: 'lower',
            },
        ],
    },
    {
        title: 'Durasi per transaksi',
        rows: [
            { key: 'durasi_avg_ms', label: 'Rata-rata', fmt: formatDurasi, better: 'lower' },
            { key: 'durasi_p50_ms', label: 'p50', fmt: formatDurasi, better: 'lower' },
            { key: 'durasi_p95_ms', label: 'p95', fmt: formatDurasi, better: 'lower' },
            { key: 'durasi_max_ms', label: 'Maksimum', fmt: formatDurasi, better: 'lower' },
            {
                key: 'fase1_avg_ms',
                label: 'Fase 1 rata-rata',
                hint: 'arti berbeda per protokol, tidak dinilai',
                fmt: formatDurasi,
                better: null,
                phase: 1,
            },
            {
                key: 'fase2_avg_ms',
                label: 'Fase 2 rata-rata',
                hint: 'arti berbeda per protokol, tidak dinilai',
                fmt: formatDurasi,
                better: null,
                phase: 2,
            },
        ],
    },
    {
        title: 'Penyebab gagal',
        rows: [
            {
                key: 'gagal_kuota_habis',
                label: 'Kuota habis',
                hint: 'penolakan wajar, tidak dinilai',
                fmt: formatAngka,
                better: null,
            },
            { key: 'gagal_konflik_versi', label: 'Konflik versi', fmt: formatAngka, better: 'lower' },
            { key: 'gagal_lock_timeout', label: 'Lock timeout', fmt: formatAngka, better: 'lower' },
            { key: 'gagal_deadlock', label: 'Deadlock', fmt: formatAngka, better: 'lower' },
            { key: 'gagal_lainnya', label: 'Lainnya', fmt: formatAngka, better: 'lower' },
            {
                key: 'konflik_padahal_kuota_ada',
                label: 'Konflik padahal kuota ada',
                hint: 'konflik versi saat kuota belum habis',
                fmt: formatAngka,
                better: 'lower',
            },
            {
                key: 'waktu_terbuang_ms',
                label: 'Waktu terbuang',
                hint: 'total durasi transaksi yang berakhir konflik versi',
                fmt: formatDurasi,
                better: 'lower',
            },
        ],
    },
];

function pickBetter(a, b, better) {
    if (!better || a === null || a === undefined || b === null || b === undefined) {
        return null;
    }
    const na = Number(a);
    const nb = Number(b);
    if (!Number.isFinite(na) || !Number.isFinite(nb) || na === nb) {
        return null;
    }
    if (better === 'higher') {
        return na > nb ? 0 : 1;
    }
    return na < nb ? 0 : 1;
}

function BetterMark() {
    return (
        <>
            <svg className="h-3.5 w-3.5 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                <path d="M3.5 8.5L6.5 11.5L12.5 4.5" />
            </svg>
            <span className="sr-only">(lebih baik)</span>
        </>
    );
}

/**
 * columns: [{ key, title, mode, n, data }] tepat dua kolom.
 */
export function CompareTable({ columns, caption }) {
    return (
        <div>
            <div className="overflow-x-auto rounded-[14px] border border-[#0B1220]/[0.08] bg-white">
                <table className="w-full min-w-[480px] border-collapse text-left text-[13px]">
                    <caption className="sr-only">{caption}</caption>
                    <thead>
                        <tr className="bg-[#EEF2F8] text-[12px] text-[#5A6475]">
                            <th scope="col" className="px-4 py-2.5 font-medium">
                                Metrik
                            </th>
                            {columns.map((column) => (
                                <th key={column.key} scope="col" className="px-4 py-2.5 text-right font-medium">
                                    <span className="flex flex-col items-end gap-0.5">
                                        <ModeTag mode={column.mode} className="text-[13px]" />
                                        <span className="tabular-figures text-[12px] text-[#5A6475]">
                                            {column.title} · n = {formatAngka(column.n)}
                                        </span>
                                    </span>
                                </th>
                            ))}
                        </tr>
                    </thead>
                    {METRIC_GROUPS.map((group) => (
                        <tbody key={group.title} className="divide-y divide-[#0B1220]/[0.06]">
                            <tr>
                                <th
                                    scope="colgroup"
                                    colSpan={columns.length + 1}
                                    className="px-4 pb-1.5 pt-4 text-[12px] font-medium text-[#7C8799]"
                                >
                                    {group.title}
                                </th>
                            </tr>
                            {group.rows.map((row) => {
                                const values = columns.map((column) => column.data?.[row.key] ?? null);
                                const betterIndex = pickBetter(values[0], values[1], row.better);
                                return (
                                    <tr key={row.key}>
                                        <th scope="row" className="px-4 py-2.5 align-top font-normal">
                                            <span className="block font-medium text-[#0B1220]">{row.label}</span>
                                            {row.hint && (
                                                <span className="block text-[12px] text-[#5A6475]">{row.hint}</span>
                                            )}
                                        </th>
                                        {columns.map((column, idx) => {
                                            const isBetter = betterIndex === idx;
                                            return (
                                                <td
                                                    key={column.key}
                                                    className={`tabular-figures px-4 py-2.5 text-right align-top ${
                                                        isBetter ? 'bg-[#DFF5E4]/60 text-[#176B39]' : 'text-[#0B1220]'
                                                    }`}
                                                >
                                                    <span className="inline-flex items-center justify-end gap-1.5 font-semibold">
                                                        {isBetter && <BetterMark />}
                                                        {row.fmt(values[idx])}
                                                    </span>
                                                    {row.phase && (
                                                        <span className="block text-[12px] font-normal text-[#5A6475]">
                                                            {PHASE_SEMANTICS[column.mode]?.[`phase${row.phase}`] ?? ''}
                                                        </span>
                                                    )}
                                                </td>
                                            );
                                        })}
                                    </tr>
                                );
                            })}
                        </tbody>
                    ))}
                </table>
            </div>
            <p className="mt-3 flex flex-wrap items-center gap-1.5 text-[13px] text-[#5A6475]">
                <span className="inline-flex h-6 items-center gap-1.5 rounded-full bg-[#DFF5E4] px-2.5 font-medium text-[#176B39]">
                    <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                        <path d="M3.5 8.5L6.5 11.5L12.5 4.5" />
                    </svg>
                    lebih baik
                </span>
                menandai sisi yang lebih baik per baris. Baris tanpa tanda tidak dinilai atau nilainya sama.
            </p>
        </div>
    );
}

function LiveCompareCard({ ringkasan }) {
    const headingId = useId();
    const columns = [
        { key: '2PL', title: 'ronde live', mode: '2PL', n: ringkasan?.['2PL']?.n_request ?? null, data: ringkasan?.['2PL'] ?? null },
        { key: 'OCC', title: 'ronde live', mode: 'OCC', n: ringkasan?.OCC?.n_request ?? null, data: ringkasan?.OCC ?? null },
    ];

    return (
        <TrayCard labelledBy={headingId}>
            <CardHeader
                id={headingId}
                title="Metrik berdampingan"
                subtitle="Dihitung server dari log ronde ini. Bandingkan per baris; tidak ada pemenang tunggal karena tiap protokol unggul di hal berbeda."
            />
            <div className="mt-6">
                <CompareTable columns={columns} caption="Metrik Strict 2PL dan OCC pada ronde live" />
            </div>
        </TrayCard>
    );
}

/* ============================================================================
   3 & 4. TIMELINE DAN KURVA KUMULATIF
   ============================================================================ */
function buildTimeline(logs, nowMs) {
    const list = Array.isArray(logs) ? logs : [];
    const byMode = { '2PL': [], OCC: [] };
    let maxEnd = 0;

    ['2PL', 'OCC'].forEach((mode) => {
        const items = list
            .filter((log) => log.mode === mode)
            .map((log) => ({
                log,
                start: parseTs(log.waktu_mulai),
                split: parseTs(log.waktu_validasi),
                end: parseTs(log.waktu_selesai),
            }))
            .filter((item) => item.start !== null);

        if (items.length === 0) {
            return;
        }

        const t0 = Math.min(...items.map((item) => item.start));

        const rows = items
            .map(({ log, start, split, end }) => {
                const running = log.status === 'Waiting' && end === null;
                const effectiveEnd = end !== null ? end : running ? Math.max(start, nowMs) : null;
                if (effectiveEnd === null) {
                    return null;
                }
                const safeEnd = Math.max(start, effectiveEnd);
                const safeSplit = split !== null && split >= start && split <= safeEnd ? split : null;
                return {
                    id: log.id,
                    nama: log.nama_pelamar ?? '',
                    status: log.status,
                    alasan: log.alasan ?? null,
                    running,
                    start: start - t0,
                    split: safeSplit === null ? null : safeSplit - t0,
                    end: safeEnd - t0,
                };
            })
            .filter(Boolean)
            .sort((a, b) => a.start - b.start || a.id - b.id);

        rows.forEach((row) => {
            maxEnd = Math.max(maxEnd, row.end);
        });
        byMode[mode] = rows;
    });

    return { byMode, maxEnd };
}

function rowTitle(row, mode) {
    const semantics = PHASE_SEMANTICS[mode];
    const parts = [`#${row.id} ${row.nama}`.trim(), row.running ? 'berjalan' : row.status];
    if (row.alasan && ALASAN_LABEL[row.alasan]) {
        parts.push(ALASAN_LABEL[row.alasan]);
    }
    if (row.split !== null) {
        parts.push(`fase 1 (${semantics.phase1}) ${formatDurasi(row.split - row.start)}`);
        parts.push(`fase 2 (${semantics.phase2}) ${formatDurasi(row.end - row.split)}`);
    } else {
        parts.push(`batas fase ${row.running ? 'belum tercatat' : 'tidak tercatat'}`);
    }
    parts.push(`total ${formatDurasi(row.end - row.start)}`);
    return parts.join(' · ');
}

const TimelineRow = memo(function TimelineRow({
    y,
    rowHeight,
    labelWidth,
    x1,
    xSplit,
    x2,
    color,
    rollback,
    running,
    id,
    title,
    hatchId,
    rowWidth,
    highlighted,
    onHover,
}) {
    const center = y + rowHeight / 2;
    return (
        <g onMouseEnter={() => onHover(id)}>
            <title>{title}</title>
            <rect
                x="0"
                y={y - 2.5}
                width={rowWidth}
                height={rowHeight + 5}
                rx="4"
                fill={highlighted ? 'rgba(18,87,227,0.07)' : 'transparent'}
            />
            <text
                x={labelWidth - 8}
                y={center}
                textAnchor="end"
                dominantBaseline="central"
                fontSize="11"
                fill="#5A6475"
                style={{ fontVariantNumeric: 'tabular-nums' }}
            >
                #{id}
            </text>
            {xSplit !== null ? (
                <>
                    <rect
                        x={x1}
                        y={y}
                        width={Math.max(0, xSplit - x1)}
                        height={rowHeight}
                        rx="3"
                        fill={PHASE_WAIT_COLOR}
                    />
                    <rect
                        x={xSplit}
                        y={y}
                        width={Math.max(1.5, x2 - xSplit)}
                        height={rowHeight}
                        rx="3"
                        fill={rollback ? `url(#${hatchId})` : color}
                    />
                </>
            ) : (
                <rect
                    x={x1}
                    y={y + 0.5}
                    width={Math.max(1.5, x2 - x1)}
                    height={rowHeight - 1}
                    rx="3"
                    fill={PHASE_WAIT_COLOR}
                    stroke={rollback ? ROLLBACK_COLOR : color}
                    strokeWidth="1.25"
                    strokeDasharray="3 2"
                />
            )}
            {running && (
                <text x={x2 + 5} y={center} dominantBaseline="central" fontSize="10.5" fill="#5A6475">
                    berjalan
                </text>
            )}
        </g>
    );
});

function TimelinePane({ mode, rows, domainMax }) {
    const [containerRef, width] = useElementWidth();
    const titleId = useId();
    const hatchId = `hatch-${safeId(titleId)}`;

    const labelWidth = 44;
    const rightPad = 60;
    const plotWidth = Math.max(40, width - labelWidth - rightPad);
    const rowHeight = 12;
    const gap = 5;
    const axisHeight = 22;
    const height = axisHeight + rows.length * (rowHeight + gap) + 4;
    const scaleX = (t) => labelWidth + (domainMax > 0 ? (t / domainMax) * plotWidth : 0);
    const ticks = buildTicks(domainMax, Math.max(2, Math.floor(plotWidth / 80)));
    const color = MODE_COLOR[mode];
    const [hoveredId, setHoveredId] = useState(null);
    const handleHover = useCallback((rowId) => setHoveredId(rowId), []);
    const hoveredRow = hoveredId === null ? null : rows.find((row) => row.id === hoveredId) ?? null;
    const semantics = PHASE_SEMANTICS[mode];

    return (
        <div className="min-w-0 rounded-[14px] border border-[#0B1220]/[0.08] bg-white p-4">
            <div className="flex items-center justify-between gap-2 text-[13px]">
                <ModeTag mode={mode} />
                <span className="tabular-figures text-[#5A6475]">{rows.length} transaksi</span>
            </div>
            <div className="tabular-figures mt-3 flex min-h-[40px] flex-wrap items-center gap-x-3 gap-y-0.5 rounded-[10px] bg-[#EEF2F8] px-3 py-2 text-[12px] text-[#5A6475]" aria-live="polite">
                {hoveredRow ? (
                    <>
                        <span className="font-semibold text-[#0B1220]">
                            #{hoveredRow.id} {hoveredRow.nama}
                        </span>
                        <span>
                            {hoveredRow.running ? 'berjalan' : hoveredRow.status}
                            {hoveredRow.alasan && ALASAN_LABEL[hoveredRow.alasan] ? ` · ${ALASAN_LABEL[hoveredRow.alasan].toLowerCase()}` : ''}
                        </span>
                        <span>
                            {semantics.phase1}{' '}
                            <strong className="font-semibold text-[#0B1220]">
                                {hoveredRow.split !== null ? formatDurasi(hoveredRow.split - hoveredRow.start) : 'tidak tercatat'}
                            </strong>
                        </span>
                        <span>
                            {semantics.phase2}{' '}
                            <strong className="font-semibold text-[#0B1220]">
                                {hoveredRow.split !== null ? formatDurasi(hoveredRow.end - hoveredRow.split) : 'tidak tercatat'}
                            </strong>
                        </span>
                        <span>
                            mulai +{formatDurasi(hoveredRow.start)} · total{' '}
                            <strong className="font-semibold text-[#0B1220]">{formatDurasi(hoveredRow.end - hoveredRow.start)}</strong>
                        </span>
                    </>
                ) : (
                    <span>Sorot baris untuk melihat durasi tiap fase.</span>
                )}
            </div>
            <div
                ref={containerRef}
                className="mt-2 max-h-[480px] overflow-y-auto"
                onMouseLeave={() => setHoveredId(null)}
            >
                {rows.length === 0 ? (
                    <p className="rounded-[10px] bg-[#FCFCFE] p-4 text-[13px] text-[#5A6475]">
                        Belum ada transaksi {MODE_NAME[mode]} pada log ronde ini.
                    </p>
                ) : (
                    <svg width={width} height={height} role="img" aria-labelledby={titleId} className="block">
                        <title id={titleId}>
                            {`Timeline ${rows.length} transaksi ${MODE_NAME[mode]}, sumbu waktu relatif ke transaksi ${MODE_NAME[mode]} pertama`}
                        </title>
                        <defs>
                            <pattern id={hatchId} width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                                <rect width="6" height="6" fill={ROLLBACK_COLOR} />
                                <line x1="0" y1="0" x2="0" y2="6" stroke="#FFFFFF" strokeWidth="2.2" strokeOpacity="0.55" />
                            </pattern>
                        </defs>
                        {ticks.map((tick) => (
                            <g key={tick}>
                                <line
                                    x1={scaleX(tick)}
                                    x2={scaleX(tick)}
                                    y1={axisHeight - 4}
                                    y2={height}
                                    stroke="rgba(11,18,32,0.08)"
                                />
                                <text
                                    x={scaleX(tick)}
                                    y={10}
                                    textAnchor="middle"
                                    fontSize="10.5"
                                    fill="#5A6475"
                                    style={{ fontVariantNumeric: 'tabular-nums' }}
                                >
                                    {formatAxis(tick)}
                                </text>
                            </g>
                        ))}
                        {rows.map((row, index) => (
                            <TimelineRow
                                key={row.id}
                                y={axisHeight + index * (rowHeight + gap)}
                                rowHeight={rowHeight}
                                labelWidth={labelWidth}
                                x1={scaleX(row.start)}
                                xSplit={row.split === null ? null : scaleX(row.split)}
                                x2={scaleX(row.end)}
                                color={color}
                                rollback={row.status === 'Rolled Back'}
                                running={row.running}
                                id={row.id}
                                title={rowTitle(row, mode)}
                                hatchId={hatchId}
                                rowWidth={width}
                                highlighted={row.id === hoveredId}
                                onHover={handleHover}
                            />
                        ))}
                    </svg>
                )}
            </div>
        </div>
    );
}

function LegendSwatch({ style, className = '' }) {
    return <span aria-hidden="true" className={`inline-block h-3 w-5 shrink-0 rounded-[3px] ${className}`} style={style} />;
}

function TimelineCard({ timeline, domainMax }) {
    const headingId = useId();
    const total = timeline.byMode['2PL'].length + timeline.byMode.OCC.length;

    return (
        <TrayCard labelledBy={headingId}>
            <CardHeader
                id={headingId}
                title="Timeline per transaksi"
                subtitle="Satu baris per transaksi. Sumbu waktu relatif ke transaksi pertama di tiap mode, dengan skala yang sama untuk kedua mode. Antrean 2PL tampak bertangga; kerja OCC tampak paralel."
            />

            <ul className="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-[13px] text-[#5A6475]">
                <li className="flex items-center gap-2">
                    <LegendSwatch style={{ backgroundColor: PHASE_WAIT_COLOR }} />
                    Fase 1 (2PL: menunggu lock, OCC: baca + jeda)
                </li>
                <li className="flex items-center gap-2">
                    <LegendSwatch style={{ backgroundColor: MODE_COLOR['2PL'] }} />
                    Fase 2 2PL (menahan lock)
                </li>
                <li className="flex items-center gap-2">
                    <LegendSwatch style={{ backgroundColor: MODE_COLOR.OCC }} />
                    Fase 2 OCC (validasi + commit)
                </li>
                <li className="flex items-center gap-2">
                    <LegendSwatch
                        style={{
                            backgroundImage: `repeating-linear-gradient(135deg, ${ROLLBACK_COLOR} 0 3px, #F2B8B5 3px 5px)`,
                        }}
                    />
                    Rollback (arsir)
                </li>
                <li className="flex items-center gap-2">
                    <LegendSwatch className="border border-dashed border-[#0B1220]/60" style={{ backgroundColor: PHASE_WAIT_COLOR }} />
                    Batas fase tidak tercatat
                </li>
            </ul>

            {total === 0 ? (
                <p className="mt-5 rounded-[14px] border border-[#0B1220]/[0.08] bg-[#FCFCFE] p-5 text-[14px] text-[#5A6475]">
                    Belum ada transaksi pada log ronde ini. Kirim pendaftaran lewat portal untuk mengisi timeline.
                </p>
            ) : (
                <div className="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <TimelinePane mode="2PL" rows={timeline.byMode['2PL']} domainMax={domainMax} />
                    <TimelinePane mode="OCC" rows={timeline.byMode.OCC} domainMax={domainMax} />
                </div>
            )}
        </TrayCard>
    );
}

function CumulativeCard({ timeline, domainMax, kuotaAwal }) {
    const headingId = useId();
    const titleId = useId();
    const [containerRef, width] = useElementWidth(720);

    const series = useMemo(
        () =>
            ['2PL', 'OCC'].map((mode) => {
                const rows = timeline.byMode[mode];
                const times = rows
                    .filter((row) => row.status === 'Committed')
                    .map((row) => row.end)
                    .sort((a, b) => a - b);
                const lastEnd = rows.reduce((max, row) => Math.max(max, row.end), 0);
                return { mode, times, lastEnd };
            }),
        [timeline]
    );

    const hasCommit = series.some((item) => item.times.length > 0);
    const [hoverT, setHoverT] = useState(null);

    const height = 280;
    const margin = { left: 40, right: 72, top: 28, bottom: 44 };
    const plotWidth = Math.max(40, width - margin.left - margin.right);
    const plotHeight = height - margin.top - margin.bottom;
    const yMax = Math.max(kuotaAwal, ...series.map((item) => item.times.length), 1);
    const scaleX = (t) => margin.left + (domainMax > 0 ? (t / domainMax) * plotWidth : 0);
    const scaleY = (count) => margin.top + plotHeight - (count / yMax) * plotHeight;
    const xTicks = buildTicks(domainMax, Math.max(2, Math.floor(plotWidth / 90)));
    const yTicks = Array.from(new Set([0, Math.round(yMax / 2), yMax]));

    const paths = series.map((item) => {
        let d = `M ${scaleX(0)} ${scaleY(0)}`;
        item.times.forEach((t, index) => {
            d += ` H ${scaleX(t)} V ${scaleY(index + 1)}`;
        });
        d += ` H ${scaleX(Math.max(item.lastEnd, item.times[item.times.length - 1] ?? 0))}`;
        return { ...item, d };
    });

    const labelPositions = paths.map((item) => scaleY(item.times.length));
    if (labelPositions.length === 2 && Math.abs(labelPositions[0] - labelPositions[1]) < 14) {
        labelPositions[1] = labelPositions[0] + 14;
    }

    return (
        <TrayCard labelledBy={headingId}>
            <CardHeader
                id={headingId}
                title="Commit kumulatif terhadap waktu"
                subtitle="Jumlah transaksi Committed yang selesai sampai titik waktu tertentu, relatif ke transaksi pertama tiap mode. Garis putus abu-abu menandai kuota awal."
            />

            <ul className="mt-5 flex flex-wrap gap-x-5 gap-y-2 text-[13px] text-[#5A6475]">
                <li className="flex items-center gap-2">
                    <svg width="24" height="8" aria-hidden="true">
                        <line x1="0" y1="4" x2="24" y2="4" stroke={MODE_COLOR['2PL']} strokeWidth="2" />
                    </svg>
                    Strict 2PL (garis utuh)
                </li>
                <li className="flex items-center gap-2">
                    <svg width="24" height="8" aria-hidden="true">
                        <line x1="0" y1="4" x2="24" y2="4" stroke={MODE_COLOR.OCC} strokeWidth="2" strokeDasharray="6 4" />
                    </svg>
                    OCC (garis putus)
                </li>
            </ul>

            <div ref={containerRef} className="relative mt-4 rounded-[14px] border border-[#0B1220]/[0.08] bg-white p-2">
                {!hasCommit ? (
                    <p className="p-4 text-[14px] text-[#5A6475]">
                        Belum ada transaksi Committed untuk digambar.
                    </p>
                ) : (
                    <svg width={width} height={height} role="img" aria-labelledby={titleId} className="block max-w-full">
                        <title id={titleId}>
                            {`Commit kumulatif: Strict 2PL ${series[0].times.length}, OCC ${series[1].times.length}, kuota awal ${kuotaAwal}`}
                        </title>
                        {yTicks.map((tick) => (
                            <g key={`y-${tick}`}>
                                <line
                                    x1={margin.left}
                                    x2={margin.left + plotWidth}
                                    y1={scaleY(tick)}
                                    y2={scaleY(tick)}
                                    stroke="rgba(11,18,32,0.08)"
                                />
                                <text
                                    x={margin.left - 8}
                                    y={scaleY(tick)}
                                    textAnchor="end"
                                    dominantBaseline="central"
                                    fontSize="10.5"
                                    fill="#5A6475"
                                    style={{ fontVariantNumeric: 'tabular-nums' }}
                                >
                                    {tick}
                                </text>
                            </g>
                        ))}
                        <text x={margin.left - 8} y={margin.top - 14} textAnchor="end" fontSize="10.5" fill="#5A6475">
                            commit
                        </text>
                        <text
                            x={margin.left + plotWidth}
                            y={height - 4}
                            textAnchor="end"
                            fontSize="10.5"
                            fill="#5A6475"
                        >
                            waktu sejak transaksi pertama
                        </text>
                        {xTicks.map((tick) => (
                            <text
                                key={`x-${tick}`}
                                x={scaleX(tick)}
                                y={height - 22}
                                textAnchor="middle"
                                fontSize="10.5"
                                fill="#5A6475"
                                style={{ fontVariantNumeric: 'tabular-nums' }}
                            >
                                {formatAxis(tick)}
                            </text>
                        ))}

                        <line
                            x1={margin.left}
                            x2={margin.left + plotWidth}
                            y1={scaleY(kuotaAwal)}
                            y2={scaleY(kuotaAwal)}
                            stroke="#7C8799"
                            strokeWidth="1.25"
                            strokeDasharray="4 4"
                        />
                        <text x={margin.left + 6} y={scaleY(kuotaAwal) - 6} fontSize="11" fill="#5A6475">
                            Kuota awal {kuotaAwal}
                        </text>

                        {paths.map((item, index) => (
                            <g key={item.mode}>
                                <path
                                    d={item.d}
                                    fill="none"
                                    stroke={MODE_COLOR[item.mode]}
                                    strokeWidth="2"
                                    strokeLinejoin="round"
                                    strokeDasharray={item.mode === 'OCC' ? '6 4' : undefined}
                                />
                                <text
                                    x={margin.left + plotWidth + 8}
                                    y={labelPositions[index]}
                                    dominantBaseline="central"
                                    fontSize="11.5"
                                    fontWeight="600"
                                    fill={MODE_COLOR[item.mode]}
                                    style={{ fontVariantNumeric: 'tabular-nums' }}
                                >
                                    {item.mode} {item.times.length}
                                </text>
                            </g>
                        ))}

                        {hoverT !== null && (
                            <g pointerEvents="none">
                                <line
                                    x1={scaleX(hoverT)}
                                    x2={scaleX(hoverT)}
                                    y1={margin.top}
                                    y2={margin.top + plotHeight}
                                    stroke="rgba(11,18,32,0.35)"
                                    strokeDasharray="3 3"
                                />
                                {series.map((item) => (
                                    <circle
                                        key={item.mode}
                                        cx={scaleX(hoverT)}
                                        cy={scaleY(item.times.filter((t) => t <= hoverT).length)}
                                        r="3.5"
                                        fill={MODE_COLOR[item.mode]}
                                        stroke="#FFFFFF"
                                        strokeWidth="1.5"
                                    />
                                ))}
                            </g>
                        )}

                        <rect
                            x={margin.left}
                            y={margin.top}
                            width={plotWidth}
                            height={plotHeight}
                            fill="transparent"
                            onMouseMove={(event) => {
                                const bounds = event.currentTarget.getBoundingClientRect();
                                const ratio = Math.min(1, Math.max(0, (event.clientX - bounds.left) / bounds.width));
                                setHoverT(ratio * domainMax);
                            }}
                            onMouseLeave={() => setHoverT(null)}
                        />
                    </svg>
                )}

                {hasCommit && hoverT !== null && (
                    <div
                        role="tooltip"
                        className="pointer-events-none absolute top-3 z-10 w-[190px] rounded-[12px] border border-[#0B1220]/[0.08] bg-white p-3 text-[12px] shadow-[0_12px_32px_-12px_rgba(11,18,32,0.28)]"
                        style={{
                            left: Math.min(
                                Math.max(8, scaleX(hoverT) + 14),
                                Math.max(8, width - 190)
                            ),
                        }}
                    >
                        <p className="tabular-figures font-semibold text-[#0B1220]">+{formatDurasi(hoverT)}</p>
                        <dl className="mt-1.5 space-y-1">
                            {series.map((item) => {
                                const count = item.times.filter((t) => t <= hoverT).length;
                                return (
                                    <div key={item.mode} className="flex items-center justify-between gap-2">
                                        <dt>
                                            <ModeTag mode={item.mode} />
                                        </dt>
                                        <dd className="tabular-figures text-[#0B1220]">
                                            <span className="font-semibold">{count}</span>
                                            <span className="text-[#5A6475]"> / {kuotaAwal}</span>
                                        </dd>
                                    </div>
                                );
                            })}
                        </dl>
                    </div>
                )}
            </div>
        </TrayCard>
    );
}

/* ============================================================================
   5. RIWAYAT RONDE
   ============================================================================ */
const DEFAULT_SELECTION = { a: 'live-2PL', b: 'live-OCC' };

function compareReducer(state, action) {
    switch (action.type) {
        case 'target':
            return { ...state, target: action.target };
        case 'pick':
            if (state.target === 'a') {
                return { ...state, a: action.key, target: 'b' };
            }
            return { ...state, b: action.key };
        case 'swap':
            return { ...state, a: state.b, b: state.a };
        default:
            return state;
    }
}

function RunHistoryCard({ ringkasan, runs, kuotaAwal, calmMode }) {
    const headingId = useId();
    const [remembered, setRemembered] = useRemember(DEFAULT_SELECTION, 'flashsale-compare-runs');
    const [state, dispatch] = useReducer(compareReducer, remembered, (initial) => ({
        a: initial?.a ?? DEFAULT_SELECTION.a,
        b: initial?.b ?? DEFAULT_SELECTION.b,
        target: 'a',
    }));

    useEffect(() => {
        setRemembered({ a: state.a, b: state.b });
    }, [state.a, state.b]);

    const runList = Array.isArray(runs) ? runs : [];

    const options = useMemo(() => {
        const live = ['2PL', 'OCC'].map((mode) => ({
            key: `live-${mode}`,
            title: 'ronde live',
            label: `Live · ${MODE_NAME[mode]}`,
            mode,
            kuota: kuotaAwal,
            n: ringkasan?.[mode]?.n_request ?? 0,
            data: ringkasan?.[mode] ?? null,
            meta: 'belum disimpan',
        }));
        const saved = runList.map((run) => ({
            key: `run-${run.id}`,
            title: `ronde #${run.id}`,
            label: `Ronde #${run.id}`,
            mode: run.mode,
            kuota: Number(run.kuota_awal),
            n: Number(run.n_request),
            data: run.ringkasan ?? null,
            meta: `disimpan ${formatTanggal(run.created_at)}`,
        }));
        return [...live, ...saved];
    }, [ringkasan, runList, kuotaAwal]);

    const findOption = (key, fallbackKey) =>
        options.find((option) => option.key === key) ?? options.find((option) => option.key === fallbackKey);

    const optionA = findOption(state.a, DEFAULT_SELECTION.a);
    const optionB = findOption(state.b, DEFAULT_SELECTION.b);

    const warnings = [];
    if (optionA.key === optionB.key) {
        warnings.push('A dan B menunjuk data yang sama.');
    }
    if (optionA.n !== optionB.n) {
        warnings.push(`Jumlah request berbeda (${optionA.n} vs ${optionB.n}), perbandingan tidak apple-to-apple.`);
    }
    if (optionA.kuota !== optionB.kuota) {
        warnings.push(`Kuota awal berbeda (${optionA.kuota} vs ${optionB.kuota}), perbandingan tidak apple-to-apple.`);
    }

    return (
        <TrayCard labelledBy={headingId}>
            <CardHeader
                id={headingId}
                title="Riwayat ronde"
                subtitle="Ronde tersimpan otomatis per mode saat Reset ditekan. Pilih slot, lalu pilih ronde untuk mengisinya."
                right={
                    <SegmentedControl
                        ariaLabel="Slot yang sedang diisi"
                        value={state.target}
                        onChange={(target) => dispatch({ type: 'target', target })}
                        calmMode={calmMode}
                        options={[
                            { value: 'a', label: 'Isi slot A' },
                            { value: 'b', label: 'Isi slot B' },
                        ]}
                    />
                }
            />

            {runList.length === 0 && (
                <p className="mt-5 rounded-[14px] border border-[#0B1220]/[0.08] bg-[#FCFCFE] p-4 text-[14px] text-[#5A6475]">
                    Belum ada ronde tersimpan. Ronde disimpan saat Reset Skenario ditekan dan log berisi transaksi; sampai saat itu hanya ronde live yang bisa dibandingkan.
                </p>
            )}

            <ul className="mt-5 divide-y divide-[#0B1220]/[0.08] rounded-[14px] border border-[#0B1220]/[0.08] bg-white">
                {options.map((option) => {
                    const slot = option.key === optionA.key ? 'A' : option.key === optionB.key ? 'B' : null;
                    const bothSlots = optionA.key === optionB.key && option.key === optionA.key;
                    return (
                        <li key={option.key}>
                            <button
                                type="button"
                                onClick={() => dispatch({ type: 'pick', key: option.key })}
                                aria-label={`Isi slot ${state.target.toUpperCase()} dengan ${option.label}`}
                                className={`flex w-full flex-wrap items-center justify-between gap-2 px-4 py-3 text-left transition-colors duration-[160ms] ease-[cubic-bezier(0.22,1,0.36,1)] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-[#1257E3] ${
                                    slot ? 'bg-[#DCEBFD]/40' : 'hover:bg-[#EEF2F8]/60'
                                }`}
                            >
                                <span className="min-w-0">
                                    <span className="flex items-center gap-2 text-[14px]">
                                        <ModeTag mode={option.mode} />
                                        <span className="text-[#5A6475]">{option.label}</span>
                                    </span>
                                    <span className="tabular-figures mt-0.5 block text-[12px] text-[#5A6475]">
                                        n = {option.n} · kuota {option.kuota} · {option.meta}
                                    </span>
                                </span>
                                <span className="flex items-center gap-1.5">
                                    {(slot === 'A' || bothSlots) && (
                                        <span className="inline-flex h-6 items-center rounded-full bg-[#1257E3] px-2.5 text-[13px] font-medium text-white">
                                            A
                                        </span>
                                    )}
                                    {(slot === 'B' || bothSlots) && (
                                        <span className="inline-flex h-6 items-center rounded-full bg-[#0B1220] px-2.5 text-[13px] font-medium text-white">
                                            B
                                        </span>
                                    )}
                                </span>
                            </button>
                        </li>
                    );
                })}
            </ul>

            <div className="mt-6 flex flex-wrap items-center justify-between gap-3">
                <p className="text-[14px] text-[#0B1220]">
                    <span className="font-medium">A:</span> {optionA.label}
                    <span className="mx-2 text-[#7C8799]">/</span>
                    <span className="font-medium">B:</span> {optionB.label}
                </p>
                <button
                    type="button"
                    onClick={() => dispatch({ type: 'swap' })}
                    className="inline-flex h-9 items-center gap-2 rounded-full bg-[#0B1220] px-4 text-[13px] font-medium text-white transition-colors duration-[160ms] hover:bg-[#1B2740] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1257E3]"
                >
                    <svg className="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                        <path d="M3 5.5H12.5M12.5 5.5L10 3M13 10.5H3.5M3.5 10.5L6 13" />
                    </svg>
                    Tukar
                </button>
            </div>

            {warnings.length > 0 && (
                <ul className="mt-3 space-y-1.5" role="status">
                    {warnings.map((warning) => (
                        <li
                            key={warning}
                            className="flex items-start gap-2 rounded-[10px] bg-[#FDE7E5] px-3.5 py-2.5 text-[13px] text-[#C5221F]"
                        >
                            <svg className="mt-0.5 h-3.5 w-3.5 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                <path d="M8 2.5L14 13H2L8 2.5Z" />
                                <path d="M8 6.5V9" />
                                <path d="M8 11.2V11.3" />
                            </svg>
                            {warning}
                        </li>
                    ))}
                </ul>
            )}

            <div className="mt-4">
                <CompareTable
                    caption={`Perbandingan ${optionA.label} dan ${optionB.label}`}
                    columns={[
                        { key: `A-${optionA.key}`, title: `A · ${optionA.title}`, mode: optionA.mode, n: optionA.n, data: optionA.data },
                        { key: `B-${optionB.key}`, title: `B · ${optionB.title}`, mode: optionB.mode, n: optionB.n, data: optionB.data },
                    ]}
                />
            </div>
        </TrayCard>
    );
}

/* ============================================================================
   GRAFIK DURASI (dashboard Ringkasan)
   ============================================================================ */
function ChartPatterns({ base }) {
    return (
        <defs>
            <pattern id={`${base}-hatch`} width="6" height="6" patternUnits="userSpaceOnUse" patternTransform="rotate(45)">
                <rect width="6" height="6" fill={ROLLBACK_COLOR} />
                <line x1="0" y1="0" x2="0" y2="6" stroke="#FFFFFF" strokeWidth="2.2" strokeOpacity="0.55" />
            </pattern>
            {['2PL', 'OCC'].map((mode) => (
                <pattern
                    key={mode}
                    id={`${base}-run-${mode}`}
                    width="8"
                    height="8"
                    patternUnits="userSpaceOnUse"
                    patternTransform="rotate(45)"
                >
                    <rect width="8" height="8" fill={PHASE_WAIT_COLOR} />
                    <rect width="4" height="8" fill={MODE_COLOR[mode]} />
                </pattern>
            ))}
        </defs>
    );
}

export function ChartLegend({ items }) {
    return (
        <ul className="flex flex-wrap gap-x-4 gap-y-1.5 text-[12px] text-[#5A6475]">
            {items.map((item) => (
                <li key={item.label} className="flex items-center gap-1.5">
                    {item.swatch}
                    {item.label}
                </li>
            ))}
        </ul>
    );
}

const SWATCH = {
    phase1: <LegendSwatch style={{ backgroundColor: PHASE_WAIT_COLOR }} />,
    phase2pl: <LegendSwatch style={{ backgroundColor: MODE_COLOR['2PL'] }} />,
    phaseOcc: <LegendSwatch style={{ backgroundColor: MODE_COLOR.OCC }} />,
    rollback: (
        <LegendSwatch
            style={{ backgroundImage: `repeating-linear-gradient(135deg, ${ROLLBACK_COLOR} 0 3px, #F2B8B5 3px 5px)` }}
        />
    ),
    running: (
        <LegendSwatch
            style={{
                backgroundImage: `repeating-linear-gradient(135deg, ${MODE_COLOR['2PL']} 0 3px, ${PHASE_WAIT_COLOR} 3px 6px)`,
            }}
        />
    ),
    average: (
        <svg width="20" height="8" aria-hidden="true">
            <line x1="0" y1="4" x2="20" y2="4" stroke="#5A6475" strokeWidth="1.5" strokeDasharray="4 3" />
        </svg>
    ),
    unrecorded: <LegendSwatch className="border border-dashed border-[#0B1220]/60" style={{ backgroundColor: PHASE_WAIT_COLOR }} />,
};

function TooltipRow({ label, value }) {
    return (
        <div className="flex items-baseline justify-between gap-3">
            <dt className="text-[#5A6475]">{label}</dt>
            <dd className="tabular-figures font-semibold text-[#0B1220]">{value}</dd>
        </div>
    );
}

/**
 * Bar bertumpuk per transaksi: fase 1 (bawah) + fase 2 (atas), sumbu Y berlabel,
 * garis rata-rata per mode dari ringkasan server, tooltip rinci saat disorot/fokus.
 */
export function DurationChart({ items, averages = {}, selectedId = null, onSelect, height: preferredHeight = 248, minSlots = 12 }) {
    const [containerRef, width] = useElementWidth(600);
    const [hoverIndex, setHoverIndex] = useState(null);
    const base = `dur-${safeId(useId())}`;

    const height = width < 560 ? Math.min(preferredHeight, 248) : preferredHeight;
    const margin = { left: 56, right: 12, top: 16, bottom: 30 };
    const plotWidth = Math.max(60, width - margin.left - margin.right);
    const plotHeight = height - margin.top - margin.bottom;

    const averageLines = ['2PL', 'OCC']
        .map((mode) => ({ mode, value: Number(averages?.[mode]) }))
        .filter((line) => Number.isFinite(line.value) && line.value > 0);

    const rawMax = Math.max(1, ...items.map((item) => item.durationMs ?? 0), ...averageLines.map((line) => line.value));
    const yMax = niceCeil(rawMax);
    const yTicks = buildTicks(yMax, 4);
    const scaleY = (value) => margin.top + plotHeight - (Math.max(0, value) / yMax) * plotHeight;
    /* Lebar slot tetap (minimal `minSlots`) supaya bar tidak melebar saat datanya sedikit. */
    const band = plotWidth / Math.max(items.length, minSlots, 1);
    const barWidth = Math.max(4, Math.min(28, band * 0.62));
    const labelEvery = Math.max(1, Math.ceil(30 / band));

    const averageLabelY = averageLines.map((line) => scaleY(line.value) - 5);
    if (averageLabelY.length === 2 && Math.abs(averageLabelY[0] - averageLabelY[1]) < 13) {
        averageLabelY[1] = averageLabelY[0] - 13;
    }

    const hovered = hoverIndex !== null ? items[hoverIndex] ?? null : null;
    const hoveredX = hovered ? margin.left + band * hoverIndex + band / 2 : 0;
    const tooltipLeft = Math.min(Math.max(hoveredX, 116), Math.max(116, width - 116));

    if (items.length === 0) {
        return (
            <div ref={containerRef} className="mt-4 flex h-[200px] items-center justify-center rounded-[12px] border border-[#0B1220]/[0.08] bg-[#FCFCFE] text-[13px] text-[#5A6475]">
                Belum ada transaksi masuk.
            </div>
        );
    }

    return (
        <div className="mt-4">
            <div ref={containerRef} className="relative" onMouseLeave={() => setHoverIndex(null)}>
                <svg width={width} height={height} className="block" role="img" aria-label={`Durasi ${items.length} transaksi terakhir, bertumpuk per fase`}>
                    <ChartPatterns base={base} />

                    {yTicks.map((tick) => (
                        <g key={tick}>
                            <line
                                x1={margin.left}
                                x2={margin.left + plotWidth}
                                y1={scaleY(tick)}
                                y2={scaleY(tick)}
                                stroke="rgba(11,18,32,0.08)"
                                strokeDasharray={tick === 0 ? undefined : '2 3'}
                            />
                            <text
                                x={margin.left - 8}
                                y={scaleY(tick)}
                                textAnchor="end"
                                dominantBaseline="central"
                                fontSize="10.5"
                                fill="#5A6475"
                                style={{ fontVariantNumeric: 'tabular-nums' }}
                            >
                                {formatAxis(tick)}
                            </text>
                        </g>
                    ))}

                    {items.map((item, index) => {
                        const total = Math.max(0, item.durationMs ?? 0);
                        const phase1 =
                            item.startToValidationMs !== null && item.startToValidationMs !== undefined && item.startToValidationMs <= total
                                ? item.startToValidationMs
                                : null;
                        const x = margin.left + band * index + (band - barWidth) / 2;
                        const yTop = Math.min(scaleY(total), scaleY(0) - 2);
                        const yBase = scaleY(0);
                        const rollback = item.status === 'Rolled Back';
                        const color = MODE_COLOR[item.mode] ?? '#7C8799';
                        const topFill = rollback
                            ? `url(#${base}-hatch)`
                            : item.isRunning
                              ? `url(#${base}-run-${item.mode === 'OCC' ? 'OCC' : '2PL'})`
                              : color;
                        const dimmed = hoverIndex !== null && hoverIndex !== index;
                        const selected = selectedId === item.id;
                        const ySplit = phase1 !== null ? Math.max(yTop, scaleY(phase1)) : null;

                        return (
                            <g
                                key={item.id}
                                tabIndex={0}
                                role="button"
                                aria-label={`Transaksi ${item.id}, ${item.mode}, ${item.isRunning ? 'berjalan' : item.status}, ${formatDurasi(total)}. Tekan Enter untuk membuka rincian log.`}
                                onMouseEnter={() => setHoverIndex(index)}
                                onFocus={() => setHoverIndex(index)}
                                onBlur={() => setHoverIndex(null)}
                                onClick={() => onSelect?.(item.id)}
                                onKeyDown={(event) => {
                                    if (event.key === 'Enter' || event.key === ' ') {
                                        event.preventDefault();
                                        onSelect?.(item.id);
                                    }
                                }}
                                className="cursor-pointer outline-none"
                                style={{ opacity: dimmed ? 0.35 : 1, transition: 'opacity 160ms cubic-bezier(0.22,1,0.36,1)' }}
                            >
                                <rect x={margin.left + band * index} y={margin.top} width={band} height={plotHeight} fill="transparent" />
                                {ySplit !== null ? (
                                    <>
                                        <rect x={x} y={ySplit} width={barWidth} height={Math.max(0, yBase - ySplit)} fill={PHASE_WAIT_COLOR} />
                                        <rect x={x} y={yTop} width={barWidth} height={Math.max(1.5, ySplit - yTop)} rx="2" fill={topFill} />
                                    </>
                                ) : (
                                    <rect
                                        x={x + 0.5}
                                        y={yTop}
                                        width={barWidth - 1}
                                        height={Math.max(2, yBase - yTop)}
                                        rx="2"
                                        fill={item.isRunning ? topFill : PHASE_WAIT_COLOR}
                                        stroke={rollback ? ROLLBACK_COLOR : color}
                                        strokeWidth="1.25"
                                        strokeDasharray={item.isRunning ? undefined : '3 2'}
                                    />
                                )}
                                {(selected || hoverIndex === index) && (
                                    <rect
                                        x={x - 3}
                                        y={yTop - 3}
                                        width={barWidth + 6}
                                        height={yBase - yTop + 3}
                                        rx="4"
                                        fill="none"
                                        stroke={selected ? '#1257E3' : 'rgba(11,18,32,0.25)'}
                                        strokeWidth="1.5"
                                    />
                                )}
                                {(index % labelEvery === 0 || selected) && (
                                    <text
                                        x={margin.left + band * index + band / 2}
                                        y={height - 10}
                                        textAnchor="middle"
                                        fontSize="10.5"
                                        fontWeight={selected ? 600 : 400}
                                        fill={selected ? '#0B1220' : '#5A6475'}
                                        style={{ fontVariantNumeric: 'tabular-nums' }}
                                    >
                                        #{item.id}
                                    </text>
                                )}
                            </g>
                        );
                    })}

                    {averageLines.map((line, index) => (
                        <g key={line.mode} pointerEvents="none">
                            <line
                                x1={margin.left}
                                x2={margin.left + plotWidth}
                                y1={scaleY(line.value)}
                                y2={scaleY(line.value)}
                                stroke={MODE_COLOR[line.mode]}
                                strokeWidth="1.25"
                                strokeDasharray="5 4"
                                strokeOpacity="0.85"
                            />
                            <text
                                x={margin.left + plotWidth - 2}
                                y={averageLabelY[index]}
                                textAnchor="end"
                                fontSize="10.5"
                                fontWeight="600"
                                fill={MODE_COLOR[line.mode]}
                                stroke="#FFFFFF"
                                strokeWidth="3"
                                paintOrder="stroke"
                                style={{ fontVariantNumeric: 'tabular-nums' }}
                            >
                                rata-rata {line.mode} {formatDurasi(line.value)}
                            </text>
                        </g>
                    ))}
                </svg>

                {hovered && (
                    <div
                        role="tooltip"
                        className="pointer-events-none absolute top-2 z-10 w-[232px] -translate-x-1/2 rounded-[12px] border border-[#0B1220]/[0.08] bg-white p-3 text-[12px] shadow-[0_12px_32px_-12px_rgba(11,18,32,0.28)]"
                        style={{ left: tooltipLeft }}
                    >
                        <p className="tabular-figures truncate font-semibold text-[#0B1220]">
                            #{hovered.id} · {hovered.nama_pelamar}
                        </p>
                        <p className="mt-1 flex flex-wrap items-center gap-1.5 text-[#5A6475]">
                            <ModeTag mode={hovered.mode} />
                            <span aria-hidden="true">·</span>
                            <span>
                                {hovered.isRunning ? 'berjalan' : hovered.status}
                                {hovered.alasanLabel && hovered.status === 'Rolled Back' ? ` (${hovered.alasanLabel.toLowerCase()})` : ''}
                            </span>
                        </p>
                        <dl className="mt-2 space-y-1 border-t border-[#0B1220]/[0.08] pt-2">
                            <TooltipRow
                                label={`Fase 1 · ${PHASE_SEMANTICS[hovered.mode]?.phase1 ?? ''}`}
                                value={hovered.startToValidationMs !== null ? formatDurasi(hovered.startToValidationMs) : 'tidak tercatat'}
                            />
                            <TooltipRow
                                label={`Fase 2 · ${PHASE_SEMANTICS[hovered.mode]?.phase2 ?? ''}`}
                                value={
                                    hovered.startToValidationMs !== null && hovered.durationMs !== null
                                        ? formatDurasi(Math.max(0, hovered.durationMs - hovered.startToValidationMs))
                                        : 'tidak tercatat'
                                }
                            />
                            <TooltipRow label="Total" value={formatDurasi(hovered.durationMs)} />
                        </dl>
                        <p className="tabular-figures mt-2 text-[11px] text-[#5A6475]">
                            {hovered.startFormatted} sampai {hovered.isRunning ? 'sekarang' : hovered.endFormatted}
                        </p>
                    </div>
                )}
            </div>

            <div className="mt-3">
                <ChartLegend
                    items={[
                        { label: 'Fase 1', swatch: SWATCH.phase1 },
                        { label: 'Fase 2 · 2PL', swatch: SWATCH.phase2pl },
                        { label: 'Fase 2 · OCC', swatch: SWATCH.phaseOcc },
                        { label: 'Rollback', swatch: SWATCH.rollback },
                        { label: 'Berjalan', swatch: SWATCH.running },
                        { label: 'Batas fase tidak tercatat', swatch: SWATCH.unrecorded },
                        { label: 'Rata-rata per mode', swatch: SWATCH.average },
                    ]}
                />
            </div>
        </div>
    );
}

/* ============================================================================
   PANEL UTAMA
   ============================================================================ */
export default function ComparePanel({
    ringkasan = null,
    integritas = null,
    runs = [],
    logs = [],
    kuotaAwal = 20,
    jedaDetik = null,
    nowMs,
    calmMode = false,
}) {
    const timeline = useMemo(() => buildTimeline(logs, nowMs), [logs, nowMs]);
    const domainMax = niceCeil(timeline.maxEnd);
    const jeda = Number(jedaDetik);

    return (
        <div className="space-y-4">
            {Number.isFinite(jeda) && jedaDetik !== null && (
                <p className="tabular-figures text-[12px] text-[#5A6475]">
                    Jeda simulasi server {jeda} dtk per transaksi · kuota awal {kuotaAwal}
                </p>
            )}

            <RevealBlock calmMode={calmMode}>
                <IntegrityCard integritas={integritas} ringkasan={ringkasan} kuotaAwal={kuotaAwal} />
            </RevealBlock>

            <RevealBlock calmMode={calmMode} delay={60}>
                <LiveCompareCard ringkasan={ringkasan} />
            </RevealBlock>

            <RevealBlock calmMode={calmMode} delay={60}>
                <TimelineCard timeline={timeline} domainMax={domainMax} />
            </RevealBlock>

            <RevealBlock calmMode={calmMode} delay={60}>
                <CumulativeCard timeline={timeline} domainMax={domainMax} kuotaAwal={kuotaAwal} />
            </RevealBlock>

            <RevealBlock calmMode={calmMode} delay={60}>
                <RunHistoryCard ringkasan={ringkasan} runs={runs} kuotaAwal={kuotaAwal} calmMode={calmMode} />
            </RevealBlock>
        </div>
    );
}

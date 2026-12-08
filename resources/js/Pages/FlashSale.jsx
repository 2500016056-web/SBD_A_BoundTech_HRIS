import React, {
    useState,
    useEffect,
    useRef,
    useMemo,
    useDeferredValue,
    useTransition,
} from 'react';
import { Head, Link, useForm, usePage, usePoll, router } from '@inertiajs/react';
import ComparePanel, {
    ALASAN_LABEL,
    DurationChart,
    MODE_COLOR,
    PHASE_SEMANTICS,
    formatDurasi,
    useCalmMode,
    useNowTicker,
} from '../Components/ComparePanel';
import { ThemeToggle, useTheme } from '../Components/ThemeToggle';
import ConfirmDialog from '../Components/ConfirmDialog';

/* ============================================================================
   TIMESTAMP & TELEMETRY HELPERS
   ============================================================================ */
function parseTimestampMs(ts) {
    if (!ts || typeof ts !== 'string') return null;
    const normalized = ts.trim().replace(' ', 'T');
    const parsed = Date.parse(normalized);
    return Number.isNaN(parsed) ? null : parsed;
}

function formatTimePrecise(ts) {
    if (!ts || typeof ts !== 'string') return '—';
    const trimmed = ts.trim();
    const timePart = trimmed.includes(' ') ? trimmed.split(' ')[1] : trimmed;
    const match = timePart.match(/^(\d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?/);
    if (!match) return timePart;
    if (!match[2]) return match[1];
    return `${match[1]}.${match[2].slice(0, 3).padEnd(3, '0')}`;
}

function formatDeltaMs(diffMs) {
    if (diffMs === null || diffMs === undefined || Number.isNaN(diffMs) || diffMs < 0) {
        return '—';
    }
    if (diffMs >= 1000) {
        return `${(diffMs / 1000).toFixed(2)} dtk`;
    }
    return `${Math.round(diffMs)} ms`;
}

function enrichLogTimeline(log) {
    const startMs = parseTimestampMs(log.waktu_mulai);
    const endMs = parseTimestampMs(log.waktu_selesai);
    const validationMs = parseTimestampMs(log.waktu_validasi);
    const semantics = PHASE_SEMANTICS[log.mode === 'OCC' ? 'OCC' : '2PL'];

    const totalDurationMs =
        startMs !== null && endMs !== null && endMs >= startMs ? endMs - startMs : null;

    const startToValidationMs =
        startMs !== null && validationMs !== null && validationMs >= startMs
            ? validationMs - startMs
            : null;

    const validationToEndMs =
        validationMs !== null && endMs !== null && endMs >= validationMs
            ? endMs - validationMs
            : null;

    return {
        ...log,
        startMs,
        startFormatted: formatTimePrecise(log.waktu_mulai),
        validationFormatted:
            validationMs !== null
                ? formatTimePrecise(log.waktu_validasi)
                : log.status === 'Waiting'
                  ? 'Menunggu...'
                  : 'tidak tercatat',
        endFormatted: formatTimePrecise(log.waktu_selesai),
        totalDurationMs,
        startToValidationMs,
        validationToEndMs,
        phaseBoundaryLabel: semantics.boundary,
        phase1Text: semantics.phase1Long,
        phase2Text: semantics.phase2Long,
        alasanLabel: log.alasan ? (ALASAN_LABEL[log.alasan] ?? log.alasan) : null,
    };
}

/* ============================================================================
   CLEARDAY SIGNATURE COMPONENTS
   ============================================================================ */
function BrandRingMark({ size = 22, variant = 'blue', spin = false, className = '' }) {
    const stroke = Math.max(3, Math.round(size / 6));
    const gradient =
        variant === 'sky'
            ? 'conic-gradient(from 45deg, rgba(255,255,255,0.42) 0deg, rgba(255,255,255,0.72) 150deg, #FFFFFF 320deg, rgba(255,255,255,0.42) 360deg)'
            : 'conic-gradient(from 45deg, #DCEBFD 0deg, #74A8F7 150deg, #1257E3 320deg, #DCEBFD 360deg)';

    return (
        <span
            aria-hidden="true"
            className={`inline-block shrink-0 rounded-full ${
                spin ? 'clearday-spin-12s' : ''
            } ${className}`}
            style={{
                width: `${size}px`,
                height: `${size}px`,
                background: gradient,
                WebkitMask: `radial-gradient(farthest-side, transparent calc(100% - ${stroke}px), #000 calc(100% - ${stroke}px))`,
                mask: `radial-gradient(farthest-side, transparent calc(100% - ${stroke}px), #000 calc(100% - ${stroke}px))`,
            }}
        />
    );
}

/**
 * Kartu KPI dengan tiga baris tetap (label, nilai, keterangan) supaya
 * keempat kartu di baris yang sama selalu sejajar.
 */
function KpiCard({ label, badge = null, footer = null, footerTitle, children }) {
    return (
        <div className="flex min-h-[132px] flex-col rounded-[16px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-4">
            <div className="flex h-5 items-center justify-between gap-2">
                <span className="truncate text-[13px] font-medium text-(--cd-muted)">{label}</span>
                {badge}
            </div>
            <div className="mt-3 flex-1">{children}</div>
            {footer && (
                <div
                    className="tabular-figures mt-3 truncate border-t border-(--cd-ink)/[0.06] pt-2.5 text-[12px] text-(--cd-muted)"
                    title={footerTitle}
                >
                    {footer}
                </div>
            )}
        </div>
    );
}

const SAMPLE_NAMES = [
    'Rafli Mukhsin',
    'Dina Pratiwi',
    'Bella Safitri',
    'Izazi Rahman',
    'Guspi Pratama',
    'Akbar Nugroho',
    'Fadhil Hidayat',
    'Nadia Kusuma',
];

export default function FlashSale({
    monitor = false,
    lowongan = {},
    pelamar = [],
    kuotaAwal = 20,
    sisa = 0,
    jumlahPelamar = 0,
    kuotaTerpakai = 0,
    selisih = 0,
    locks = [],
    lockError = false,
    logs = [],
    ringkasan = null,
    integritas = null,
    runs = [],
    jedaDetik = null,
    dbName = 'database',
}) {
    const { props } = usePage();
    const flash = props?.flash ?? props ?? {};
    const flashStatus = flash?.status || null;
    const flashType = flash?.status_type || 'success';
    const flashSkenario = flash?.skenario || null;

    const buildUrl = (path) => {
        if (typeof window === 'undefined') return path;
        const basePath = window.location.pathname
            .replace(/\/flashsale\/?$/, '')
            .replace(/\/$/, '');
        return `${basePath}${path}`;
    };

    const [verifiedLanding, setVerifiedLanding] = useState(monitor);
    /* Dark mode hanya untuk portal pendaftaran; dashboard monitor tetap terang. */
    const { isDark, toggleTheme, themeClassName } = useTheme({ enabled: !monitor });

    useEffect(() => {
        if (monitor || typeof window === 'undefined') {
            setVerifiedLanding(true);
            return;
        }
        const hasVisited = window.sessionStorage.getItem('boundtech_visited_landing') === '1';
        if (!hasVisited) {
            router.visit(buildUrl('/'), { replace: true });
        } else {
            setVerifiedLanding(true);
        }
    }, [monitor]);

    const [scrolled, setScrolled] = useState(false);
    useEffect(() => {
        if (typeof window === 'undefined') return undefined;
        const onScroll = () => setScrolled(window.scrollY > 8);
        onScroll();
        window.addEventListener('scroll', onScroll, { passive: true });
        return () => window.removeEventListener('scroll', onScroll);
    }, []);

    const idLowongan = lowongan?.id_lowongan ?? lowongan?.id ?? 2;
    const formattedReqId = String(idLowongan).padStart(2, '0');
    const judulLowongan =
        lowongan?.judul_lowongan ??
        lowongan?.posisi ??
        lowongan?.judul ??
        'Software Engineer';
    const lokasiKerja = lowongan?.lokasi ?? 'Yogyakarta · Hybrid';
    const departemen = lowongan?.departemen ?? 'Core Systems Engineering';
    const currentVersion = Number(lowongan?.version ?? 1);

    const kuotaAwalInt = Math.max(1, Number(kuotaAwal) || 20);
    const sisaInt = Math.max(0, Number(sisa ?? lowongan?.jumlah_posisi) || 0);
    const jumlahPelamarInt = Number(jumlahPelamar) || 0;
    const kuotaTerpakaiInt = Math.max(0, Number(kuotaTerpakai ?? kuotaAwalInt - sisaInt));
    const selisihInt = Number(selisih) || 0;
    const occupancyPct = Math.min(
        100,
        Math.max(0, Math.round((kuotaTerpakaiInt / kuotaAwalInt) * 100))
    );
    const statusLowonganRaw = String(lowongan?.status_lowongan ?? 'dibuka')
        .toLowerCase()
        .trim();
    const isOpen = sisaInt > 0 && statusLowonganRaw === 'dibuka';

    // State Portal Pendaftaran
    const nameInputRef = useRef(null);
    const [activeMethod, setActiveMethod] = useState(null);
    const [selectedMethod, setSelectedMethod] = useState('2PL');
    const [elapsedMs, setElapsedMs] = useState(0);

    const { data, setData, post, transform, processing, errors } = useForm({
        nama: '',
    });

    useEffect(() => {
        if (!monitor && verifiedLanding && nameInputRef.current) {
            nameInputRef.current.focus();
        }
    }, [monitor, verifiedLanding]);

    useEffect(() => {
        if (!processing) {
            setElapsedMs(0);
            return;
        }
        const startedAt = Date.now();
        const interval = setInterval(() => {
            setElapsedMs(Date.now() - startedAt);
        }, 100);
        return () => clearInterval(interval);
    }, [processing]);

    const fillRandomCandidate = () => {
        const base = SAMPLE_NAMES[Math.floor(Math.random() * SAMPLE_NAMES.length)];
        const suffix = Math.floor(10 + Math.random() * 89);
        setData('nama', `${base} #${suffix}`);
        nameInputRef.current?.focus();
    };

    const handleSubmit2PL = (e) => {
        e.preventDefault();
        if (processing) return;
        setActiveMethod('2PL');
        transform((formData) => ({
            nama: formData.nama,
        }));
        post(buildUrl('/flashsale/pakai-lock'), {
            preserveScroll: true,
            onFinish: () => setActiveMethod(null),
        });
    };

    const handleSubmitOCC = (e) => {
        e.preventDefault();
        if (processing) return;
        setActiveMethod('OCC');
        transform((formData) => ({
            nama: formData.nama,
            version_awal: currentVersion,
        }));
        post(buildUrl('/flashsale/occ'), {
            preserveScroll: true,
            onFinish: () => setActiveMethod(null),
        });
    };

    const handleSubmitSelected = (e) => {
        if (selectedMethod === 'OCC') {
            handleSubmitOCC(e);
            return;
        }
        handleSubmit2PL(e);
    };

    // State Dashboard Monitor (?monitor=1)
    const [autoPoll, setAutoPoll] = useState(true);
    const [logFilter, setLogFilter] = useState('ALL');
    const [expandedLogId, setExpandedLogId] = useState(null);
    const [resetting, setResetting] = useState(false);
    const [activeSection, setActiveSection] = useState('overview');
    const [isSectionPending, startSectionTransition] = useTransition();
    const [mobileSidebarOpen, setMobileSidebarOpen] = useState(false);
    const calmMode = useCalmMode();

    const changeSection = (sectionId) => {
        startSectionTransition(() => {
            setActiveSection(sectionId);
        });
    };

    /* Polling 2 dtk. `runs` sengaja tidak ikut: hanya berubah saat reset. */
    const poll = usePoll(
        2000,
        {
            only: [
                'lowongan',
                'pelamar',
                'sisa',
                'jumlahPelamar',
                'kuotaTerpakai',
                'selisih',
                'locks',
                'lockError',
                'logs',
                'ringkasan',
                'integritas',
            ],
            preserveScroll: true,
            preserveState: true,
        },
        { autoStart: false }
    );
    const pollRef = useRef(poll);
    pollRef.current = poll;

    useEffect(() => {
        if (monitor && autoPoll) {
            pollRef.current.start();
        } else {
            pollRef.current.stop();
        }
    }, [monitor, autoPoll]);

    const hasWaitingLog = useMemo(
        () => Array.isArray(logs) && logs.some((item) => item.status === 'Waiting'),
        [logs]
    );
    const nowMs = useNowTicker(monitor && hasWaitingLog, 250);

    useEffect(() => {
        if (!mobileSidebarOpen) return undefined;
        document.body.style.overflow = 'hidden';
        const onKeyDown = (e) => {
            if (e.key === 'Escape') setMobileSidebarOpen(false);
        };
        window.addEventListener('keydown', onKeyDown);
        return () => {
            document.body.style.overflow = '';
            window.removeEventListener('keydown', onKeyDown);
        };
    }, [mobileSidebarOpen]);

    const [resetDialogOpen, setResetDialogOpen] = useState(false);

    const handleReset = () => {
        if (!resetting) {
            setResetDialogOpen(true);
        }
    };

    const confirmReset = () => {
        if (resetting) return;
        setResetting(true);
        router.post(
            buildUrl('/flashsale/reset'),
            {},
            {
                preserveScroll: true,
                onFinish: () => {
                    setResetting(false);
                    setResetDialogOpen(false);
                    setExpandedLogId(null);
                },
            }
        );
    };

    /* Angka KPI & perbandingan: satu sumber kebenaran dari `ringkasan` server. */
    const ringkasanStats = useMemo(() => {
        const a = ringkasan?.['2PL'] ?? null;
        const b = ringkasan?.OCC ?? null;
        const sum = (key) => (Number(a?.[key]) || 0) + (Number(b?.[key]) || 0);
        const committed = sum('committed');
        const rolledBack = sum('rolled_back');
        const selesai = committed + rolledBack;
        return {
            '2PL': a,
            OCC: b,
            committed,
            rolledBack,
            totalGagal: rolledBack,
            waiting: sum('waiting'),
            kuotaHabis: sum('gagal_kuota_habis'),
            konflikVersi: sum('gagal_konflik_versi'),
            lockGagal: sum('gagal_lock_timeout') + sum('gagal_deadlock'),
            lainnya: sum('gagal_lainnya'),
            tingkatSukses: selesai > 0 ? Math.round((committed / selesai) * 1000) / 10 : null,
        };
    }, [ringkasan]);

    /* Jumlah baris untuk tab filter log (bukan angka perbandingan). */
    const logCounts = useMemo(() => {
        const list = Array.isArray(logs) ? logs : [];
        const counts = { total: list.length, '2PL': 0, OCC: 0, Committed: 0, 'Rolled Back': 0, Waiting: 0 };
        list.forEach((item) => {
            counts[item.mode === 'OCC' ? 'OCC' : '2PL'] += 1;
            if (counts[item.status] !== undefined) {
                counts[item.status] += 1;
            }
        });
        return counts;
    }, [logs]);

    const enrichedLogs = useMemo(() => {
        const list = Array.isArray(logs) ? logs : [];
        return list.map(enrichLogTimeline);
    }, [logs]);

    const latencyChartData = useMemo(() => {
        const list = enrichedLogs.slice(-16);
        const items = list.map((item) => {
            const isRunning = item.status === 'Waiting' && item.totalDurationMs === null;
            const runningMs =
                isRunning && item.startMs !== null ? Math.max(0, nowMs - item.startMs) : null;
            return {
                ...item,
                isRunning,
                durationMs: isRunning ? runningMs : item.totalDurationMs,
            };
        });
        return { items };
    }, [enrichedLogs, nowMs]);

    const deferredLogs = useDeferredValue(enrichedLogs);

    const filteredLogs = useMemo(() => {
        const reversed = [...deferredLogs].reverse();
        if (logFilter === 'ALL') return reversed;
        if (logFilter === '2PL' || logFilter === 'OCC') {
            return reversed.filter((item) => item.mode === logFilter);
        }
        return reversed.filter((item) => item.status === logFilter);
    }, [deferredLogs, logFilter]);

    const runsList = Array.isArray(runs) ? runs : [];

    const seatSlots = useMemo(() => {
        return Array.from({ length: kuotaAwalInt }, (_, idx) => {
            const occupant = pelamar[idx] || null;
            return {
                slotNumber: idx + 1,
                occupant,
            };
        });
    }, [kuotaAwalInt, pelamar]);

    const ringRadius = 36;
    const ringCircumference = 2 * Math.PI * ringRadius;
    const ringOffset = ringCircumference - (occupancyPct / 100) * ringCircumference;

    const sectionMeta = {
        overview: {
            title: 'Ringkasan',
            description: `Kuota, integritas, dan transaksi terbaru untuk ${judulLowongan}.`,
        },
        compare: {
            title: 'Perbandingan',
            description: 'Strict 2PL dan OCC diukur dari log transaksi ronde ini.',
        },
        logs: {
            title: 'Log Transaksi',
            description: 'Setiap transaksi beserta batas fase dan alasan rollback.',
        },
        locks: {
            title: 'InnoDB Locks',
            description: 'Lock baris aktif dari performance_schema.data_locks.',
        },
        seats: {
            title: 'Alokasi Kursi',
            description: `Kursi terisi dari total ${kuotaAwalInt} kuota dan daftar kandidat.`,
        },
    };

    const sidebarMenuItems = [
        {
            id: 'overview',
            label: 'Ringkasan',
            badge: null,
            icon: (
                <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round">
                    <rect x="3" y="3" width="7" height="7" rx="1.5" />
                    <rect x="14" y="3" width="7" height="7" rx="1.5" />
                    <rect x="14" y="14" width="7" height="7" rx="1.5" />
                    <rect x="3" y="14" width="7" height="7" rx="1.5" />
                </svg>
            ),
        },
        {
            id: 'compare',
            label: 'Perbandingan',
            badge: runsList.length > 0 ? `${runsList.length}` : null,
            icon: (
                <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M3 21h18" />
                    <rect x="5" y="10" width="4" height="8" rx="1" />
                    <rect x="15" y="4" width="4" height="14" rx="1" />
                </svg>
            ),
        },
        {
            id: 'logs',
            label: 'Log Transaksi',
            badge: logCounts.total > 0 ? `${logCounts.total}` : null,
            icon: (
                <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round">
                    <polyline points="22 12 18 12 15 21 9 3 6 12 2 12" />
                </svg>
            ),
        },
        {
            id: 'locks',
            label: 'InnoDB Locks',
            badge: Array.isArray(locks) && locks.length > 0 ? `${locks.length}` : null,
            icon: (
                <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round">
                    <rect x="3" y="11" width="18" height="11" rx="2" />
                    <path d="M7 11V7a5 5 0 0 1 10 0v4" />
                </svg>
            ),
        },
        {
            id: 'seats',
            label: 'Alokasi Kursi',
            badge: `${kuotaTerpakaiInt}/${kuotaAwalInt}`,
            icon: (
                <svg className="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round">
                    <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2" />
                    <circle cx="9" cy="7" r="4" />
                    <path d="M23 21v-2a4 4 0 0 0-3-3.87" />
                    <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                </svg>
            ),
        },
    ];

    if (!verifiedLanding) {
        return null;
    }

    return (
        <div
            className={`min-h-screen bg-(--cd-bg) text-(--cd-ink) antialiased selection:bg-(--cd-primary) selection:text-white ${themeClassName}`}
        >
            <Head
                title={
                    monitor
                        ? `Dashboard Telemetri — ${judulLowongan}`
                        : `Pendaftaran — ${judulLowongan}`
                }
            >
                <link rel="preconnect" href="https://fonts.googleapis.com" />
                <link rel="preconnect" href="https://fonts.gstatic.com" crossOrigin="anonymous" />
                <link
                    href="https://fonts.googleapis.com/css2?family=Figtree:wght@500;600&family=Inter:wght@400;500;600&display=swap"
                    rel="stylesheet"
                />
            </Head>

            <style>{`
                .font-figtree {
                    font-family: "Figtree", "Inter", system-ui, -apple-system, "Segoe UI", sans-serif;
                }
                body, .font-inter {
                    font-family: "Inter", system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
                }
                .tabular-figures {
                    font-variant-numeric: tabular-nums lining-nums;
                }
                .clearday-ease {
                    transition-timing-function: cubic-bezier(0.22, 1, 0.36, 1);
                }
                @keyframes cleardaySpin {
                    from { transform: rotate(0deg); }
                    to { transform: rotate(360deg); }
                }
                @keyframes cleardayFadeSlide {
                    from {
                        opacity: 0;
                        transform: translateY(6px);
                    }
                    to {
                        opacity: 1;
                        transform: translateY(0);
                    }
                }
                .clearday-spin-12s {
                    animation: cleardaySpin 12s linear infinite;
                }
                .clearday-enter {
                    animation: cleardayFadeSlide 280ms cubic-bezier(0.22, 1, 0.36, 1) both;
                }
                @media (prefers-reduced-motion: reduce) {
                    .clearday-spin-12s,
                    .clearday-enter {
                        animation: none !important;
                    }
                }
            `}</style>

            {monitor ? (
                /* =====================================================================
                   MODE A: COMPACT CLEARDAY DASHBOARD (?monitor=1)
                   Proporsi lebih ramping, lapang, dan tidak penuh sesak
                   ===================================================================== */
                <div className="min-h-screen bg-(--cd-bg)">
                    {mobileSidebarOpen && (
                        <div
                            onClick={() => setMobileSidebarOpen(false)}
                            className="fixed inset-0 z-40 bg-(--cd-inverse)/48 transition-opacity duration-300 lg:hidden"
                            aria-hidden="true"
                        />
                    )}

                    {/* Slim Left Sidebar (224px) */}
                    <aside
                        className={`clearday-ease fixed inset-y-0 left-0 z-50 flex w-[224px] flex-col border-r border-(--cd-ink)/[0.08] bg-(--cd-card) transition-transform duration-[320ms] lg:translate-x-0 ${
                            mobileSidebarOpen ? 'translate-x-0' : '-translate-x-full'
                        }`}
                    >
                        <div className="flex h-14 items-center justify-between px-5">
                            <Link
                                href={buildUrl('/')}
                                className="flex items-center gap-2 rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--cd-primary)"
                            >
                                <BrandRingMark size={20} variant="blue" />
                                <span className="font-figtree text-[19px] font-semibold leading-none tracking-[-0.025em] text-(--cd-ink)">
                                    BoundTech
                                </span>
                            </Link>

                            <button
                                type="button"
                                onClick={() => setMobileSidebarOpen(false)}
                                className="flex h-8 w-8 items-center justify-center rounded-full bg-(--cd-surface) text-(--cd-ink) hover:bg-(--cd-tint) lg:hidden"
                                aria-label="Tutup Menu"
                            >
                                <svg className="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round">
                                    <path d="M4 4L12 12M12 4L4 12" />
                                </svg>
                            </button>
                        </div>

                        {/* Compact Lowongan Info */}
                        <div className="px-3.5 pt-1">
                            <div className="rounded-[12px] border border-(--cd-ink)/[0.08] bg-(--cd-bg) p-3">
                                <div className="flex items-center justify-between gap-1.5">
                                    <span className="text-[12px] font-medium text-(--cd-muted)">
                                        Lowongan #{formattedReqId}
                                    </span>
                                    <span
                                        className={`inline-flex h-5 items-center gap-1 rounded-full px-2 text-[11px] font-medium ${
                                            isOpen
                                                ? 'bg-(--cd-success-bg) text-(--cd-success)'
                                                : 'bg-(--cd-danger-bg) text-(--cd-danger)'
                                        }`}
                                    >
                                        <span
                                            className={`h-1.5 w-1.5 rounded-full ${
                                                isOpen ? 'bg-(--cd-success)' : 'bg-(--cd-danger)'
                                            }`}
                                        />
                                        {isOpen ? 'Dibuka' : 'Penuh'}
                                    </span>
                                </div>
                                <p className="font-figtree mt-1.5 truncate text-[14px] font-semibold text-(--cd-ink)">
                                    {judulLowongan}
                                </p>
                                <div className="tabular-figures mt-2 flex items-center justify-between border-t border-(--cd-ink)/[0.08] pt-2 text-[12px] text-(--cd-muted)">
                                    <span>v{currentVersion}</span>
                                    <span className="font-medium text-(--cd-ink)">
                                        {sisaInt}/{kuotaAwalInt} sisa
                                    </span>
                                </div>
                            </div>
                        </div>

                        {/* Navigation */}
                        <div className="flex-1 overflow-y-auto px-3.5 py-4">
                            <nav className="space-y-1" aria-label="Navigasi Dashboard">
                                {sidebarMenuItems.map((item) => {
                                    const active = activeSection === item.id;
                                    return (
                                        <button
                                            key={item.id}
                                            type="button"
                                            aria-current={active ? 'page' : undefined}
                                            onClick={() => {
                                                changeSection(item.id);
                                                setMobileSidebarOpen(false);
                                            }}
                                            className={`clearday-ease flex h-9 w-full items-center justify-between rounded-full px-3 text-[13px] font-medium transition-all duration-[160ms] ${
                                                active
                                                    ? 'bg-(--cd-tint) text-(--cd-accent)'
                                                    : 'text-(--cd-muted) hover:bg-(--cd-surface) hover:text-(--cd-ink)'
                                            }`}
                                        >
                                            <span className="flex items-center gap-2.5">
                                                <span className={active ? 'text-(--cd-accent)' : 'text-(--cd-muted)'}>
                                                    {item.icon}
                                                </span>
                                                <span>{item.label}</span>
                                            </span>

                                            {item.badge && (
                                                <span
                                                    className={`tabular-figures rounded-full px-2 py-0.5 text-[11px] font-medium ${
                                                        active
                                                            ? 'bg-(--cd-card) text-(--cd-accent)'
                                                            : 'bg-(--cd-surface) text-(--cd-muted)'
                                                    }`}
                                                >
                                                    {item.badge}
                                                </span>
                                            )}
                                        </button>
                                    );
                                })}
                            </nav>

                            <div className="mt-4 border-t border-(--cd-ink)/[0.08] pt-3">
                                <a
                                    href={buildUrl('/')}
                                    target="_blank"
                                    rel="noreferrer"
                                    className="flex h-9 items-center justify-between rounded-full px-3 text-[13px] font-medium text-(--cd-muted) transition-colors duration-[160ms] hover:bg-(--cd-surface) hover:text-(--cd-ink)"
                                >
                                    <span>Portal Pelamar</span>
                                    <svg className="h-3.5 w-3.5 text-(--cd-accent)" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round">
                                        <path d="M5 11L11 5M11 5H6M11 5V10" />
                                    </svg>
                                </a>
                                <Link
                                    href={buildUrl('/')}
                                    className="mt-0.5 flex h-9 items-center gap-2 rounded-full px-3 text-[13px] font-medium text-(--cd-muted) transition-colors duration-[160ms] hover:bg-(--cd-surface) hover:text-(--cd-ink)"
                                >
                                    <svg className="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round">
                                        <path d="M12.5 8H3.5M3.5 8L7.5 4M3.5 8L7.5 12" />
                                    </svg>
                                    <span>Beranda</span>
                                </Link>
                            </div>
                        </div>

                        {/* Compact Footer Status */}
                        <div className="border-t border-(--cd-ink)/[0.08] p-3.5">
                            <div className="space-y-1.5 rounded-[12px] bg-(--cd-surface) px-3 py-2.5 text-[12px]">
                                <div className="flex items-center justify-between">
                                    <span className="text-(--cd-muted)">Database</span>
                                    <span className="font-medium text-(--cd-ink)">{dbName}</span>
                                </div>
                                <div className="flex items-center justify-between">
                                    <span className="text-(--cd-muted)">ACID</span>
                                    <span
                                        className={`inline-flex h-5 items-center rounded-full px-2 text-[11px] font-medium ${
                                            selisihInt === 0
                                                ? 'bg-(--cd-success-bg) text-(--cd-success)'
                                                : 'bg-(--cd-danger-bg) text-(--cd-danger)'
                                        }`}
                                    >
                                        {selisihInt === 0 ? 'Sinkron' : `Selisih ${selisihInt}`}
                                    </span>
                                </div>
                            </div>
                        </div>
                    </aside>

                    <ConfirmDialog
                        open={resetDialogOpen}
                        title="Reset skenario?"
                        description="Ronde yang sedang berjalan ditutup dan data lowongan dikembalikan ke kondisi awal. Lamaran dan log yang dihapus tidak bisa dipulihkan."
                        icon={
                            <svg className="h-[18px] w-[18px]" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round">
                                <path d="M2.5 8a5.5 5.5 0 0 1 9.3-3.9L13.5 5.8M13.5 2.5v3.3h-3.3" />
                                <path d="M13.5 8a5.5 5.5 0 0 1-9.3 3.9" />
                            </svg>
                        }
                        confirmLabel="Reset sekarang"
                        busyLabel="Mereset..."
                        busy={resetting}
                        onConfirm={confirmReset}
                        onCancel={() => setResetDialogOpen(false)}
                    >
                        <div className="space-y-3">
                            <section className="rounded-[12px] border border-(--cd-ink)/[0.08] bg-(--cd-bg) p-3.5">
                                <h3 className="text-[12px] font-medium text-(--cd-muted)">Disimpan ke riwayat Perbandingan</h3>
                                {['2PL', 'OCC'].some((modeKey) => (Number(ringkasanStats[modeKey]?.n_request) || 0) > 0) ? (
                                    <ul className="mt-2 space-y-1.5 text-[13px]">
                                        {['2PL', 'OCC']
                                            .filter((modeKey) => (Number(ringkasanStats[modeKey]?.n_request) || 0) > 0)
                                            .map((modeKey) => (
                                                <li key={modeKey} className="flex items-center justify-between gap-3">
                                                    <span className="flex items-center gap-2 font-medium">
                                                        <span
                                                            aria-hidden="true"
                                                            className={`h-2 w-2 ${modeKey === 'OCC' ? 'rounded-[2px]' : 'rounded-full'}`}
                                                            style={{ backgroundColor: MODE_COLOR[modeKey] }}
                                                        />
                                                        Ronde {modeKey}
                                                    </span>
                                                    <span className="tabular-figures text-(--cd-muted)">
                                                        {Number(ringkasanStats[modeKey]?.n_request) || 0} transaksi
                                                    </span>
                                                </li>
                                            ))}
                                    </ul>
                                ) : (
                                    <p className="mt-1.5 text-[13px] text-(--cd-muted)">
                                        Belum ada transaksi, jadi tidak ada ronde yang disimpan.
                                    </p>
                                )}
                            </section>

                            <section className="rounded-[12px] border border-(--cd-ink)/[0.08] bg-(--cd-bg) p-3.5">
                                <h3 className="text-[12px] font-medium text-(--cd-muted)">Dikembalikan ke awal</h3>
                                <dl className="tabular-figures mt-2 space-y-1.5 text-[13px]">
                                    {[
                                        { label: 'Sisa kuota', from: sisaInt, to: kuotaAwalInt },
                                        { label: 'Versi baris', from: `v${currentVersion}`, to: 'v1' },
                                        { label: 'Lamaran', from: jumlahPelamarInt, to: 0 },
                                        { label: 'Log transaksi', from: logCounts.total, to: 0 },
                                    ].map((row) => (
                                        <div key={row.label} className="flex items-center justify-between gap-3">
                                            <dt className="text-(--cd-muted)">{row.label}</dt>
                                            <dd className="flex items-center gap-2 font-medium">
                                                <span className="text-(--cd-muted)">{row.from}</span>
                                                <svg className="h-3 w-3 text-(--cd-subtle)" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-label="menjadi">
                                                    <path d="M3.5 8H12.5M12.5 8L8.5 4M12.5 8L8.5 12" />
                                                </svg>
                                                <span>{row.to}</span>
                                            </dd>
                                        </div>
                                    ))}
                                </dl>
                            </section>
                        </div>
                    </ConfirmDialog>

                    {/* Right Content Shell */}
                    <div className="flex min-h-screen flex-col lg:pl-[224px]">
                        {/* Compact Top Header (56px) */}
                        <header className="sticky top-0 z-30 flex h-14 items-center justify-between gap-4 border-b border-(--cd-ink)/[0.08] bg-(--cd-bg)/85 px-5 backdrop-blur-xl">
                            <div className="flex min-w-0 items-center gap-2.5">
                                <button
                                    type="button"
                                    onClick={() => setMobileSidebarOpen(true)}
                                    className="flex h-9 shrink-0 items-center gap-1.5 rounded-full bg-(--cd-inverse) pl-1.5 pr-3 text-[13px] font-medium text-white hover:bg-(--cd-inverse-hover) lg:hidden"
                                >
                                    <span className="flex h-6 w-6 items-center justify-center rounded-full bg-(--cd-card) text-(--cd-ink)">
                                        <svg className="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round">
                                            <path d="M3 5H13M3 8H13M3 11H13" />
                                        </svg>
                                    </span>
                                    <span>Menu</span>
                                </button>

                                <div className="flex min-w-0 items-center gap-2 text-[13px]">
                                    <span className="hidden shrink-0 text-(--cd-muted) md:inline">Konsol Transaksi</span>
                                    <span className="hidden text-(--cd-ink)/25 md:inline">/</span>
                                    <span className="truncate font-medium text-(--cd-ink)">{judulLowongan}</span>
                                </div>
                            </div>

                            <div className="flex shrink-0 items-center gap-2">
                                <button
                                    type="button"
                                    onClick={() => setAutoPoll((prev) => !prev)}
                                    className="inline-flex h-9 items-center gap-2 rounded-full border border-(--cd-ink)/[0.16] bg-(--cd-card) px-3.5 text-[13px] font-medium text-(--cd-ink) transition-colors duration-[160ms] hover:bg-(--cd-surface)"
                                >
                                    <span
                                        className={`h-1.5 w-1.5 rounded-full ${
                                            autoPoll ? 'bg-(--cd-success)' : 'bg-(--cd-subtle)'
                                        }`}
                                    />
                                    <span className="hidden sm:inline">
                                        {autoPoll ? 'Sync 2 dtk' : 'Dijeda'}
                                    </span>
                                </button>

                                <button
                                    type="button"
                                    onClick={handleReset}
                                    disabled={resetting}
                                    aria-label={resetting ? 'Mereset skenario' : 'Reset skenario'}
                                    className="group inline-flex h-9 items-center gap-2.5 rounded-full bg-(--cd-primary) pl-1 pr-1 text-[13px] sm:pl-4 font-medium text-white shadow-[0_10px_20px_-6px_rgba(18,87,227,0.32)] transition-all duration-[160ms] hover:bg-[#0E46BD] active:bg-[#0B3A9E] disabled:bg-(--cd-surface) disabled:text-(--cd-muted) disabled:shadow-none"
                                >
                                    <span className={resetting ? 'px-3 sm:px-0' : 'hidden sm:inline'}>
                                        {resetting ? 'Mereset...' : 'Reset Skenario'}
                                    </span>
                                    {!resetting && (
                                        <span className="clearday-ease flex h-7 w-7 items-center justify-center rounded-full bg-(--cd-card) text-(--cd-accent) transition-transform duration-[160ms] group-hover:translate-x-0.5">
                                            <svg className="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round">
                                                <path d="M2.5 8a5.5 5.5 0 0 1 9.3-3.9L13.5 5.8M13.5 2.5v3.3h-3.3" />
                                            </svg>
                                        </span>
                                    )}
                                </button>
                            </div>
                        </header>

                        {/* Airy & Compact Main Workspace (max-w-1020px) */}
                        <main
                            aria-busy={isSectionPending}
                            className={`clearday-ease mx-auto w-full min-w-0 max-w-[1160px] flex-1 space-y-6 px-4 py-6 transition-opacity sm:px-6 lg:px-8 lg:py-8 duration-[160ms] ${
                                isSectionPending ? 'opacity-70' : 'opacity-100'
                            }`}
                        >
                            {flashStatus && (
                                <div className="clearday-enter flex items-center justify-between gap-3 rounded-[16px] border border-(--cd-ink)/[0.08] bg-(--cd-card) px-4 py-3 text-[13px] text-(--cd-ink)">
                                    <div className="flex items-center gap-2.5">
                                        <span
                                            className={`flex h-5 w-5 shrink-0 items-center justify-center rounded-full ${
                                                flashType === 'success'
                                                    ? 'bg-(--cd-success-bg) text-(--cd-success)'
                                                    : 'bg-(--cd-danger-bg) text-(--cd-danger)'
                                            }`}
                                        >
                                            {flashType === 'success' ? (
                                                <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round">
                                                    <path d="M3.5 8.5L6.5 11.5L12.5 4.5" />
                                                </svg>
                                            ) : (
                                                <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="2" strokeLinecap="round">
                                                    <path d="M4.5 4.5L11.5 11.5M11.5 4.5L4.5 11.5" />
                                                </svg>
                                            )}
                                        </span>
                                        <span>{flashStatus}</span>
                                    </div>
                                </div>
                            )}

                            <div className="flex flex-wrap items-end justify-between gap-3 border-b border-(--cd-ink)/[0.08] pb-5">
                                <div>
                                    <h1 className="font-figtree text-[22px] font-semibold leading-[1.2] tracking-[-0.02em] text-(--cd-ink)">
                                        {sectionMeta[activeSection]?.title}
                                    </h1>
                                    <p className="mt-1 text-[13px] text-(--cd-muted)">
                                        {sectionMeta[activeSection]?.description}
                                    </p>
                                </div>
                                <span className="tabular-figures text-[12px] text-(--cd-muted)">
                                    {autoPoll ? 'Diperbarui tiap 2 dtk' : 'Pembaruan dijeda'}
                                </span>
                            </div>

                            {/* GROUP 1: KPI (hanya di Ringkasan) */}
                            {activeSection === 'overview' && (
                                <section aria-label="Ringkasan Metrik" className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
                                    <KpiCard
                                        label="Sisa Kuota"
                                        footer={`${kuotaTerpakaiInt} terisi · okupansi ${occupancyPct}%`}
                                    >
                                        <div className="flex items-baseline gap-1.5">
                                            <span className="tabular-figures text-[28px] font-semibold leading-none tracking-[-0.03em] text-(--cd-ink)">
                                                {sisaInt}
                                            </span>
                                            <span className="tabular-figures text-[12px] text-(--cd-muted)">
                                                / {kuotaAwalInt} kursi
                                            </span>
                                        </div>
                                        <div className="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-(--cd-surface)">
                                            <div
                                                className="clearday-ease h-full rounded-full bg-(--cd-primary) transition-all duration-[480ms]"
                                                style={{ width: `${occupancyPct}%` }}
                                            />
                                        </div>
                                    </KpiCard>

                                    <KpiCard
                                        label="Integritas Data"
                                        badge={
                                            <span
                                                className={`inline-flex h-5 shrink-0 items-center rounded-full px-2 text-[11px] font-medium ${
                                                    selisihInt === 0
                                                        ? 'bg-(--cd-success-bg) text-(--cd-success)'
                                                        : 'bg-(--cd-danger-bg) text-(--cd-danger)'
                                                }`}
                                            >
                                                {selisihInt === 0 ? 'Sinkron' : 'Anomali'}
                                            </span>
                                        }
                                        footer={`${jumlahPelamarInt} pelamar · ${kuotaTerpakaiInt} kursi terpakai`}
                                    >
                                        <div className="flex items-baseline gap-1.5">
                                            <span
                                                className={`tabular-figures text-[28px] font-semibold leading-none tracking-[-0.03em] ${
                                                    selisihInt === 0 ? 'text-(--cd-success)' : 'text-(--cd-danger)'
                                                }`}
                                            >
                                                {selisihInt}
                                            </span>
                                            <span className="text-[12px] text-(--cd-muted)">selisih data</span>
                                        </div>
                                        <p className="mt-2.5 text-[12px] leading-[1.45] text-(--cd-muted)">
                                            Pelamar vs kursi terpakai
                                        </p>
                                    </KpiCard>

                                    <KpiCard
                                        label="Rasio Commit"
                                        footer={`${ringkasanStats.committed} commit · ${ringkasanStats.totalGagal} gagal`}
                                        footerTitle={`${ringkasanStats.kuotaHabis} kuota habis · ${ringkasanStats.konflikVersi} konflik versi · ${ringkasanStats.lockGagal} lock timeout/deadlock${
                                            ringkasanStats.lainnya > 0 ? ` · ${ringkasanStats.lainnya} lainnya` : ''
                                        }`}
                                    >
                                        <div className="flex items-baseline gap-1.5">
                                            <span className="tabular-figures text-[28px] font-semibold leading-none tracking-[-0.03em] text-(--cd-ink)">
                                                {ringkasanStats.tingkatSukses === null
                                                    ? '—'
                                                    : `${ringkasanStats.tingkatSukses.toFixed(1)}%`}
                                            </span>
                                            <span className="text-[12px] text-(--cd-muted)">
                                                {ringkasanStats.tingkatSukses === null ? 'belum ada yang selesai' : 'berhasil'}
                                            </span>
                                        </div>
                                        <div className="mt-3 h-1.5 w-full overflow-hidden rounded-full bg-(--cd-surface)">
                                            <div
                                                className="clearday-ease h-full rounded-full bg-(--cd-success) transition-all duration-[480ms]"
                                                style={{ width: `${ringkasanStats.tingkatSukses ?? 0}%` }}
                                            />
                                        </div>
                                    </KpiCard>

                                    <KpiCard label="Rata-Rata Durasi" footer="Per transaksi selesai">
                                        <dl className="space-y-2">
                                            {['2PL', 'OCC'].map((modeKey) => (
                                                <div key={modeKey} className="flex items-baseline justify-between gap-2">
                                                    <dt className="flex items-center gap-1.5 text-[12px] font-medium text-(--cd-ink)">
                                                        <span
                                                            aria-hidden="true"
                                                            className={`h-2 w-2 ${modeKey === 'OCC' ? 'rounded-[2px]' : 'rounded-full'}`}
                                                            style={{ backgroundColor: MODE_COLOR[modeKey] }}
                                                        />
                                                        {modeKey}
                                                    </dt>
                                                    <dd className="tabular-figures text-[18px] font-semibold leading-none tracking-[-0.02em] text-(--cd-ink)">
                                                        {formatDurasi(ringkasanStats[modeKey]?.durasi_avg_ms ?? null)}
                                                    </dd>
                                                </div>
                                            ))}
                                        </dl>
                                    </KpiCard>
                                </section>
                            )}

                            {/* GROUP 2: GRAFIK DURASI + RINGKASAN PROTOKOL & KURSI */}
                            {activeSection === 'overview' && (
                                <section className="grid grid-cols-1 items-stretch gap-4 xl:grid-cols-12">
                                    <div className="flex min-w-0 flex-col rounded-[16px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-5 xl:col-span-8">
                                        <div className="flex items-start justify-between gap-3 border-b border-(--cd-ink)/[0.08] pb-3">
                                            <div className="min-w-0">
                                                <h2 className="font-figtree text-[16px] font-semibold text-(--cd-ink)">
                                                    Durasi per transaksi
                                                </h2>
                                                <p className="mt-0.5 text-[12px] text-(--cd-muted)">
                                                    Bertumpuk fase 1 dan fase 2 · klik bar untuk membuka log
                                                </p>
                                            </div>
                                            <span className="tabular-figures shrink-0 rounded-full bg-(--cd-surface) px-2.5 py-0.5 text-[12px] font-medium text-(--cd-muted)">
                                                {latencyChartData.items.length} terakhir
                                            </span>
                                        </div>
                                        <DurationChart
                                            items={latencyChartData.items}
                                            height={352}
                                            averages={{
                                                '2PL': ringkasanStats['2PL']?.durasi_avg_ms ?? null,
                                                OCC: ringkasanStats.OCC?.durasi_avg_ms ?? null,
                                            }}
                                            selectedId={expandedLogId}
                                            onSelect={(id) =>
                                                setExpandedLogId((previous) => (previous === id ? null : id))
                                            }
                                        />
                                    </div>

                                    <div className="grid min-w-0 grid-cols-1 gap-4 md:grid-cols-2 xl:col-span-4 xl:grid-cols-1 xl:content-start">
                                        <div className="flex flex-col rounded-[16px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-5">
                                            <div className="flex items-start justify-between gap-3 border-b border-(--cd-ink)/[0.08] pb-3">
                                                <div className="min-w-0">
                                                    <h2 className="font-figtree text-[16px] font-semibold text-(--cd-ink)">
                                                        Perbandingan Protokol
                                                    </h2>
                                                    <p className="mt-0.5 text-[12px] text-(--cd-muted)">Dari ringkasan server</p>
                                                </div>
                                                <span className="tabular-figures shrink-0 rounded-full bg-(--cd-surface) px-2.5 py-0.5 text-[12px] font-medium text-(--cd-ink)">
                                                    v{currentVersion}
                                                </span>
                                            </div>

                                            <div className="mt-3 flex-1 divide-y divide-(--cd-ink)/[0.06]">
                                                {['2PL', 'OCC'].map((modeKey) => {
                                                    const data = ringkasanStats[modeKey];
                                                    const sukses = data?.tingkat_sukses ?? null;
                                                    const gagalProtokol =
                                                        modeKey === 'OCC'
                                                            ? Number(data?.gagal_konflik_versi) || 0
                                                            : (Number(data?.gagal_lock_timeout) || 0) + (Number(data?.gagal_deadlock) || 0);
                                                    return (
                                                        <div key={modeKey} className="py-3 first:pt-1 last:pb-1">
                                                            <div className="flex items-center justify-between gap-2">
                                                                <span className="flex min-w-0 items-center gap-1.5 text-[13px] font-semibold text-(--cd-ink)">
                                                                    <span
                                                                        aria-hidden="true"
                                                                        className={`h-2 w-2 shrink-0 ${modeKey === 'OCC' ? 'rounded-[2px]' : 'rounded-full'}`}
                                                                        style={{ backgroundColor: MODE_COLOR[modeKey] }}
                                                                    />
                                                                    <span className="truncate">
                                                                        {modeKey === 'OCC' ? 'OCC · cek versi' : 'Strict 2PL · FOR UPDATE'}
                                                                    </span>
                                                                </span>
                                                                <span className="tabular-figures shrink-0 text-[12px] text-(--cd-muted)">
                                                                    n = {data?.n_request ?? 0}
                                                                </span>
                                                            </div>

                                                            <dl className="mt-2.5 grid grid-cols-2 gap-3">
                                                                <div>
                                                                    <dt className="text-[11px] text-(--cd-muted)">Sukses</dt>
                                                                    <dd className="tabular-figures mt-0.5 text-[17px] font-semibold leading-none text-(--cd-ink)">
                                                                        {sukses === null ? '—' : `${Number(sukses).toFixed(1)}%`}
                                                                    </dd>
                                                                </div>
                                                                <div>
                                                                    <dt className="text-[11px] text-(--cd-muted)">Durasi rata-rata</dt>
                                                                    <dd className="tabular-figures mt-0.5 text-[17px] font-semibold leading-none text-(--cd-ink)">
                                                                        {formatDurasi(data?.durasi_avg_ms ?? null)}
                                                                    </dd>
                                                                </div>
                                                            </dl>

                                                            <div
                                                                className="mt-2.5 h-1 w-full overflow-hidden rounded-full bg-(--cd-surface)"
                                                                role="img"
                                                                aria-label={`Tingkat sukses ${modeKey} ${sukses === null ? 'belum ada' : `${sukses}%`}`}
                                                            >
                                                                <div
                                                                    className="clearday-ease h-full rounded-full transition-all duration-[480ms]"
                                                                    style={{
                                                                        width: `${sukses === null ? 0 : Math.min(100, Math.max(0, Number(sukses)))}%`,
                                                                        backgroundColor: MODE_COLOR[modeKey],
                                                                    }}
                                                                />
                                                            </div>

                                                            <p
                                                                className="tabular-figures mt-2 truncate text-[12px] text-(--cd-muted)"
                                                                title={
                                                                    modeKey === 'OCC'
                                                                        ? 'Konflik versi: validasi OCC menemukan versi baris sudah berubah'
                                                                        : 'Lock gagal: lock wait timeout atau deadlock'
                                                                }
                                                            >
                                                                {Number(data?.committed) || 0} commit · {Number(data?.gagal_kuota_habis) || 0} kuota habis ·{' '}
                                                                {gagalProtokol} {modeKey === 'OCC' ? 'konflik' : 'lock gagal'}
                                                            </p>
                                                        </div>
                                                    );
                                                })}
                                            </div>

                                            <button
                                                type="button"
                                                onClick={() => changeSection('compare')}
                                                className="mt-3 flex h-9 w-full items-center justify-center gap-1.5 rounded-full bg-(--cd-surface) text-[13px] font-medium text-(--cd-accent) transition-colors duration-[160ms] hover:bg-(--cd-tint) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--cd-primary)"
                                            >
                                                Bandingkan lengkap
                                                <svg className="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                                    <path d="M3.5 8H12.5M12.5 8L8.5 4M12.5 8L8.5 12" />
                                                </svg>
                                            </button>
                                        </div>

                                        <div className="rounded-[16px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-5">
                                            <div className="flex items-center justify-between gap-3">
                                                <div className="min-w-0">
                                                    <h2 className="font-figtree text-[16px] font-semibold text-(--cd-ink)">
                                                        Kursi
                                                    </h2>
                                                    <p className="tabular-figures mt-0.5 text-[12px] text-(--cd-muted)">
                                                        {kuotaTerpakaiInt} dari {kuotaAwalInt} terisi
                                                    </p>
                                                </div>
                                                <button
                                                    type="button"
                                                    onClick={() => changeSection('seats')}
                                                    className="inline-flex h-8 shrink-0 items-center gap-1 rounded-full px-3 text-[12px] font-medium text-(--cd-accent) transition-colors duration-[160ms] hover:bg-(--cd-surface) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--cd-primary)"
                                                >
                                                    Detail
                                                    <svg className="h-3 w-3" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                                        <path d="M3.5 8H12.5M12.5 8L8.5 4M12.5 8L8.5 12" />
                                                    </svg>
                                                </button>
                                            </div>
                                            <div className="mt-3.5 grid grid-cols-10 gap-1">
                                                {seatSlots.map(({ slotNumber, occupant }) => (
                                                    <div
                                                        key={slotNumber}
                                                        title={
                                                            occupant
                                                                ? `Kursi #${slotNumber}: ${occupant.nama}`
                                                                : `Kursi #${slotNumber}: Kosong`
                                                        }
                                                        className={`tabular-figures flex aspect-square items-center justify-center rounded-[6px] text-[10px] font-medium ${
                                                            occupant
                                                                ? 'bg-(--cd-primary) text-white'
                                                                : 'bg-(--cd-surface) text-(--cd-muted)'
                                                        }`}
                                                    >
                                                        {slotNumber}
                                                    </div>
                                                ))}
                                            </div>
                                        </div>
                                    </div>
                                </section>
                            )}

                            {activeSection === 'compare' && (
                                <ComparePanel
                                    ringkasan={ringkasan}
                                    integritas={integritas}
                                    runs={runsList}
                                    logs={logs}
                                    kuotaAwal={kuotaAwalInt}
                                    jedaDetik={jedaDetik}
                                    nowMs={nowMs}
                                    calmMode={calmMode}
                                />
                            )}

                            {/* GROUP 3: INNODB LOCKS INSPECTOR (Shown on 'locks') */}
                            {activeSection === 'locks' && (
                                <section className="rounded-[16px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-5">
                                    <div className="flex flex-wrap items-center justify-between gap-2 border-b border-(--cd-ink)/[0.08] pb-3">
                                        <div>
                                            <h2 className="font-figtree text-[16px] font-semibold text-(--cd-ink)">
                                                Inspeksi Kunci Baris InnoDB
                                            </h2>
                                            <p className="text-[12px] text-(--cd-muted)">
                                                performance_schema.data_locks
                                            </p>
                                        </div>

                                        <span
                                            className={`inline-flex h-6 items-center rounded-full px-2.5 text-[12px] font-medium ${
                                                Array.isArray(locks) && locks.length > 0
                                                    ? 'bg-(--cd-tint) text-(--cd-accent)'
                                                    : 'bg-(--cd-surface) text-(--cd-muted)'
                                            }`}
                                        >
                                            {Array.isArray(locks) && locks.length > 0
                                                ? `${locks.length} lock aktif`
                                                : 'Tidak ada lock aktif'}
                                        </span>
                                    </div>

                                    {lockError ? (
                                        <p className="mt-4 rounded-[12px] bg-(--cd-surface) p-3.5 text-[13px] text-(--cd-muted)">
                                            Akses ke performance_schema.data_locks tidak tersedia pada konfigurasi server ini.
                                        </p>
                                    ) : !locks || locks.length === 0 ? (
                                        <p className="mt-4 rounded-[12px] border border-(--cd-ink)/[0.08] bg-(--cd-bg) p-4 text-[13px] leading-[1.55] text-(--cd-muted)">
                                            Saat ini tidak ada Exclusive Lock (X) yang menahan baris{' '}
                                            <span className="font-medium text-(--cd-ink)">
                                                id_lowongan = {idLowongan}
                                            </span>
                                            . Status <span className="font-medium text-(--cd-success)">GRANTED</span> dan antrean{' '}
                                            <span className="font-medium text-(--cd-danger)">WAITING</span> akan tampil di sini saat transaksi 2PL berjalan.
                                        </p>
                                    ) : (
                                        <div className="mt-3 overflow-x-auto">
                                            <table className="w-full text-left text-[13px]">
                                                <thead>
                                                    <tr className="h-9 bg-(--cd-surface) text-[12px] font-medium text-(--cd-muted)">
                                                        <th className="rounded-l-[8px] px-4">Tipe Kunci</th>
                                                        <th className="px-4">Mode</th>
                                                        <th className="px-4">Status</th>
                                                        <th className="rounded-r-[8px] px-4">Target Baris</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-(--cd-ink)/[0.08]">
                                                    {locks.map((lk, idx) => (
                                                        <tr key={idx} className="h-11">
                                                            <td className="px-4 font-medium text-(--cd-ink)">
                                                                {lk.tipe_kunci}
                                                            </td>
                                                            <td className="px-4 font-medium text-(--cd-accent)">
                                                                {lk.mode_kunci}
                                                            </td>
                                                            <td className="px-4">
                                                                <span
                                                                    className={`inline-flex h-5 items-center rounded-full px-2 text-[11px] font-medium ${
                                                                        lk.status_kunci === 'GRANTED'
                                                                            ? 'bg-(--cd-success-bg) text-(--cd-success)'
                                                                            : 'bg-(--cd-danger-bg) text-(--cd-danger)'
                                                                    }`}
                                                                >
                                                                    {lk.status_kunci}
                                                                </span>
                                                            </td>
                                                            <td className="px-4 text-(--cd-muted)">
                                                                {lk.data_kunci ?? 'Table'}
                                                            </td>
                                                        </tr>
                                                    ))}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </section>
                            )}

                            {/* GROUP 4: SEATS & CANDIDATES DIRECTORY (Shown on 'seats') */}
                            {activeSection === 'seats' && (
                                <section className="grid grid-cols-1 gap-4 xl:grid-cols-12">
                                    <div className="rounded-[16px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-5 xl:col-span-6">
                                        <div className="flex items-center justify-between border-b border-(--cd-ink)/[0.08] pb-3">
                                            <div>
                                                <h2 className="font-figtree text-[16px] font-semibold text-(--cd-ink)">
                                                    Peta Alokasi {kuotaAwalInt} Kursi
                                                </h2>
                                                <p className="text-[12px] text-(--cd-muted)">
                                                    Okupansi {occupancyPct}% ({kuotaTerpakaiInt} terisi)
                                                </p>
                                            </div>
                                            <div className="relative flex h-10 w-10 items-center justify-center">
                                                <svg className="h-10 w-10 -rotate-90" viewBox="0 0 100 100">
                                                    <circle cx="50" cy="50" r={ringRadius} fill="transparent" stroke="#EEF2F8" strokeWidth="10" />
                                                    <circle
                                                        cx="50"
                                                        cy="50"
                                                        r={ringRadius}
                                                        fill="transparent"
                                                        stroke="#1257E3"
                                                        strokeWidth="10"
                                                        strokeLinecap="round"
                                                        strokeDasharray={ringCircumference}
                                                        strokeDashoffset={ringOffset}
                                                    />
                                                </svg>
                                                <span className="tabular-figures absolute text-[10px] font-semibold text-(--cd-ink)">
                                                    {occupancyPct}%
                                                </span>
                                            </div>
                                        </div>

                                        <div className="mt-4 grid grid-cols-4 gap-2 sm:grid-cols-5">
                                            {seatSlots.map(({ slotNumber, occupant }) => (
                                                <div
                                                    key={slotNumber}
                                                    className={`rounded-[10px] border p-2 text-center ${
                                                        occupant
                                                            ? 'border-(--cd-primary) bg-(--cd-primary) text-white'
                                                            : 'border-(--cd-ink)/[0.08] bg-(--cd-bg) text-(--cd-muted)'
                                                    }`}
                                                >
                                                    <span className="tabular-figures block text-[12px] font-semibold">
                                                        #{String(slotNumber).padStart(2, '0')}
                                                    </span>
                                                    <span className="mt-0.5 block truncate text-[11px] opacity-90">
                                                        {occupant ? occupant.nama : 'Kosong'}
                                                    </span>
                                                </div>
                                            ))}
                                        </div>
                                    </div>

                                    <div className="rounded-[16px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-5 xl:col-span-6">
                                        <div className="flex items-center justify-between border-b border-(--cd-ink)/[0.08] pb-3">
                                            <div>
                                                <h2 className="font-figtree text-[16px] font-semibold text-(--cd-ink)">
                                                    Kandidat Terdaftar
                                                </h2>
                                                <p className="text-[12px] text-(--cd-muted)">
                                                    Tercatat pada tabel lamaran
                                                </p>
                                            </div>
                                            <span className="tabular-figures rounded-full bg-(--cd-tint) px-2.5 py-0.5 text-[12px] font-medium text-(--cd-accent)">
                                                {jumlahPelamarInt} orang
                                            </span>
                                        </div>

                                        {pelamar.length === 0 ? (
                                            <p className="mt-4 rounded-[12px] border border-(--cd-ink)/[0.08] bg-(--cd-bg) p-5 text-center text-[13px] text-(--cd-muted)">
                                                Belum ada kandidat yang terdaftar pada gelombang ini.
                                            </p>
                                        ) : (
                                            <ul className="mt-2 max-h-[300px] divide-y divide-(--cd-ink)/[0.08] overflow-y-auto">
                                                {pelamar.map((item, idx) => (
                                                    <li
                                                        key={item.id_lamaran ?? idx}
                                                        className="flex h-11 items-center justify-between gap-3 px-1 text-[13px]"
                                                    >
                                                        <div className="flex items-center gap-2.5 truncate">
                                                            <span className="tabular-figures flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-(--cd-tint) text-[11px] font-medium text-(--cd-accent)">
                                                                {idx + 1}
                                                            </span>
                                                            <span className="truncate font-medium text-(--cd-ink)">
                                                                {item.nama}
                                                            </span>
                                                        </div>
                                                        <span className="inline-flex h-5 shrink-0 items-center rounded-full bg-(--cd-success-bg) px-2 text-[11px] font-medium text-(--cd-success)">
                                                            {item.status_lamaran ?? 'Terdaftar'}
                                                        </span>
                                                    </li>
                                                ))}
                                            </ul>
                                        )}
                                    </div>
                                </section>
                            )}

                            {/* GROUP 5: DETAILED TRANSACTION LOGS (Waktu Mulai, Validasi, Selesai) */}
                            {(activeSection === 'overview' || activeSection === 'logs') && (
                                <section className="rounded-[16px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-5">
                                    <div className="flex flex-wrap items-center justify-between gap-3 pb-4">
                                        <div>
                                            <h2 className="font-figtree text-[16px] font-semibold text-(--cd-ink)">
                                                Log Transactions
                                            </h2>
                                            <p className="text-[12px] text-(--cd-muted)">
                                                Waktu mulai, batas fase (2PL: dapat lock · OCC: selesai baca), dan selesai · klik baris untuk rincian
                                            </p>
                                        </div>

                                        <div className="flex flex-wrap items-center gap-1 rounded-full bg-(--cd-surface) p-1">
                                            {[
                                                { key: 'ALL', label: `Semua (${logCounts.total})` },
                                                { key: '2PL', label: `2PL (${logCounts['2PL']})` },
                                                { key: 'OCC', label: `OCC (${logCounts.OCC})` },
                                                { key: 'Committed', label: `Committed (${logCounts.Committed})` },
                                                { key: 'Rolled Back', label: `Rolled Back (${logCounts['Rolled Back']})` },
                                                { key: 'Waiting', label: `Waiting (${logCounts.Waiting})` },
                                            ].map((tab) => {
                                                const selected = logFilter === tab.key;
                                                return (
                                                    <button
                                                        key={tab.key}
                                                        type="button"
                                                        onClick={() => setLogFilter(tab.key)}
                                                        className={`clearday-ease tabular-figures h-7 rounded-full px-2.5 text-[12px] font-medium transition-all duration-[160ms] ${
                                                            selected
                                                                ? 'bg-(--cd-tint) text-(--cd-accent)'
                                                                : 'text-(--cd-muted) hover:bg-(--cd-card) hover:text-(--cd-ink)'
                                                        }`}
                                                    >
                                                        {tab.label}
                                                    </button>
                                                );
                                            })}
                                        </div>
                                    </div>

                                    {filteredLogs.length === 0 ? (
                                        <div className="rounded-[12px] border border-(--cd-ink)/[0.08] bg-(--cd-bg) p-7 text-center text-[13px] text-(--cd-muted)">
                                            Belum ada catatan transaksi untuk filter ini.
                                        </div>
                                    ) : (
                                        <div className="overflow-x-auto">
                                            <table className="w-full border-collapse text-left">
                                                <thead>
                                                    <tr className="h-9 bg-(--cd-surface) text-[12px] font-medium text-(--cd-muted)">
                                                        <th className="rounded-l-[8px] px-3">ID</th>
                                                        <th className="px-3">Kandidat & Protokol</th>
                                                        <th className="px-3">Waktu Mulai</th>
                                                        <th className="px-3">Batas Fase</th>
                                                        <th className="px-3">Waktu Selesai</th>
                                                        <th className="px-3">Durasi</th>
                                                        <th className="px-3">Status</th>
                                                        <th className="rounded-r-[8px] px-3 text-right">Detail</th>
                                                    </tr>
                                                </thead>
                                                <tbody className="divide-y divide-(--cd-ink)/[0.08] text-[13px]">
                                                    {filteredLogs.map((log) => {
                                                        const isExpanded = expandedLogId === log.id;
                                                        return (
                                                            <React.Fragment key={log.id}>
                                                                <tr
                                                                    onClick={() =>
                                                                        setExpandedLogId(
                                                                            isExpanded ? null : log.id
                                                                        )
                                                                    }
                                                                    className={`clearday-ease cursor-pointer transition-colors duration-[160ms] ${
                                                                        isExpanded
                                                                            ? 'bg-(--cd-tint)/45'
                                                                            : 'bg-(--cd-card) hover:bg-(--cd-surface)/60'
                                                                    }`}
                                                                >
                                                                    <td className="tabular-figures px-3 py-2.5 text-[12px] font-medium text-(--cd-muted)">
                                                                        #{String(log.id).padStart(2, '0')}
                                                                    </td>

                                                                    <td className="px-3 py-2.5">
                                                                        <div className="flex items-center gap-2">
                                                                            <span className="font-medium text-(--cd-ink)">
                                                                                {log.nama_pelamar}
                                                                            </span>
                                                                            <span
                                                                                className="inline-flex h-5 items-center rounded-full px-2 text-[11px] font-medium text-white"
                                                                                style={{ backgroundColor: MODE_COLOR[log.mode] ?? '#7C8799' }}
                                                                            >
                                                                                {log.mode}
                                                                            </span>
                                                                            {log.status === 'Rolled Back' && log.alasanLabel && (
                                                                                <span
                                                                                    className={`inline-flex h-5 items-center rounded-full px-2 text-[11px] font-medium ${
                                                                                        log.alasan === 'kuota_habis'
                                                                                            ? 'bg-(--cd-surface) text-(--cd-muted)'
                                                                                            : 'bg-(--cd-danger-bg) text-(--cd-danger)'
                                                                                    }`}
                                                                                >
                                                                                    {log.alasanLabel}
                                                                                </span>
                                                                            )}
                                                                        </div>
                                                                        {log.keterangan && (
                                                                            <p className="mt-0.5 max-w-[220px] truncate text-[11.5px] text-(--cd-muted)">
                                                                                {log.keterangan}
                                                                            </p>
                                                                        )}
                                                                    </td>

                                                                    <td className="tabular-figures px-3 py-2.5">
                                                                        <span className="block font-medium text-(--cd-ink)">
                                                                            {log.startFormatted}
                                                                        </span>
                                                                        <span className="block text-[11px] text-(--cd-muted)">
                                                                            Mulai
                                                                        </span>
                                                                    </td>

                                                                    <td className="tabular-figures px-3 py-2.5">
                                                                        <span
                                                                            className={`block font-medium ${
                                                                                log.startToValidationMs !== null
                                                                                    ? 'text-(--cd-accent)'
                                                                                    : 'text-(--cd-subtle)'
                                                                            }`}
                                                                        >
                                                                            {log.validationFormatted}
                                                                        </span>
                                                                        <span className="block text-[11px] text-(--cd-muted)">
                                                                            {log.phaseBoundaryLabel}
                                                                            {log.startToValidationMs !== null
                                                                                ? ` +${formatDeltaMs(
                                                                                      log.startToValidationMs
                                                                                  )}`
                                                                                : ''}
                                                                        </span>
                                                                    </td>

                                                                    <td className="tabular-figures px-3 py-2.5">
                                                                        <span className="block font-medium text-(--cd-ink)">
                                                                            {log.endFormatted}
                                                                        </span>
                                                                        <span className="block text-[11px] text-(--cd-muted)">
                                                                            {log.validationToEndMs !== null
                                                                                ? `+${formatDeltaMs(
                                                                                      log.validationToEndMs
                                                                                  )}`
                                                                                : log.status === 'Waiting'
                                                                                  ? 'Berjalan'
                                                                                  : 'Selesai'}
                                                                        </span>
                                                                    </td>

                                                                    <td className="tabular-figures px-3 py-2.5 font-semibold text-(--cd-ink)">
                                                                        {formatDeltaMs(log.totalDurationMs)}
                                                                    </td>

                                                                    <td className="px-3 py-2.5">
                                                                        <span
                                                                            className={`inline-flex h-5 items-center gap-1.5 rounded-full px-2 text-[11.5px] font-medium ${
                                                                                log.status === 'Committed'
                                                                                    ? 'bg-(--cd-success-bg) text-(--cd-success)'
                                                                                    : log.status === 'Waiting'
                                                                                      ? 'bg-(--cd-tint) text-(--cd-accent)'
                                                                                      : 'bg-(--cd-danger-bg) text-(--cd-danger)'
                                                                            }`}
                                                                        >
                                                                            <span
                                                                                className={`h-1.5 w-1.5 rounded-full ${
                                                                                    log.status === 'Committed'
                                                                                        ? 'bg-(--cd-success)'
                                                                                        : log.status === 'Waiting'
                                                                                          ? 'bg-(--cd-primary)'
                                                                                          : 'bg-(--cd-danger)'
                                                                                }`}
                                                                            />
                                                                            {log.status}
                                                                        </span>
                                                                    </td>

                                                                    <td className="px-3 py-2.5 text-right">
                                                                        <span className="inline-flex h-7 w-7 items-center justify-center rounded-full bg-(--cd-surface) text-(--cd-ink)">
                                                                            <svg
                                                                                className={`clearday-ease h-3.5 w-3.5 transition-transform duration-[320ms] ${
                                                                                    isExpanded ? 'rotate-180' : ''
                                                                                }`}
                                                                                viewBox="0 0 16 16"
                                                                                fill="none"
                                                                                stroke="currentColor"
                                                                                strokeWidth="1.75"
                                                                                strokeLinecap="round"
                                                                                strokeLinejoin="round"
                                                                            >
                                                                                <path d="M4 6L8 10L12 6" />
                                                                            </svg>
                                                                        </span>
                                                                    </td>
                                                                </tr>

                                                                {isExpanded && (
                                                                    <tr className="bg-(--cd-bg)">
                                                                        <td colSpan={8} className="px-4 py-4">
                                                                            <div className="clearday-enter rounded-[12px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-4">
                                                                                <div className="grid grid-cols-1 gap-3 md:grid-cols-3">
                                                                                    <div className="rounded-[8px] bg-(--cd-surface) p-3">
                                                                                        <div className="flex items-center justify-between text-[12px]">
                                                                                            <span className="font-medium text-(--cd-ink)">
                                                                                                1. Waktu Mulai
                                                                                            </span>
                                                                                            <span className="tabular-figures font-semibold text-(--cd-ink)">
                                                                                                {log.startFormatted}
                                                                                            </span>
                                                                                        </div>
                                                                                        <p className="mt-1 text-[12px] text-(--cd-muted)">
                                                                                            {log.phase1Text}
                                                                                        </p>
                                                                                    </div>

                                                                                    <div className="rounded-[8px] bg-(--cd-tint)/65 p-3">
                                                                                        <div className="flex items-center justify-between text-[12px]">
                                                                                            <span className="font-medium text-(--cd-accent)">
                                                                                                2. {log.phaseBoundaryLabel}
                                                                                            </span>
                                                                                            <span className="tabular-figures font-semibold text-(--cd-accent)">
                                                                                                {log.validationFormatted}
                                                                                            </span>
                                                                                        </div>
                                                                                        <p className="mt-1 text-[12px] text-(--cd-ink)/80">
                                                                                            {log.startToValidationMs !== null
                                                                                                ? `Fase 1 ${formatDeltaMs(log.startToValidationMs)}. `
                                                                                                : 'Batas fase tidak tercatat. '}
                                                                                            {log.phase2Text}
                                                                                            {log.validationToEndMs !== null
                                                                                                ? ` Fase 2 ${formatDeltaMs(log.validationToEndMs)}.`
                                                                                                : ''}
                                                                                        </p>
                                                                                    </div>

                                                                                    <div
                                                                                        className={`rounded-[8px] p-3 ${
                                                                                            log.status === 'Committed'
                                                                                                ? 'bg-(--cd-success-bg)/75'
                                                                                                : log.status ===
                                                                                                    'Waiting'
                                                                                                  ? 'bg-(--cd-surface)'
                                                                                                  : 'bg-(--cd-danger-bg)/75'
                                                                                        }`}
                                                                                    >
                                                                                        <div className="flex items-center justify-between text-[12px]">
                                                                                            <span
                                                                                                className={`font-medium ${
                                                                                                    log.status ===
                                                                                                    'Committed'
                                                                                                        ? 'text-(--cd-success)'
                                                                                                        : log.status ===
                                                                                                            'Waiting'
                                                                                                          ? 'text-(--cd-ink)'
                                                                                                          : 'text-(--cd-danger)'
                                                                                                }`}
                                                                                            >
                                                                                                3. Waktu Selesai
                                                                                            </span>
                                                                                            <span className="tabular-figures font-semibold text-(--cd-ink)">
                                                                                                {log.endFormatted}
                                                                                            </span>
                                                                                        </div>
                                                                                        <p className="mt-1 text-[12px] text-(--cd-ink)/80">
                                                                                            {log.status === 'Committed'
                                                                                                ? 'Perubahan disimpan permanen (DB Commit).'
                                                                                                : log.status ===
                                                                                                    'Waiting'
                                                                                                  ? 'Transaksi masih berjalan.'
                                                                                                  : `Perubahan dibatalkan (DB Rollback)${
                                                                                                        log.alasanLabel
                                                                                                            ? `: ${log.alasanLabel.toLowerCase()}`
                                                                                                            : ''
                                                                                                    }.`}
                                                                                        </p>
                                                                                    </div>
                                                                                </div>

                                                                                <div className="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-(--cd-ink)/[0.08] pt-2.5 text-[12px] text-(--cd-muted)">
                                                                                    <span>
                                                                                        <strong className="font-medium text-(--cd-ink)">
                                                                                            Catatan:
                                                                                        </strong>{' '}
                                                                                        {log.keterangan || 'Tidak ada catatan tambahan.'}
                                                                                    </span>
                                                                                    <span className="tabular-figures">
                                                                                        {log.waktu_mulai ?? '—'} → {log.waktu_selesai ?? '—'}
                                                                                    </span>
                                                                                </div>
                                                                            </div>
                                                                        </td>
                                                                    </tr>
                                                                )}
                                                            </React.Fragment>
                                                        );
                                                    })}
                                                </tbody>
                                            </table>
                                        </div>
                                    )}
                                </section>
                            )}
                        </main>
                    </div>
                </div>
            ) : (
                /* =====================================================================
                   MODE B: PORTAL PENDAFTARAN KANDIDAT (TANPA DAFTAR KANDIDAT)
                   ===================================================================== */
                <div
                    className="min-h-screen bg-(--cd-bg)"
                    style={{
                        backgroundImage:
                            'radial-gradient(1100px 420px at 50% -160px, var(--cd-tint), transparent 70%)',
                        backgroundRepeat: 'no-repeat',
                    }}
                >
                    <header
                        className={`clearday-ease sticky top-0 z-40 border-b bg-(--cd-bg)/85 backdrop-blur-xl transition-[border-color,box-shadow] duration-[320ms] ${
                            scrolled
                                ? 'border-(--cd-ink)/[0.08] shadow-[0_8px_24px_-16px_rgba(11,18,32,0.18)]'
                                : 'border-transparent'
                        }`}
                    >
                        <div className="mx-auto flex h-16 max-w-[1120px] items-center justify-between gap-4 px-5 md:px-8">
                            <Link
                                href={buildUrl('/')}
                                className="flex items-center gap-2.5 rounded-full focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--cd-primary)"
                            >
                                <BrandRingMark size={22} variant="blue" />
                                <span className="font-figtree text-[20px] font-semibold leading-none tracking-[-0.025em] text-(--cd-ink)">
                                    BoundTech
                                </span>
                            </Link>

                            <div className="flex items-center gap-2">
                            <ThemeToggle isDark={isDark} onToggle={toggleTheme} />
                            <Link
                                href={buildUrl('/')}
                                className="inline-flex h-10 items-center gap-2 rounded-full border border-(--cd-ink)/[0.16] bg-(--cd-card) px-4 text-[14px] font-medium text-(--cd-ink) transition-colors duration-[160ms] hover:bg-(--cd-surface) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--cd-primary)"
                            >
                                <svg className="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                    <path d="M12.5 8H3.5M3.5 8L7.5 4M3.5 8L7.5 12" />
                                </svg>
                                <span className="hidden sm:inline">Detail lowongan</span>
                                <span className="sm:hidden">Lowongan</span>
                            </Link>
                            </div>
                        </div>
                    </header>

                    <main>
                        {/* Judul lowongan */}
                        <section className="clearday-enter mx-auto max-w-[1120px] px-5 pt-10 md:px-8 md:pt-14">
                            <p className="tabular-figures text-[14px] font-medium text-(--cd-muted)">
                                Lowongan #{formattedReqId}
                                <span className="mx-2 text-(--cd-ink)/25">/</span>
                                <span className="text-(--cd-ink)">Formulir lamaran</span>
                            </p>

                            <div className="mt-3 flex flex-wrap items-end justify-between gap-4">
                                <div className="min-w-0">
                                    <h1 className="font-figtree text-balance text-[clamp(28px,1.143vw+23.54px,40px)] font-medium leading-[1.15] tracking-[-0.025em] text-(--cd-ink)">
                                        {judulLowongan}
                                    </h1>
                                    <ul className="mt-3 flex flex-wrap items-center gap-x-5 gap-y-2 text-[15px] text-(--cd-muted)">
                                        <li className="flex items-center gap-1.5">
                                            <svg className="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                                <rect x="2.5" y="4.5" width="11" height="8.5" rx="1.5" />
                                                <path d="M6 4.5V3.5A1 1 0 0 1 7 2.5H9A1 1 0 0 1 10 3.5V4.5" />
                                            </svg>
                                            {departemen}
                                        </li>
                                        <li className="flex items-center gap-1.5">
                                            <svg className="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                                <path d="M8 14S3.5 9.8 3.5 6.5A4.5 4.5 0 0 1 12.5 6.5C12.5 9.8 8 14 8 14Z" />
                                                <circle cx="8" cy="6.5" r="1.5" />
                                            </svg>
                                            {lokasiKerja}
                                        </li>
                                        <li className="tabular-figures flex items-center gap-1.5">
                                            <svg className="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                                <circle cx="6" cy="5.5" r="2.5" />
                                                <path d="M1.5 13.5C1.5 11.3 3.5 9.5 6 9.5S10.5 11.3 10.5 13.5" />
                                                <path d="M11 3.2A2.5 2.5 0 0 1 11 7.8M12.5 9.8C13.7 10.4 14.5 11.8 14.5 13.5" />
                                            </svg>
                                            {kuotaAwalInt} kuota
                                        </li>
                                    </ul>
                                </div>

                                <span
                                    className={`inline-flex h-6 items-center gap-1.5 rounded-full px-2.5 text-[13px] font-medium ${
                                        isOpen ? 'bg-(--cd-success-bg) text-(--cd-success)' : 'bg-(--cd-danger-bg) text-(--cd-danger)'
                                    }`}
                                >
                                    <span
                                        aria-hidden="true"
                                        className={`h-1.5 w-1.5 rounded-full ${isOpen ? 'bg-(--cd-success)' : 'bg-(--cd-danger)'}`}
                                    />
                                    {isOpen ? `Dibuka · ${sisaInt} kursi tersisa` : 'Kuota penuh'}
                                </span>
                            </div>
                        </section>

                        {/* Formulir & ketersediaan kursi */}
                        <section className="mx-auto max-w-[1120px] px-5 pb-20 pt-8 md:px-8 md:pt-10">
                            <div className="grid grid-cols-1 items-start gap-6 lg:grid-cols-12">
                                <div
                                    className="clearday-enter overflow-hidden rounded-[20px] border border-(--cd-ink)/[0.08] bg-(--cd-card) shadow-[0_1px_2px_rgba(11,18,32,0.04),0_16px_40px_-24px_rgba(11,18,32,0.18)] lg:col-span-8"
                                    style={{ animationDelay: '60ms' }}
                                >
                                    <div className="border-b border-(--cd-ink)/[0.08] px-6 py-5 sm:px-8">
                                        <h2 className="font-figtree text-[20px] font-medium leading-[1.25] tracking-[-0.02em] text-(--cd-ink)">
                                            Formulir lamaran
                                        </h2>
                                        <p className="mt-1 text-[15px] leading-[1.5] text-(--cd-muted)">
                                            Isi nama, pilih protokol transaksi, lalu kirim. Server memeriksa kuota secara atomik sebelum menyimpan.
                                        </p>
                                    </div>

                                    {(flashStatus || processing) && (
                                        <div className="px-6 pt-6 sm:px-8" aria-live="polite">
                                            {processing ? (
                                                <div className="clearday-enter flex items-start gap-3 rounded-[14px] border border-(--cd-primary)/20 bg-(--cd-tint)/45 p-4">
                                                    <BrandRingMark size={18} variant="blue" spin className="mt-0.5" />
                                                    <div className="min-w-0 flex-1">
                                                        <div className="flex flex-wrap items-center justify-between gap-2">
                                                            <span className="text-[15px] font-medium text-(--cd-ink)">
                                                                {activeMethod === 'OCC'
                                                                    ? `Memvalidasi versi v${currentVersion}`
                                                                    : 'Menunggu dan menahan lock baris'}
                                                            </span>
                                                            <span className="tabular-figures text-[13px] font-semibold text-(--cd-accent)">
                                                                {(elapsedMs / 1000).toFixed(1)} dtk
                                                            </span>
                                                        </div>
                                                        <p className="mt-1 text-[14px] leading-[1.5] text-(--cd-muted)">
                                                            {activeMethod === 'OCC'
                                                                ? 'Data dibaca tanpa lock; versi dicocokkan sebelum commit.'
                                                                : 'Request lain yang masuk bersamaan mengantre sampai lock dilepas.'}
                                                        </p>
                                                    </div>
                                                </div>
                                            ) : (
                                                <div
                                                    className={`clearday-enter flex items-start gap-3 rounded-[14px] border p-4 ${
                                                        flashType === 'success'
                                                            ? 'border-(--cd-success)/20 bg-(--cd-success-bg)/60'
                                                            : 'border-(--cd-danger)/20 bg-(--cd-danger-bg)/60'
                                                    }`}
                                                >
                                                    <span
                                                        className={`flex h-6 w-6 shrink-0 items-center justify-center rounded-full ${
                                                            flashType === 'success'
                                                                ? 'bg-(--cd-success) text-(--cd-card)'
                                                                : 'bg-(--cd-danger) text-(--cd-card)'
                                                        }`}
                                                        aria-hidden="true"
                                                    >
                                                        {flashType === 'success' ? (
                                                            <svg className="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" strokeLinejoin="round">
                                                                <path d="M3.5 8.5L6.5 11.5L12.5 4.5" />
                                                            </svg>
                                                        ) : (
                                                            <svg className="h-3.5 w-3.5" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round">
                                                                <path d="M4.5 4.5L11.5 11.5M11.5 4.5L4.5 11.5" />
                                                            </svg>
                                                        )}
                                                    </span>
                                                    <div className="min-w-0">
                                                        <p
                                                            className={`text-[14px] font-medium ${
                                                                flashType === 'success' ? 'text-(--cd-success)' : 'text-(--cd-danger)'
                                                            }`}
                                                        >
                                                            {flashType === 'success' ? 'Lamaran tersimpan' : 'Lamaran tidak tersimpan'}
                                                            {flashSkenario ? ` · ${flashSkenario}` : ''}
                                                        </p>
                                                        <p className="mt-0.5 text-[15px] leading-[1.5] text-(--cd-ink)">
                                                            {flashStatus}
                                                        </p>
                                                    </div>
                                                </div>
                                            )}
                                        </div>
                                    )}

                                    <form onSubmit={handleSubmitSelected} noValidate>
                                        <div className="space-y-7 px-6 py-6 sm:px-8">
                                            <div>
                                                <div className="flex items-center justify-between gap-3">
                                                    <label
                                                        htmlFor="nama"
                                                        className="block text-[14px] font-medium leading-[1.3] text-(--cd-ink)"
                                                    >
                                                        Nama lengkap
                                                    </label>
                                                    <button
                                                        type="button"
                                                        onClick={fillRandomCandidate}
                                                        disabled={processing}
                                                        className="rounded-full text-[13px] font-medium text-(--cd-accent) transition-colors duration-[160ms] hover:text-(--cd-accent-hover) disabled:text-(--cd-subtle) focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--cd-primary)"
                                                    >
                                                        Isi nama acak
                                                    </button>
                                                </div>
                                                <input
                                                    ref={nameInputRef}
                                                    id="nama"
                                                    type="text"
                                                    value={data.nama}
                                                    onChange={(e) => setData('nama', e.target.value)}
                                                    placeholder="Contoh: Dina Pratiwi"
                                                    autoComplete="name"
                                                    disabled={processing}
                                                    aria-invalid={Boolean(errors.nama)}
                                                    aria-describedby={errors.nama ? 'nama-error' : undefined}
                                                    className={`mt-2 h-12 w-full rounded-[12px] bg-(--cd-card) px-4 text-[16px] text-(--cd-ink) placeholder-(--cd-subtle) transition-[border-color,box-shadow] duration-[160ms] focus:outline-none disabled:bg-(--cd-surface) disabled:text-(--cd-muted) ${
                                                        errors.nama
                                                            ? 'border border-(--cd-danger) shadow-[0_0_0_3px_rgba(197,34,31,0.12)]'
                                                            : 'border border-(--cd-ink)/[0.16] hover:border-(--cd-ink)/40 focus:border-(--cd-primary) focus:shadow-[0_0_0_3px_rgba(18,87,227,0.16)]'
                                                    }`}
                                                />
                                                {errors.nama && (
                                                    <p id="nama-error" className="mt-2 flex items-center gap-1.5 text-[13px] text-(--cd-danger)">
                                                        <svg className="h-4 w-4 shrink-0" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round">
                                                            <circle cx="8" cy="8" r="6" />
                                                            <path d="M8 5.2V8.2M8 10.8H8.01" />
                                                        </svg>
                                                        <span>{errors.nama}</span>
                                                    </p>
                                                )}
                                            </div>

                                            <fieldset disabled={processing}>
                                                <legend className="text-[14px] font-medium leading-[1.3] text-(--cd-ink)">
                                                    Protokol transaksi
                                                </legend>
                                                <div className="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                                                    {[
                                                        {
                                                            value: '2PL',
                                                            title: 'Strict 2PL',
                                                            tag: 'Pessimistic',
                                                            description:
                                                                'Baris dikunci dengan FOR UPDATE; request bersamaan diproses berurutan.',
                                                        },
                                                        {
                                                            value: 'OCC',
                                                            title: 'OCC',
                                                            tag: `Optimistic · v${currentVersion}`,
                                                            description:
                                                                'Dibaca tanpa lock; bila versi berubah sebelum commit, lamaran di-rollback.',
                                                        },
                                                    ].map((option) => {
                                                        const checked = selectedMethod === option.value;
                                                        return (
                                                            <label
                                                                key={option.value}
                                                                className={`clearday-ease relative flex cursor-pointer gap-3 rounded-[14px] border p-4 transition-[border-color,background-color,box-shadow] duration-[160ms] has-[:focus-visible]:outline-2 has-[:focus-visible]:outline-offset-2 has-[:focus-visible]:outline-(--cd-primary) ${
                                                                    checked
                                                                        ? 'border-(--cd-primary) bg-(--cd-tint)/35 shadow-[0_0_0_1px_#1257E3]'
                                                                        : 'border-(--cd-ink)/[0.08] bg-(--cd-card) hover:border-(--cd-ink)/[0.16]'
                                                                }`}
                                                            >
                                                                <input
                                                                    type="radio"
                                                                    name="protokol"
                                                                    value={option.value}
                                                                    checked={checked}
                                                                    onChange={() => setSelectedMethod(option.value)}
                                                                    className="sr-only"
                                                                />
                                                                <span
                                                                    aria-hidden="true"
                                                                    className={`mt-0.5 flex h-[18px] w-[18px] shrink-0 items-center justify-center rounded-full border ${
                                                                        checked ? 'border-(--cd-primary)' : 'border-(--cd-subtle)'
                                                                    }`}
                                                                >
                                                                    {checked && <span className="h-2.5 w-2.5 rounded-full bg-(--cd-primary)" />}
                                                                </span>
                                                                <span className="min-w-0">
                                                                    <span className="flex flex-wrap items-center gap-2">
                                                                        <span className="font-figtree text-[16px] font-semibold text-(--cd-ink)">
                                                                            {option.title}
                                                                        </span>
                                                                        <span className="tabular-figures text-[13px] text-(--cd-muted)">
                                                                            {option.tag}
                                                                        </span>
                                                                    </span>
                                                                    <span className="mt-1 block text-[14px] leading-[1.5] text-(--cd-muted)">
                                                                        {option.description}
                                                                    </span>
                                                                </span>
                                                            </label>
                                                        );
                                                    })}
                                                </div>
                                            </fieldset>
                                        </div>

                                        <div className="flex flex-col-reverse gap-3 border-t border-(--cd-ink)/[0.08] bg-(--cd-bg) px-6 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-8">
                                            <p className="text-[13px] leading-[1.5] text-(--cd-muted)">
                                                Satu nama hanya bisa terdaftar sekali.
                                            </p>
                                            <button
                                                type="submit"
                                                disabled={processing}
                                                className="group inline-flex h-12 min-w-[180px] shrink-0 items-center justify-between gap-4 rounded-full bg-(--cd-primary) pl-6 pr-2 text-[15px] font-medium text-white shadow-[0_12px_24px_-6px_rgba(18,87,227,0.32)] transition-all duration-[160ms] ease-[cubic-bezier(0.22,1,0.36,1)] hover:bg-[#0E46BD] active:bg-[#0B3A9E] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-(--cd-primary) disabled:bg-(--cd-surface) disabled:text-(--cd-muted) disabled:shadow-none"
                                            >
                                                <span>
                                                    {processing
                                                        ? activeMethod === 'OCC'
                                                            ? 'Memvalidasi...'
                                                            : 'Memproses...'
                                                        : `Kirim via ${selectedMethod === 'OCC' ? 'OCC' : '2PL'}`}
                                                </span>
                                                <span className="flex h-8 w-8 items-center justify-center rounded-full bg-(--cd-card) text-(--cd-accent) transition-transform duration-[160ms] ease-[cubic-bezier(0.22,1,0.36,1)] group-hover:translate-x-0.5 group-disabled:translate-x-0 group-disabled:text-(--cd-subtle)">
                                                    <svg className="h-4 w-4" viewBox="0 0 16 16" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
                                                        <path d="M3.5 8H12.5M12.5 8L8.5 4M12.5 8L8.5 12" />
                                                    </svg>
                                                </span>
                                            </button>
                                        </div>
                                    </form>
                                </div>

                                <aside
                                    className="clearday-enter lg:sticky lg:top-24 lg:col-span-4"
                                    style={{ animationDelay: '120ms' }}
                                    aria-labelledby="ketersediaan-heading"
                                >
                                    <div className="rounded-[20px] border border-(--cd-ink)/[0.08] bg-(--cd-card) p-6 shadow-[0_1px_2px_rgba(11,18,32,0.04),0_16px_40px_-24px_rgba(11,18,32,0.18)]">
                                        <h2 id="ketersediaan-heading" className="text-[14px] font-medium text-(--cd-muted)">
                                            Ketersediaan kursi
                                        </h2>
                                        <p className="mt-2 flex items-baseline gap-2">
                                            <span className="tabular-figures text-[40px] font-semibold leading-none tracking-[-0.03em] text-(--cd-ink)">
                                                {sisaInt}
                                            </span>
                                            <span className="tabular-figures text-[15px] text-(--cd-muted)">
                                                dari {kuotaAwalInt} tersisa
                                            </span>
                                        </p>

                                        <div
                                            className="mt-4 h-1.5 w-full overflow-hidden rounded-full bg-(--cd-surface)"
                                            role="progressbar"
                                            aria-label="Kursi terisi"
                                            aria-valuemin={0}
                                            aria-valuemax={kuotaAwalInt}
                                            aria-valuenow={kuotaTerpakaiInt}
                                        >
                                            <div
                                                className="clearday-ease h-full rounded-full bg-(--cd-primary) transition-all duration-[480ms]"
                                                style={{ width: `${occupancyPct}%` }}
                                            />
                                        </div>

                                        <div className="mt-5 grid grid-cols-10 gap-1.5" aria-hidden="true">
                                            {seatSlots.map(({ slotNumber, occupant }) => (
                                                <span
                                                    key={slotNumber}
                                                    title={`Kursi ${slotNumber}: ${occupant ? 'terisi' : 'tersedia'}`}
                                                    className={`aspect-square rounded-[5px] ${
                                                        occupant
                                                            ? 'bg-(--cd-primary)'
                                                            : 'border border-(--cd-ink)/[0.12] bg-(--cd-bg)'
                                                    }`}
                                                />
                                            ))}
                                        </div>
                                        <div className="mt-3 flex items-center gap-4 text-[13px] text-(--cd-muted)">
                                            <span className="flex items-center gap-1.5">
                                                <span className="h-2.5 w-2.5 rounded-[3px] bg-(--cd-primary)" aria-hidden="true" />
                                                Terisi
                                            </span>
                                            <span className="flex items-center gap-1.5">
                                                <span className="h-2.5 w-2.5 rounded-[3px] border border-(--cd-ink)/[0.2] bg-(--cd-bg)" aria-hidden="true" />
                                                Tersedia
                                            </span>
                                        </div>

                                        <dl className="mt-5 divide-y divide-(--cd-ink)/[0.08] border-t border-(--cd-ink)/[0.08] text-[14px]">
                                            <div className="flex items-center justify-between py-2.5">
                                                <dt className="text-(--cd-muted)">Terisi</dt>
                                                <dd className="tabular-figures font-medium text-(--cd-ink)">
                                                    {kuotaTerpakaiInt} kursi
                                                </dd>
                                            </div>
                                            <div className="flex items-center justify-between py-2.5">
                                                <dt className="text-(--cd-muted)">Versi data</dt>
                                                <dd className="tabular-figures font-medium text-(--cd-ink)">v{currentVersion}</dd>
                                            </div>
                                            <div className="flex items-center justify-between pt-2.5">
                                                <dt className="text-(--cd-muted)">Integritas</dt>
                                                <dd>
                                                    <span
                                                        className={`inline-flex h-6 items-center rounded-full px-2.5 text-[13px] font-medium ${
                                                            selisihInt === 0
                                                                ? 'bg-(--cd-success-bg) text-(--cd-success)'
                                                                : 'bg-(--cd-danger-bg) text-(--cd-danger)'
                                                        }`}
                                                    >
                                                        {selisihInt === 0 ? 'Sinkron' : `Selisih ${selisihInt}`}
                                                    </span>
                                                </dd>
                                            </div>
                                        </dl>
                                    </div>
                                </aside>
                            </div>
                        </section>
                    </main>

                    <footer className="border-t border-(--cd-ink)/[0.08] bg-(--cd-bg) py-8">
                        <div className="mx-auto flex max-w-[1120px] flex-wrap items-center justify-between gap-4 px-5 text-[13px] text-(--cd-muted) md:px-8">
                            <div className="flex items-center gap-2.5">
                                <BrandRingMark size={18} variant="blue" />
                                <span>BoundTech Engineering · Concurrency Control Lab</span>
                            </div>
                            <Link
                                href={buildUrl('/')}
                                className="group inline-flex h-11 items-center gap-1.5 text-[15px] font-medium text-(--cd-accent) transition-colors duration-[160ms] hover:text-(--cd-accent-hover) hover:underline hover:underline-offset-4"
                            >
                                <span>Kembali ke Halaman Utama</span>
                                <svg
                                    className="clearday-ease h-4 w-4 transition-transform duration-[160ms] group-hover:translate-x-1"
                                    viewBox="0 0 16 16"
                                    fill="none"
                                    stroke="currentColor"
                                    strokeWidth="1.6"
                                    strokeLinecap="round"
                                    strokeLinejoin="round"
                                >
                                    <path d="M3.5 8H12.5M12.5 8L8.5 4M12.5 8L8.5 12" />
                                </svg>
                            </Link>
                        </div>
                    </footer>
                </div>
            )}
        </div>
    );
}

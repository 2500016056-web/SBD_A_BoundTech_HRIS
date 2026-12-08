@php
    $isMonitor = !empty($monitor);

    $idLowongan = data_get($lowongan, 'id_lowongan', data_get($lowongan, 'id', 2));
    $judulLowongan = data_get(
        $lowongan,
        'judul_lowongan',
        data_get(
            $lowongan,
            'judul',
            data_get(
                $lowongan,
                'nama_lowongan',
                data_get($lowongan, 'posisi', data_get($lowongan, 'nama_posisi', 'Software Engineer — Flash Recruitment'))
            )
        )
    );
    $versiDb = $versiDb ?? data_get($lowongan, 'version', data_get($lowongan, 'versi', 1));

    $kuotaAwalInt = max(1, (int) ($kuotaAwal ?? 20));
    $sisaInt = max(0, (int) ($sisa ?? data_get($lowongan, 'jumlah_posisi', 0)));
    $kuotaTerpakaiInt = (int) ($kuotaTerpakai ?? ($kuotaAwalInt - $sisaInt));
    $jumlahPelamarInt = (int) ($jumlahPelamar ?? 0);
    $selisihInt = (int) ($selisih ?? ($jumlahPelamarInt - $kuotaTerpakaiInt));
    $persenSisa = min(100, max(0, (int) round(($sisaInt / $kuotaAwalInt) * 100)));
    $statusLowonganRaw = strtolower(trim((string) data_get($lowongan, 'status_lowongan', 'dibuka')));
    $isOpen = $sisaInt > 0 && $statusLowonganRaw === 'dibuka';
    $nextSeatNumber = min($kuotaAwalInt, $kuotaTerpakaiInt + 1);

    $pelamarList = collect($pelamar ?? []);
    $lockList = collect($locks ?? []);
    $logList = collect($logs ?? []);

    $formatMs = static function ($value): string {
        if ($value === null || $value === '') {
            return '—';
        }
        try {
            if ($value instanceof \DateTimeInterface) {
                return $value->format('H:i:s.v');
            }
            return \Carbon\Carbon::parse((string) $value)->format('H:i:s.v');
        } catch (\Throwable $e) {
            return (string) $value;
        }
    };

    $calcDurationMs = static function ($start, $end): ?int {
        if (empty($start) || empty($end)) {
            return null;
        }
        try {
            $dtStart = $start instanceof \DateTimeInterface ? $start : \Carbon\Carbon::parse((string) $start);
            $dtEnd = $end instanceof \DateTimeInterface ? $end : \Carbon\Carbon::parse((string) $end);
            $msStart = ((int) $dtStart->format('U') * 1000) + (int) $dtStart->format('v');
            $msEnd = ((int) $dtEnd->format('U') * 1000) + (int) $dtEnd->format('v');
            return max(0, $msEnd - $msStart);
        } catch (\Throwable $e) {
            return null;
        }
    };

    $classifyStatus = static function ($rawStatus): string {
        $norm = strtolower(str_replace(['_', '-'], ' ', trim((string) $rawStatus)));
        if (str_contains($norm, 'commit') || str_contains($norm, 'sukses') || str_contains($norm, 'berhasil')) {
            return 'committed';
        }
        if (str_contains($norm, 'wait') || str_contains($norm, 'menunggu') || str_contains($norm, 'pending')) {
            return 'waiting';
        }
        if (
            str_contains($norm, 'roll') ||
            str_contains($norm, 'fail') ||
            str_contains($norm, 'gagal') ||
            str_contains($norm, 'abort') ||
            str_contains($norm, 'conflict') ||
            str_contains($norm, 'tolak')
        ) {
            return 'rolled_back';
        }
        return 'other';
    };

    $normalizeMethod = static function ($rawMethod): string {
        $upper = strtoupper(trim((string) $rawMethod));
        if (str_contains($upper, '2PL') || str_contains($upper, 'LOCK')) {
            return '2PL';
        }
        if (str_contains($upper, 'OCC') || str_contains($upper, 'OPT')) {
            return 'OCC';
        }
        return $upper !== '' ? $upper : '—';
    };

    $totalLogs = $logList->count();
    $committedLogs = 0;
    $rolledBackLogs = 0;
    $waitingLogs = 0;
    foreach ($logList as $logItem) {
        $cat = $classifyStatus(data_get($logItem, 'status', ''));
        if ($cat === 'committed') {
            $committedLogs++;
        } elseif ($cat === 'rolled_back') {
            $rolledBackLogs++;
        } elseif ($cat === 'waiting') {
            $waitingLogs++;
        }
    }

    $grantedLocks = 0;
    $waitingLocks = 0;
    foreach ($lockList as $lockItem) {
        $lStatus = strtoupper(trim((string) data_get(
            $lockItem,
            'status_kunci',
            data_get($lockItem, 'LOCK_STATUS', data_get($lockItem, 'lock_status', ''))
        )));
        if ($lStatus === 'GRANTED') {
            $grantedLocks++;
        } elseif ($lStatus === 'WAITING') {
            $waitingLocks++;
        }
    }

    $feedbackType = null;
    $feedbackMessage = null;
    $feedbackMethod = session('skenario') ?? session('metode') ?? session('method');

    if (session()->has('status') || session()->has('pesan')) {
        $rawMsg = (string) (session('status') ?? session('pesan'));
        $rawType = strtolower(trim((string) session('status_type', '')));
        if ($rawType === 'error' || $rawType === 'danger' || $rawType === 'failed') {
            $feedbackType = 'rolled_back';
        } elseif ($rawType === 'success') {
            $feedbackType = 'committed';
        } else {
            $lowMsg = strtolower($rawMsg);
            $feedbackType = (str_contains($lowMsg, 'roll') || str_contains($lowMsg, 'gagal') || str_contains($lowMsg, 'tolak') || str_contains($lowMsg, 'konflik') || str_contains($lowMsg, 'habis'))
                ? 'rolled_back'
                : 'committed';
        }
        $feedbackMessage = $rawMsg;
    } elseif (session()->has('success')) {
        $feedbackType = 'committed';
        $feedbackMessage = session('success');
    } elseif (session()->has('error') || session()->has('danger') || session()->has('rollback') || session()->has('warning')) {
        $feedbackType = 'rolled_back';
        $feedbackMessage = session('error') ?? session('danger') ?? session('rollback') ?? session('warning');
    }

    if (empty($feedbackMethod) && is_string($feedbackMessage)) {
        if (stripos($feedbackMessage, '2PL') !== false || stripos($feedbackMessage, 'lock') !== false) {
            $feedbackMethod = '2PL';
        } elseif (stripos($feedbackMessage, 'OCC') !== false || stripos($feedbackMessage, 'optimistic') !== false) {
            $feedbackMethod = 'OCC';
        }
    }

    $namaInputValue = ($feedbackType === 'committed' && !$errors->any()) ? '' : old('nama');
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $isMonitor ? 'BoundTech Terminal — Server Monitor' : 'BoundTech Direct — Talent Boarding Pass' }}</title>

    @if($isMonitor)
        <noscript><meta http-equiv="refresh" content="2"></noscript>
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=JetBrains+Mono:wght@400;500;600&family=Lora:ital,wght@0,400;1,400&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --color-near-black: #090909;
            --color-almost-white: #f7f9fa;
            --color-soft-white: #f0f0f0;
            --color-steel: #828384;
            --color-graphite: #474747;
            --color-iron: #423738;
            --color-ash: #6b6b6b;
            --color-signal-violet: #af50ff;
            --color-lavender-mist: #e1bdff;

            --font-sans: 'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            --font-mono: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
            --font-serif-editorial: 'Lora', Georgia, Cambria, "Times New Roman", Times, serif;
        }

        body {
            background-color: var(--color-almost-white);
            color: var(--color-near-black);
            font-family: var(--font-sans);
            font-weight: 400;
            font-size: 16px;
            line-height: 1.5;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        .font-editorial {
            font-family: var(--font-serif-editorial);
            font-style: italic;
            font-weight: 400;
            letter-spacing: -0.03em;
        }

        .font-stamp {
            font-family: var(--font-mono);
            font-weight: 400;
            text-transform: uppercase;
            letter-spacing: 0.2em;
        }

        .font-mono-tabular {
            font-family: var(--font-mono);
            font-variant-numeric: tabular-nums;
        }

        .violet-bloom-surface {
            background: radial-gradient(125% 125% at 88% 12%, #c985ff 0%, #af50ff 52%, #8e2de2 100%);
        }

        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(5px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .animate-fade-up {
            animation: fadeUp 0.28s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        @keyframes pollSweep {
            0% { transform: scaleX(0); }
            100% { transform: scaleX(1); }
        }
        .poll-sweep-active {
            transform-origin: left center;
            animation: pollSweep 2s linear infinite;
        }

        /* Subtle light scrollbar */
        ::-webkit-scrollbar {
            width: 6px;
            height: 6px;
        }
        ::-webkit-scrollbar-track {
            background: #f7f9fa;
        }
        ::-webkit-scrollbar-thumb {
            background: #d4d4d8;
            border-radius: 9999px;
        }
        ::-webkit-scrollbar-thumb:hover {
            background: #828384;
        }
    </style>
</head>
<body class="min-h-screen flex flex-col bg-[#f7f9fa] text-[#090909] selection:bg-[#af50ff] selection:text-white">

@if(!$isMonitor)
    {{-- =================================================================
         APPLICANT PORTAL (/ & /flashsale)
         dope.security Light Editorial Aesthetic — Boarding Pass Layout
         Strictly isolated from monitor mode
    ================================================================== --}}
    <header class="sticky top-0 z-30 border-b border-[#090909]/10 bg-[#f7f9fa]/80 shadow-[0_1px_2px_0_rgba(16,24,40,0.05)] backdrop-blur-[10px]">
        <div class="mx-auto flex max-w-[1200px] items-center justify-between gap-4 px-6 py-4">
            {{-- Left: Brand Wordmark --}}
            <a href="{{ route('flashsale') }}" class="flex items-center gap-2.5 text-[#090909] transition-opacity hover:opacity-75">
                <span class="inline-block h-2.5 w-2.5 rounded-full bg-[#af50ff]"></span>
                <span class="text-[16px] font-medium tracking-[-0.01em]">boundtech.hris</span>
            </a>

            {{-- Center: Stamped Boarding Route --}}
            <div class="hidden items-center gap-3 text-[11px] font-medium uppercase tracking-[0.14em] text-[#6b6b6b] md:flex">
                <span>REQ #{{ $idLowongan }}</span>
                <span class="text-[#828384]">/</span>
                <span>CONCURRENCY GATEWAY</span>
            </div>

            {{-- Right: Telemetry Pills --}}
            <div class="flex items-center gap-2.5">
                <span class="rounded-full border border-[#090909]/15 bg-[#f0f0f0] px-3.5 py-1.5 font-mono-tabular text-[11px] font-medium uppercase tracking-[0.07em] text-[#090909]">
                    SNAP v{{ $versiDb }}
                </span>

                <span class="inline-flex items-center gap-2 rounded-full border border-[#090909] bg-[#090909] px-3.5 py-1.5 text-[11px] font-medium uppercase tracking-[0.07em] text-[#f7f9fa]">
                    <span class="h-1.5 w-1.5 rounded-full {{ $isOpen ? 'bg-[#af50ff] animate-pulse' : 'bg-[#828384]' }}"></span>
                    {{ $isOpen ? 'GATE OPEN' : 'GATE CLOSED' }}
                </span>
            </div>
        </div>
    </header>

    <main class="mx-auto w-full max-w-[1200px] flex-1 px-6 py-10 sm:py-16">
        {{-- Split Hero Composition: 6 Cols Editorial Left + 6 Cols Boarding Pass Right --}}
        <div class="grid grid-cols-1 items-stretch gap-10 lg:grid-cols-12 lg:gap-12">

            {{-- Left Column: Editorial Typography & Connected Route Protocol --}}
            <section class="flex flex-col justify-between lg:col-span-6" aria-label="Editorial Overview">
                <div>
                    <p class="font-stamp text-[11px] text-[#6b6b6b]">
                        DIRECT RECRUITMENT · CLASS {{ $idLowongan }}
                    </p>

                    {{-- GrandSlang Italic + Geometric Sans Weight 300 Pairing --}}
                    <h1 class="mt-5 text-[42px] font-light leading-[1.06] tracking-[-0.03em] text-[#090909] sm:text-[56px]">
                        <span class="font-editorial block text-[46px] font-normal text-[#090909] sm:text-[62px]">
                            Claim your seat
                        </span>
                        <span class="mt-1 block font-normal">
                            {{ $judulLowongan }}
                        </span>
                        <span class="font-editorial mt-1 block text-[38px] text-[#474747] sm:text-[48px]">
                            under live contention.
                        </span>
                    </h1>

                    <p class="mt-6 max-w-[500px] text-[17px] font-light leading-[1.6] text-[#474747]">
                        Satu baris kuota diperebutkan secara bersamaan. Pilih eksekusi pesimis dengan penguncian baris eksklusif atau validasi versi optimis tanpa kunci.
                    </p>
                </div>

                {{-- Connected Route Protocol (Inspired by dope.security's route node markers) --}}
                <div class="mt-10 space-y-6">
                    <div class="rounded-[19.2px] border border-[#090909]/12 bg-white p-6">
                        <div class="flex items-center justify-between text-[10px] font-medium uppercase tracking-[0.18em] text-[#6b6b6b]">
                            <span>EXECUTION PIPELINE</span>
                            <span class="font-mono-tabular text-[#090909]">LATENCY ~3.0S</span>
                        </div>

                        {{-- Horizontal Node Route --}}
                        <div class="mt-5 flex items-center justify-between gap-2">
                            <div class="flex flex-col items-start">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full border border-[#090909] bg-[#f7f9fa] font-mono-tabular text-[10px] font-medium">01</span>
                                <span class="mt-2 font-mono-tabular text-[12px] font-medium text-[#090909]">READ v{{ $versiDb }}</span>
                                <span class="text-[11px] text-[#6b6b6b]">Snapshot</span>
                            </div>

                            <div class="h-px flex-1 bg-[#090909]/20"></div>

                            <div class="flex flex-col items-center">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full bg-[#af50ff] font-mono-tabular text-[10px] font-medium text-white">02</span>
                                <span class="mt-2 font-mono-tabular text-[12px] font-medium text-[#090909]">2PL / OCC</span>
                                <span class="text-[11px] text-[#6b6b6b]">Contention</span>
                            </div>

                            <div class="h-px flex-1 bg-[#090909]/20"></div>

                            <div class="flex flex-col items-end">
                                <span class="flex h-6 w-6 items-center justify-center rounded-full border border-[#090909] bg-[#090909] font-mono-tabular text-[10px] font-medium text-[#f7f9fa]">03</span>
                                <span class="mt-2 font-mono-tabular text-[12px] font-medium text-[#090909]">COMMIT</span>
                                <span class="text-[11px] text-[#6b6b6b]">Seat Locked</span>
                            </div>
                        </div>
                    </div>

                    {{-- Hairline-Separated Protocol Notes --}}
                    <div class="divide-y divide-[#090909]/12 border-y border-[#090909]/12 text-[14px]">
                        <div class="flex items-baseline justify-between gap-4 py-3.5">
                            <span class="font-mono-tabular text-[12px] font-medium uppercase tracking-[0.07em] text-[#090909]">STRICT 2PL</span>
                            <span class="text-right text-[#474747]">Mengunci baris kuota (<code class="font-mono-tabular text-[12px] text-[#090909]">FOR UPDATE</code>) hingga transaksi selesai.</span>
                        </div>
                        <div class="flex items-baseline justify-between gap-4 py-3.5">
                            <span class="font-mono-tabular text-[12px] font-medium uppercase tracking-[0.07em] text-[#090909]">OCC CHECK</span>
                            <span class="text-right text-[#474747]">Tanpa kunci awal; memverifikasi versi <code class="font-mono-tabular text-[12px] text-[#090909]">v{{ $versiDb }}</code> sebelum menulis.</span>
                        </div>
                    </div>
                </div>
            </section>

            {{-- Right Column: The Boarding Pass Card (19.2px radius, hairline border, barcode, perforated divider) --}}
            <section class="lg:col-span-6" aria-label="Candidate Boarding Pass">
                <div class="flex h-full flex-col justify-between rounded-[19.2px] border border-[#090909]/15 bg-white">

                    {{-- Upper Pass Section: Flight/Seat Telemetry --}}
                    <div class="p-7 sm:p-9">
                        {{-- Boarding Pass Header Row --}}
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <div class="inline-flex items-center gap-2 text-[11px] font-medium uppercase tracking-[0.16em] text-[#6b6b6b]">
                                    <svg class="h-3.5 w-3.5 text-[#af50ff]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <path d="M12 2L14.5 9.5L22 12L14.5 14.5L12 22L9.5 14.5L2 12L9.5 9.5L12 2Z"/>
                                    </svg>
                                    <span>TALENT BOARDING PASS</span>
                                </div>
                                <div class="mt-2.5 flex items-center gap-2.5 font-mono-tabular text-[14px] font-medium text-[#090909]">
                                    <span>SNAPSHOT v{{ $versiDb }}</span>
                                    <span class="text-[#828384]">→</span>
                                    <span>{{ $isOpen ? 'SEAT #' . str_pad((string) $nextSeatNumber, 2, '0', STR_PAD_LEFT) : 'FULL' }}</span>
                                </div>
                            </div>

                            {{-- Signature Vertical Boarding Pass Barcode --}}
                            <div class="flex flex-col items-end" aria-hidden="true">
                                <svg class="h-9 w-24 text-[#090909]" viewBox="0 0 96 36" fill="currentColor">
                                    <rect x="0" y="0" width="2" height="36"/>
                                    <rect x="5" y="0" width="4" height="36"/>
                                    <rect x="12" y="0" width="1.5" height="36"/>
                                    <rect x="16" y="0" width="3" height="36"/>
                                    <rect x="22" y="0" width="1.5" height="36"/>
                                    <rect x="27" y="0" width="5" height="36"/>
                                    <rect x="35" y="0" width="2" height="36"/>
                                    <rect x="40" y="0" width="1.5" height="36"/>
                                    <rect x="45" y="0" width="3.5" height="36"/>
                                    <rect x="52" y="0" width="2" height="36"/>
                                    <rect x="57" y="0" width="4" height="36"/>
                                    <rect x="64" y="0" width="1.5" height="36"/>
                                    <rect x="69" y="0" width="3" height="36"/>
                                    <rect x="75" y="0" width="1.5" height="36"/>
                                    <rect x="80" y="0" width="4.5" height="36"/>
                                    <rect x="88" y="0" width="2" height="36"/>
                                    <rect x="93" y="0" width="3" height="36"/>
                                </svg>
                                <span class="mt-1 font-mono-tabular text-[9px] tracking-[0.22em] text-[#828384]">BT-00{{ $idLowongan }}-V{{ $versiDb }}</span>
                            </div>
                        </div>

                        {{-- 3-Column Metrics Grid --}}
                        <div class="mt-7 grid grid-cols-3 gap-4 rounded-[12px] border border-[#090909]/10 bg-[#f7f9fa] p-4">
                            <div>
                                <span class="block text-[10px] font-medium uppercase tracking-[0.14em] text-[#6b6b6b]">SISA KUOTA</span>
                                <div class="mt-1.5 flex items-baseline gap-1 font-mono-tabular">
                                    <span class="text-[28px] font-light leading-none tracking-[-0.02em] text-[#090909]">{{ $sisaInt }}</span>
                                    <span class="text-[13px] text-[#828384]">/{{ $kuotaAwalInt }}</span>
                                </div>
                            </div>

                            <div class="border-l border-[#090909]/10 pl-4">
                                <span class="block text-[10px] font-medium uppercase tracking-[0.14em] text-[#6b6b6b]">TERSEDIA</span>
                                <div class="mt-1.5 font-mono-tabular">
                                    <span class="text-[28px] font-light leading-none tracking-[-0.02em] text-[#090909]">{{ $persenSisa }}%</span>
                                </div>
                            </div>

                            <div class="border-l border-[#090909]/10 pl-4">
                                <span class="block text-[10px] font-medium uppercase tracking-[0.14em] text-[#6b6b6b]">VERSI ROW</span>
                                <div class="mt-1.5 font-mono-tabular">
                                    <span class="text-[28px] font-light leading-none tracking-[-0.02em] text-[#af50ff]">v{{ $versiDb }}</span>
                                </div>
                            </div>
                        </div>

                        {{-- Symmetrical 2x10 Seat Matrix Grid --}}
                        <div class="mt-5">
                            <div class="flex items-center justify-between text-[10px] font-medium uppercase tracking-[0.14em] text-[#6b6b6b]">
                                <span>ALLOCATION SEAT MAP</span>
                                <span class="font-mono-tabular">{{ $kuotaTerpakaiInt }} BOOKED · {{ $sisaInt }} OPEN</span>
                            </div>
                            <div class="mt-2.5 grid grid-cols-10 gap-1.5" aria-hidden="true">
                                @for($i = 1; $i <= $kuotaAwalInt; $i++)
                                    <span
                                        class="h-2.5 rounded-[3px] transition-colors {{ $i <= $sisaInt ? 'border border-[#090909]/35 bg-[#f7f9fa]' : 'bg-[#090909]' }}"
                                        title="Seat {{ $i }}"
                                    ></span>
                                @endfor
                            </div>
                        </div>
                    </div>

                    {{-- Perforated Boarding Pass Tear Line --}}
                    <div class="relative flex items-center">
                        <span class="-ml-3 h-6 w-6 rounded-full border-r border-[#090909]/15 bg-[#f7f9fa]"></span>
                        <div class="w-full border-t border-dashed border-[#090909]/20"></div>
                        <span class="-mr-3 h-6 w-6 rounded-full border-l border-[#090909]/15 bg-[#f7f9fa]"></span>
                    </div>

                    {{-- Lower Pass Section: Application Form & Action Controls --}}
                    <div class="p-7 sm:p-9">
                        {{-- Validation Error Box --}}
                        @if($errors->any())
                            <div class="animate-fade-up mb-5 rounded-[8px] border border-[#090909] bg-[#f0f0f0] p-4 text-[13px] text-[#090909]" role="alert">
                                <p class="font-mono-tabular text-[11px] font-semibold uppercase tracking-[0.1em]">INPUT VALIDATION REQUIRED</p>
                                <ul class="mt-1 list-disc space-y-0.5 pl-4 text-[#474747]">
                                    @foreach($errors->all() as $err)
                                        <li>{{ $err }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        {{-- Transaction Feedback Alert --}}
                        @if($feedbackMessage !== null)
                            @php $isCommitted = $feedbackType === 'committed'; @endphp
                            <div id="feedback-banner" class="animate-fade-up mb-5 flex items-start justify-between gap-3 rounded-[8px] border {{ $isCommitted ? 'border-[#af50ff] bg-[#e1bdff]/25' : 'border-[#090909]/30 bg-[#f0f0f0]' }} p-4" role="status">
                                <div class="space-y-1.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-full {{ $isCommitted ? 'bg-[#af50ff] text-white' : 'bg-[#090909] text-[#f7f9fa]' }} px-2.5 py-0.5 font-mono-tabular text-[10px] font-medium uppercase tracking-[0.12em]">
                                            {{ $isCommitted ? 'COMMITTED' : 'ROLLED BACK' }}
                                        </span>
                                        @if(!empty($feedbackMethod))
                                            @php $normBadge = $normalizeMethod($feedbackMethod); @endphp
                                            <span class="rounded-full border border-[#090909]/20 bg-white px-2.5 py-0.5 font-mono-tabular text-[10px] font-medium text-[#090909]">
                                                {{ $normBadge }}
                                            </span>
                                        @endif
                                    </div>
                                    <p class="text-[13px] leading-[1.5] text-[#090909]">
                                        {{ $feedbackMessage }}
                                    </p>
                                </div>
                                <button
                                    type="button"
                                    onclick="document.getElementById('feedback-banner').remove()"
                                    class="rounded-[6px] p-1 text-[#6b6b6b] transition-colors hover:bg-[#090909]/5 hover:text-[#090909]"
                                    aria-label="Tutup notifikasi"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                                        <line x1="18" y1="6" x2="6" y2="18"/>
                                        <line x1="6" y1="6" x2="18" y2="18"/>
                                    </svg>
                                </button>
                            </div>
                        @endif

                        {{-- Closed Gate Advisory --}}
                        @if(!$isOpen)
                            <div class="mb-5 rounded-[8px] border border-[#090909]/25 bg-[#f0f0f0] p-4 text-[13px] text-[#474747]" role="note">
                                <span class="font-mono-tabular text-[11px] font-semibold uppercase tracking-[0.1em] text-[#090909]">GATE CLOSED · 0 SEATS</span>
                                <p class="mt-1">Pengajuan baru akan otomatis dikembalikan (<span class="font-medium text-[#090909]">Rolled Back</span>) oleh validasi kuota server.</p>
                            </div>
                        @endif

                        <form id="lamaran-form" method="POST" action="{{ route('lamar.pakai_lock') }}" class="space-y-6" novalidate>
                            @csrf
                            <input type="hidden" name="version_awal" id="version-awal" value="{{ $versiDb }}">

                            {{-- Passenger / Candidate Name Input --}}
                            <div>
                                <div class="flex items-center justify-between">
                                    <label for="nama-kandidat" class="text-[11px] font-medium uppercase tracking-[0.14em] text-[#090909]">
                                        CANDIDATE NAME
                                    </label>
                                    <span id="nama-counter" class="font-mono-tabular text-[11px] text-[#828384]">0 / 100</span>
                                </div>

                                <div class="mt-2">
                                    <input
                                        type="text"
                                        id="nama-kandidat"
                                        name="nama"
                                        value="{{ $namaInputValue }}"
                                        placeholder="Ketik nama lengkap kandidat..."
                                        minlength="2"
                                        maxlength="100"
                                        autocomplete="off"
                                        required
                                        class="h-12 w-full rounded-[8px] border {{ $errors->has('nama') ? 'border-[#af50ff] ring-2 ring-[#af50ff]/20' : 'border-[#090909]/25' }} bg-[#f7f9fa] px-4 text-[15px] text-[#090909] placeholder:text-[#828384] transition-colors focus:border-[#090909] focus:bg-white focus:outline-none"
                                    >
                                </div>

                                <p id="nama-inline-error" class="mt-1.5 hidden font-mono-tabular text-[11px] font-medium text-[#af50ff]"></p>
                                <p class="mt-1.5 text-[12px] text-[#6b6b6b]">
                                    2–100 karakter · Satu nama hanya berlaku untuk satu pengajuan berhasil.
                                </p>
                            </div>

                            {{-- Action Controls: Pill Signal Violet Primary CTA + 8px Radius Near-Black Button --}}
                            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                <button
                                    type="submit"
                                    id="btn-2pl"
                                    formaction="{{ route('lamar.pakai_lock') }}"
                                    data-method="2PL"
                                    class="inline-flex h-12 items-center justify-center gap-2 rounded-full bg-[#af50ff] px-6 text-[14px] font-medium text-white transition-all hover:bg-[#9c38f5] active:scale-[0.99] focus:outline-none disabled:pointer-events-none disabled:opacity-40"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <rect x="3" y="11" width="18" height="11" rx="2" ry="2"/>
                                        <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                                    </svg>
                                    <span>Lamar · Strict 2PL</span>
                                </button>

                                <button
                                    type="submit"
                                    id="btn-occ"
                                    formaction="{{ route('lamar.occ') }}"
                                    data-method="OCC"
                                    class="inline-flex h-12 items-center justify-center gap-2 rounded-[8px] border border-[#090909] bg-[#090909] px-5 text-[14px] font-normal text-[#f7f9fa] transition-all hover:bg-[#242424] active:scale-[0.99] focus:outline-none disabled:pointer-events-none disabled:opacity-40"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                        <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                        <polyline points="9 12 11 14 15 10"/>
                                    </svg>
                                    <span>Lamar · OCC (v{{ $versiDb }})</span>
                                </button>
                            </div>

                            {{-- Live Processing Telemetry Strip --}}
                            <div id="processing-panel" class="hidden rounded-[8px] border border-[#af50ff]/40 bg-[#e1bdff]/20 p-4" aria-live="polite">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="flex items-center gap-3">
                                        <span class="relative flex h-2.5 w-2.5">
                                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-[#af50ff] opacity-75"></span>
                                            <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-[#af50ff]"></span>
                                        </span>
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <span class="font-mono-tabular text-[11px] font-semibold uppercase tracking-[0.1em] text-[#090909]">EXECUTING</span>
                                                <span id="processing-method-badge" class="rounded-full bg-[#090909] px-2 py-0.5 font-mono-tabular text-[10px] font-medium text-[#f7f9fa]">2PL</span>
                                            </div>
                                            <p id="processing-desc" class="mt-0.5 text-[12px] text-[#474747]">
                                                Menunggu respons server...
                                            </p>
                                        </div>
                                    </div>

                                    <div class="rounded-[6px] border border-[#090909]/15 bg-white px-3 py-1 font-mono-tabular text-[14px] font-medium text-[#090909]">
                                        <span id="processing-timer">0.0</span><span class="ml-0.5 text-[11px] text-[#6b6b6b]">s</span>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                </div>
            </section>

        </div>
    </main>

    {{-- Signature dope.security Coordinate Footer --}}
    <footer class="border-t border-[#090909]/10 bg-[#f7f9fa] py-5">
        <div class="mx-auto flex max-w-[1200px] flex-wrap items-center justify-between gap-4 px-6 text-[13px] text-[#474747]">
            <div class="flex items-center gap-3">
                <span class="font-mono-tabular text-[#090909]">+</span>
                <span>Fly Direct</span>
                <span class="text-[#828384]">·</span>
                <span>BoundTech Concurrency Gateway</span>
            </div>
            <div class="flex items-center gap-2 font-mono-tabular text-[12px] text-[#6b6b6b]">
                <span>7.8332° S, 110.3831° E · WIB</span>
                <svg class="h-3.5 w-3.5 text-[#090909]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                </svg>
            </div>
        </div>
    </footer>

    <script>
        (function () {
            window.addEventListener('pageshow', function (event) {
                var navEntries = (window.performance && performance.getEntriesByType)
                    ? performance.getEntriesByType('navigation')
                    : [];
                if (event.persisted || (navEntries.length > 0 && navEntries[0].type === 'back_forward')) {
                    window.location.reload();
                }
            });

            var form = document.getElementById('lamaran-form');
            var namaInput = document.getElementById('nama-kandidat');
            var namaCounter = document.getElementById('nama-counter');
            var namaInlineError = document.getElementById('nama-inline-error');
            var btn2pl = document.getElementById('btn-2pl');
            var btnOcc = document.getElementById('btn-occ');
            var panel = document.getElementById('processing-panel');
            var methodBadge = document.getElementById('processing-method-badge');
            var descEl = document.getElementById('processing-desc');
            var timerEl = document.getElementById('processing-timer');

            var lastClickedBtn = btn2pl;
            var isSubmitting = false;
            var timerInterval = null;

            function updateCounter() {
                if (!namaInput || !namaCounter) return;
                var len = namaInput.value.length;
                namaCounter.textContent = len + ' / 100';
                namaCounter.style.color = len >= 90 ? '#af50ff' : '#828384';
            }

            function showInlineError(msg) {
                if (!namaInput || !namaInlineError) return;
                namaInput.classList.remove('border-[#090909]/25');
                namaInput.classList.add('border-[#af50ff]', 'ring-2', 'ring-[#af50ff]/20');
                namaInlineError.textContent = msg;
                namaInlineError.classList.remove('hidden');
                namaInput.focus();
            }

            if (namaInput) {
                updateCounter();
                namaInput.addEventListener('input', function () {
                    namaInput.classList.remove('border-[#af50ff]', 'ring-2', 'ring-[#af50ff]/20');
                    namaInput.classList.add('border-[#090909]/25');
                    if (namaInlineError) {
                        namaInlineError.classList.add('hidden');
                        namaInlineError.textContent = '';
                    }
                    updateCounter();
                });
            }

            [btn2pl, btnOcc].forEach(function (btn) {
                if (!btn) return;
                btn.addEventListener('click', function () {
                    lastClickedBtn = btn;
                });
            });

            if (form) {
                form.addEventListener('submit', function (event) {
                    if (isSubmitting) {
                        event.preventDefault();
                        return;
                    }

                    if (namaInput) {
                        var trimmed = namaInput.value.trim();
                        if (trimmed.length < 2) {
                            event.preventDefault();
                            showInlineError('Nama kandidat wajib diisi minimal 2 karakter.');
                            return;
                        }
                        if (trimmed.length > 100) {
                            event.preventDefault();
                            showInlineError('Nama kandidat maksimal 100 karakter.');
                            return;
                        }
                    }

                    isSubmitting = true;
                    var activeBtn = event.submitter || lastClickedBtn || btn2pl;
                    var targetAction = activeBtn ? activeBtn.getAttribute('formaction') : null;
                    if (targetAction) {
                        form.action = targetAction;
                    }

                    var methodCode = activeBtn ? (activeBtn.getAttribute('data-method') || '2PL') : '2PL';

                    if (btn2pl) btn2pl.disabled = true;
                    if (btnOcc) btnOcc.disabled = true;

                    if (panel && methodBadge && descEl && timerEl) {
                        methodBadge.textContent = methodCode === 'OCC' ? 'OCC' : '2PL';
                        descEl.textContent = methodCode === 'OCC'
                            ? 'Fase Read berjalan tanpa lock; memvalidasi versi di akhir...'
                            : 'Memasang Exclusive Lock (FOR UPDATE) pada baris lowongan...';

                        panel.classList.remove('hidden');
                        panel.classList.add('animate-fade-up');

                        var startTime = performance.now();
                        timerEl.textContent = '0.0';

                        timerInterval = window.setInterval(function () {
                            timerEl.textContent = ((performance.now() - startTime) / 1000).toFixed(1);
                        }, 50);
                    }
                });
            }

            window.addEventListener('beforeunload', function () {
                if (timerInterval) window.clearInterval(timerInterval);
            });
        })();
    </script>

@else
    {{-- =================================================================
         SERVER TERMINAL MONITOR (/flashsale?monitor=1)
         dope.security Light Editorial Aesthetic — Stamped Sections & Grid
    ================================================================== --}}
    <header class="sticky top-0 z-30 border-b border-[#090909]/10 bg-[#f7f9fa]/80 shadow-[0_1px_2px_0_rgba(16,24,40,0.05)] backdrop-blur-[10px]">
        <div class="mx-auto flex max-w-[1200px] flex-wrap items-center justify-between gap-4 px-6 py-4">
            {{-- Left: Brand + Stamped Terminal Identifier --}}
            <div class="flex items-center gap-3">
                <span class="inline-block h-2.5 w-2.5 rounded-full bg-[#af50ff]"></span>
                <span class="text-[16px] font-medium tracking-[-0.01em] text-[#090909]">boundtech.terminal</span>
                <span class="hidden rounded-full border border-[#090909]/15 bg-[#f0f0f0] px-3 py-0.5 font-mono-tabular text-[11px] font-medium uppercase tracking-[0.07em] text-[#474747] sm:inline-block">
                    REQ #{{ $idLowongan }} · CAP {{ $kuotaAwalInt }}
                </span>
            </div>

            {{-- Right: Flexbox Control Toolbar (6px & 8px control radii per dope.security spec) --}}
            <div class="flex flex-wrap items-center gap-2.5">
                {{-- Compact Outlined Control: Live / Pause Toggle --}}
                <button
                    type="button"
                    id="toggle-polling-btn"
                    title="Klik untuk menjeda atau melanjutkan pembaruan otomatis"
                    class="relative inline-flex h-9 items-center gap-2 overflow-hidden rounded-[6px] border border-[#090909] bg-[#090909]/[0.04] px-3.5 font-mono-tabular text-[11px] font-medium uppercase tracking-[0.07em] text-[#090909] transition-colors hover:bg-[#090909]/[0.08]"
                >
                    <span id="polling-dot" class="h-2 w-2 animate-pulse rounded-full bg-[#af50ff]"></span>
                    <span id="polling-label">LIVE · 2S</span>
                    <span id="last-sync-time" class="text-[#6b6b6b]">{{ now()->format('H:i:s') }}</span>
                    <span id="poll-progress-bar" class="poll-sweep-active absolute bottom-0 left-0 h-[2px] w-full bg-[#af50ff]"></span>
                </button>

                {{-- Compact Outlined Control: Applicant Portal --}}
                <a
                    href="{{ route('flashsale') }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex h-9 items-center gap-1.5 rounded-[6px] border border-[#090909] bg-white px-3.5 text-[12px] font-medium uppercase tracking-[0.07em] text-[#090909] transition-colors hover:bg-[#f0f0f0]"
                >
                    <span>Applicant Portal</span>
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <line x1="7" y1="17" x2="17" y2="7"/>
                        <polyline points="7 7 17 7 17 17"/>
                    </svg>
                </a>

                {{-- Filled Control Button (8px radius): Reset Skenario --}}
                <form
                    method="POST"
                    action="{{ route('flashsale.reset') }}"
                    onsubmit="return confirm('Reset skenario simulasi sekarang?\n\n• Kuota kembali ke {{ $kuotaAwalInt }} posisi\n• Versi baris lowongan kembali ke v1\n• Semua lamaran pada lowongan #{{ $idLowongan }} dihapus\n• Tabel transaction_logs dikosongkan');"
                >
                    @csrf
                    <button
                        type="submit"
                        class="inline-flex h-9 items-center gap-1.5 rounded-[8px] border border-[#090909] bg-[#090909] px-4 text-[12px] font-medium uppercase tracking-[0.07em] text-[#f7f9fa] transition-colors hover:bg-[#242424]"
                    >
                        Reset Skenario
                    </button>
                </form>
            </div>
        </div>
    </header>

    {{-- Live-Morphed Root Container --}}
    <main id="monitor-live-content" class="mx-auto w-full max-w-[1200px] flex-1 space-y-12 px-6 py-10 sm:py-12">

        @if($feedbackMessage !== null)
            <div class="animate-fade-up flex items-center gap-3 rounded-[8px] border border-[#af50ff] bg-[#e1bdff]/25 px-5 py-3.5 text-[13px] font-medium text-[#090909]" role="status">
                <span class="h-2 w-2 shrink-0 rounded-full bg-[#af50ff]"></span>
                <p>{{ $feedbackMessage }}</p>
            </div>
        @endif

        {{-- SECTION 01: Stamped Telemetry Overview (5-Column Grid) --}}
        <section aria-label="Telemetry Overview">
            <div class="mb-5 flex flex-wrap items-baseline justify-between gap-2">
                <h1 class="font-stamp text-[18px] text-[#090909] sm:text-[22px]">
                    TELEMETRY OVERVIEW
                </h1>
                <span class="font-mono-tabular text-[11px] uppercase tracking-[0.14em] text-[#6b6b6b]">
                    {{ $judulLowongan }}
                </span>
            </div>

            <div class="grid grid-cols-2 gap-4 md:grid-cols-3 lg:grid-cols-5">
                {{-- Card 1: Sisa Kuota --}}
                <article class="flex flex-col justify-between rounded-[19.2px] border border-[#090909]/12 bg-white p-6">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] font-medium uppercase tracking-[0.16em] text-[#6b6b6b]">SISA KUOTA</span>
                        <span class="rounded-full border border-[#090909]/20 bg-[#f7f9fa] px-2.5 py-0.5 font-mono-tabular text-[10px] font-medium text-[#090909]">
                            {{ $isOpen ? 'OPEN' : 'FULL' }}
                        </span>
                    </div>
                    <div class="mt-4 flex items-baseline gap-1.5 font-mono-tabular">
                        <span class="text-[36px] font-light leading-none tracking-[-0.03em] text-[#090909]">{{ $sisaInt }}</span>
                        <span class="text-[14px] text-[#828384]">/{{ $kuotaAwalInt }}</span>
                    </div>
                    <div class="mt-4 h-[2px] w-full overflow-hidden bg-[#f0f0f0]">
                        <div class="h-full bg-[#090909] transition-all duration-300" style="width: {{ $persenSisa }}%"></div>
                    </div>
                </article>

                {{-- Card 2: Pelamar Masuk --}}
                <article class="flex flex-col justify-between rounded-[19.2px] border border-[#090909]/12 bg-white p-6">
                    <span class="text-[10px] font-medium uppercase tracking-[0.16em] text-[#6b6b6b]">PELAMAR MASUK</span>
                    <div class="mt-4 flex items-baseline gap-2 font-mono-tabular">
                        <span class="text-[36px] font-light leading-none tracking-[-0.03em] text-[#090909]">{{ $jumlahPelamarInt }}</span>
                        <span class="text-[13px] text-[#828384]">rows</span>
                    </div>
                    <p class="mt-4 text-[12px] text-[#6b6b6b]">Tabel <code class="font-mono-tabular text-[#090909]">lamaran</code></p>
                </article>

                {{-- Card 3: Kuota Terpakai --}}
                <article class="flex flex-col justify-between rounded-[19.2px] border border-[#090909]/12 bg-white p-6">
                    <span class="text-[10px] font-medium uppercase tracking-[0.16em] text-[#6b6b6b]">KUOTA TERPAKAI</span>
                    <div class="mt-4 flex items-baseline gap-2 font-mono-tabular">
                        <span class="text-[36px] font-light leading-none tracking-[-0.03em] text-[#090909]">{{ $kuotaTerpakaiInt }}</span>
                        <span class="text-[13px] text-[#828384]">seats</span>
                    </div>
                    <p class="mt-4 text-[12px] text-[#6b6b6b]">{{ $kuotaAwalInt }} awal − {{ $sisaInt }} sisa</p>
                </article>

                {{-- Card 4: Konsistensi Data --}}
                <article class="flex flex-col justify-between rounded-[19.2px] border {{ $selisihInt === 0 ? 'border-[#090909]/12 bg-white' : 'border-[#090909] bg-[#f0f0f0]' }} p-6">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] font-medium uppercase tracking-[0.16em] text-[#6b6b6b]">KONSISTENSI</span>
                        <span class="rounded-full {{ $selisihInt === 0 ? 'border border-[#090909]/20 bg-[#f7f9fa] text-[#090909]' : 'bg-[#090909] text-white' }} px-2.5 py-0.5 font-mono-tabular text-[10px] font-medium">
                            {{ $selisihInt === 0 ? 'SYNCED' : 'LOST UPDATE' }}
                        </span>
                    </div>
                    <div class="mt-4 flex items-baseline gap-2 font-mono-tabular">
                        <span class="text-[36px] font-light leading-none tracking-[-0.03em] text-[#090909]">{{ $selisihInt }}</span>
                        <span class="text-[13px] text-[#828384]">delta</span>
                    </div>
                    <p class="mt-4 text-[12px] text-[#6b6b6b]">
                        {{ $selisihInt === 0 ? 'Pelamar = Terpakai' : 'Anomali pembaruan!' }}
                    </p>
                </article>

                {{-- Card 5: The Single Rationed Signal Violet Card (dope.security rule: max 1 violet card per view) --}}
                <article class="violet-bloom-surface col-span-2 flex flex-col justify-between rounded-[19.2px] p-6 text-white md:col-span-1">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[10px] font-medium uppercase tracking-[0.16em] text-white/85">OCC ROW VERSION</span>
                        <span class="rounded-full bg-white/20 px-2.5 py-0.5 font-mono-tabular text-[10px] font-medium text-white">
                            ACTIVE
                        </span>
                    </div>
                    <div class="mt-4 font-mono-tabular">
                        <span class="text-[36px] font-normal leading-none tracking-[-0.03em] text-white">v{{ $versiDb }}</span>
                    </div>
                    <p class="mt-4 text-[12px] text-white/85">Baris <code class="font-mono-tabular text-white">lowongan #{{ $idLowongan }}</code></p>
                </article>
            </div>
        </section>

        {{-- SECTION 02: Stamped Transaction Stream --}}
        <section aria-label="Log Urutan Transaksi Masuk Server">
            <div class="mb-5 flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h2 class="font-stamp text-[18px] text-[#090909] sm:text-[22px]">
                        TRANSACTION STREAM
                    </h2>
                    <p class="mt-1 text-[13px] text-[#6b6b6b]">
                        Urutan eksekusi masuk server dari <code class="font-mono-tabular text-[#090909]">transaction_logs</code> dalam presisi milidetik (<code class="font-mono-tabular text-[#090909]">H:i:s.v</code>).
                    </p>
                </div>

                {{-- Filter Pills (State Preserved Across Live Polls) --}}
                <div class="flex flex-wrap items-center gap-2 font-mono-tabular text-[11px]">
                    <button type="button" data-log-filter="all" class="log-filter-btn rounded-full border border-[#090909] bg-[#090909] px-3.5 py-1.5 font-medium text-[#f7f9fa] transition-colors">
                        ALL ({{ $totalLogs }})
                    </button>
                    <button type="button" data-log-filter="committed" class="log-filter-btn rounded-full border border-[#090909]/20 bg-white px-3.5 py-1.5 font-medium text-[#474747] transition-colors hover:border-[#090909] hover:text-[#090909]">
                        COMMITTED ({{ $committedLogs }})
                    </button>
                    <button type="button" data-log-filter="rolled_back" class="log-filter-btn rounded-full border border-[#090909]/20 bg-white px-3.5 py-1.5 font-medium text-[#474747] transition-colors hover:border-[#090909] hover:text-[#090909]">
                        ROLLED BACK ({{ $rolledBackLogs }})
                    </button>
                    <button type="button" data-log-filter="waiting" class="log-filter-btn rounded-full border border-[#090909]/20 bg-white px-3.5 py-1.5 font-medium text-[#474747] transition-colors hover:border-[#090909] hover:text-[#090909]">
                        WAITING ({{ $waitingLogs }})
                    </button>
                </div>
            </div>

            <div class="overflow-hidden rounded-[19.2px] border border-[#090909]/12 bg-white">
                @if($logList->isEmpty())
                    <div class="px-6 py-14 text-center">
                        <p class="font-editorial text-[26px] text-[#090909]">No transactions recorded yet.</p>
                        <p class="mx-auto mt-2 max-w-md text-[14px] text-[#6b6b6b]">
                            Kirimkan lamaran dari Applicant Portal menggunakan Strict 2PL atau OCC untuk mengamati urutan eksekusi dan deteksi konflik secara real-time.
                        </p>
                    </div>
                @else
                    <div class="overflow-x-auto">
                        <table class="min-w-full divide-y divide-[#090909]/10 text-left text-[13px]">
                            <thead class="bg-[#f0f0f0]/70 font-mono-tabular text-[10px] font-medium uppercase tracking-[0.14em] text-[#6b6b6b]">
                                <tr>
                                    <th class="px-5 py-3.5">SEQ</th>
                                    <th class="px-5 py-3.5">KANDIDAT</th>
                                    <th class="px-5 py-3.5">METODE</th>
                                    <th class="px-5 py-3.5">WAKTU MULAI</th>
                                    <th class="px-5 py-3.5">VALIDASI</th>
                                    <th class="px-5 py-3.5">SELESAI & LATENCY</th>
                                    <th class="px-5 py-3.5">STATUS AKHIR</th>
                                    <th class="px-5 py-3.5">KETERANGAN</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#090909]/10 bg-white">
                                @foreach($logList as $log)
                                    @php
                                        $logId = data_get($log, 'id', $loop->iteration);
                                        $logNama = data_get($log, 'nama_pelamar', data_get($log, 'nama_kandidat', data_get($log, 'nama', data_get($log, 'kandidat', '—'))));
                                        $logMethod = $normalizeMethod(data_get($log, 'mode', data_get($log, 'metode', data_get($log, 'method', ''))));
                                        $rawMulai = data_get($log, 'waktu_mulai');
                                        $rawValidasi = data_get($log, 'waktu_validasi');
                                        $rawSelesai = data_get($log, 'waktu_selesai');
                                        $durMs = $calcDurationMs($rawMulai, $rawSelesai);

                                        $rawStatus = (string) data_get($log, 'status', '—');
                                        $statusCat = $classifyStatus($rawStatus);
                                        $logKet = data_get($log, 'keterangan', data_get($log, 'catatan', data_get($log, 'pesan', data_get($log, 'message', '—'))));
                                    @endphp
                                    <tr data-log-status="{{ $statusCat }}" class="transition-colors {{ $statusCat === 'rolled_back' ? 'bg-[#f0f0f0]/40 hover:bg-[#f0f0f0]/80' : 'hover:bg-[#f7f9fa]' }}">
                                        <td class="whitespace-nowrap px-5 py-3.5 font-mono-tabular font-medium text-[#090909]">#{{ $logId }}</td>
                                        <td class="whitespace-nowrap px-5 py-3.5 font-medium text-[#090909]">{{ $logNama }}</td>
                                        <td class="whitespace-nowrap px-5 py-3.5">
                                            @if($logMethod === '2PL')
                                                <span class="inline-flex rounded-full border border-[#af50ff]/40 bg-[#e1bdff]/30 px-2.5 py-0.5 font-mono-tabular text-[11px] font-medium text-[#090909]">2PL</span>
                                            @elseif($logMethod === 'OCC')
                                                <span class="inline-flex rounded-full border border-[#090909]/25 bg-[#f7f9fa] px-2.5 py-0.5 font-mono-tabular text-[11px] font-medium text-[#090909]">OCC</span>
                                            @else
                                                <span class="inline-flex rounded-full bg-[#f0f0f0] px-2.5 py-0.5 font-mono-tabular text-[11px] text-[#474747]">{{ $logMethod }}</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-5 py-3.5 font-mono-tabular text-[#474747]">{{ $formatMs($rawMulai) }}</td>
                                        <td class="whitespace-nowrap px-5 py-3.5 font-mono-tabular text-[#474747]">{{ $formatMs($rawValidasi) }}</td>
                                        <td class="whitespace-nowrap px-5 py-3.5 font-mono-tabular text-[#474747]">
                                            {{ $formatMs($rawSelesai) }}
                                            @if($durMs !== null)
                                                <span class="ml-1.5 rounded-[6px] border border-[#090909]/15 bg-[#f7f9fa] px-1.5 py-0.5 text-[10px] font-medium text-[#090909]">{{ $durMs }}ms</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-5 py-3.5">
                                            @if($statusCat === 'committed')
                                                <span class="inline-flex items-center rounded-full bg-[#090909] px-3 py-0.5 font-mono-tabular text-[10px] font-medium uppercase tracking-[0.08em] text-[#f7f9fa]">
                                                    {{ $rawStatus }}
                                                </span>
                                            @elseif($statusCat === 'rolled_back')
                                                <span class="inline-flex items-center rounded-full border border-[#090909]/30 bg-white px-3 py-0.5 font-mono-tabular text-[10px] font-medium uppercase tracking-[0.08em] text-[#474747]">
                                                    {{ $rawStatus }}
                                                </span>
                                            @elseif($statusCat === 'waiting')
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-[#af50ff] px-3 py-0.5 font-mono-tabular text-[10px] font-medium uppercase tracking-[0.08em] text-white">
                                                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-white"></span>
                                                    {{ $rawStatus }}
                                                </span>
                                            @else
                                                <span class="inline-flex items-center rounded-full bg-[#f0f0f0] px-3 py-0.5 font-mono-tabular text-[10px] text-[#474747]">
                                                    {{ $rawStatus }}
                                                </span>
                                            @endif
                                        </td>
                                        <td class="max-w-sm px-5 py-3.5 leading-[1.45] text-[#474747]">{{ $logKet ?: '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </section>

        {{-- SECTION 03: Asymmetric 12-Col Diagnostics Grid (5 Cols InnoDB Locks + 7 Cols Committed Candidates) --}}
        <section class="grid grid-cols-1 items-start gap-6 lg:grid-cols-12" aria-label="Diagnostics and Committed Applicants">

            {{-- Left (5 Cols): InnoDB Active Row Locks --}}
            <div class="overflow-hidden rounded-[19.2px] border border-[#090909]/12 bg-white lg:col-span-5">
                <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[#090909]/10 px-6 py-5">
                    <div>
                        <h3 class="font-stamp text-[14px] text-[#090909]">INNODB ROW LOCKS</h3>
                        <p class="mt-1 text-[12px] text-[#6b6b6b]">
                            <code class="font-mono-tabular text-[#090909]">performance_schema.data_locks</code> (2PL)
                        </p>
                    </div>
                    <div class="flex items-center gap-1.5 font-mono-tabular text-[10px]">
                        <span class="rounded-full border border-[#090909]/20 bg-[#f7f9fa] px-2.5 py-0.5 font-medium text-[#090909]">
                            GRANTED: {{ $grantedLocks }}
                        </span>
                        <span class="rounded-full {{ $waitingLocks > 0 ? 'bg-[#af50ff] text-white' : 'border border-[#090909]/15 bg-white text-[#6b6b6b]' }} px-2.5 py-0.5 font-medium">
                            WAITING: {{ $waitingLocks }}
                        </span>
                    </div>
                </div>

                @if(!empty($lockError))
                    <div class="m-6 rounded-[8px] border border-[#090909]/25 bg-[#f0f0f0] p-4 text-[13px] text-[#474747]" role="alert">
                        <p class="font-medium text-[#090909]">Akses performance_schema.data_locks Terbatas</p>
                        <p class="mt-1 leading-[1.5]">
                            User database belum memiliki izin baca ke <code class="font-mono-tabular text-[#090909]">performance_schema</code> atau fitur sedang nonaktif.
                        </p>
                        @if(is_string($lockError))
                            <pre class="mt-2.5 overflow-x-auto rounded-[6px] bg-white p-2.5 font-mono-tabular text-[11px] text-[#090909]">{{ $lockError }}</pre>
                        @endif
                    </div>
                @elseif($lockList->isEmpty())
                    <div class="px-6 py-12 text-center">
                        <p class="font-mono-tabular text-[12px] font-medium uppercase tracking-[0.1em] text-[#090909]">NO ACTIVE LOCKS</p>
                        <p class="mx-auto mt-2 max-w-xs text-[13px] leading-[1.5] text-[#6b6b6b]">
                            Kunci baris hanya muncul aktif selama jeda pemrosesan Strict 2PL. Pada OCC panel ini selalu kosong.
                        </p>
                    </div>
                @else
                    <div class="max-h-80 overflow-auto">
                        <table class="min-w-full divide-y divide-[#090909]/10 text-left text-[12px]">
                            <thead class="sticky top-0 bg-[#f0f0f0] font-mono-tabular text-[10px] font-medium uppercase tracking-[0.12em] text-[#6b6b6b]">
                                <tr>
                                    <th class="px-5 py-3">TIPE</th>
                                    <th class="px-4 py-3">MODE</th>
                                    <th class="px-4 py-3">STATUS</th>
                                    <th class="px-5 py-3">DATA</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#090909]/10">
                                @foreach($lockList as $lock)
                                    @php
                                        $lockType = data_get($lock, 'tipe_kunci', data_get($lock, 'LOCK_TYPE', data_get($lock, 'lock_type', '—')));
                                        $lockMode = data_get($lock, 'mode_kunci', data_get($lock, 'LOCK_MODE', data_get($lock, 'lock_mode', '—')));
                                        $lockStatus = strtoupper((string) data_get($lock, 'status_kunci', data_get($lock, 'LOCK_STATUS', data_get($lock, 'lock_status', 'UNKNOWN'))));
                                        $lockData = data_get($lock, 'data_kunci', data_get($lock, 'LOCK_DATA', data_get($lock, 'lock_data', '—')));
                                    @endphp
                                    <tr class="hover:bg-[#f7f9fa]">
                                        <td class="px-5 py-3 font-mono-tabular font-medium text-[#090909]">{{ $lockType }}</td>
                                        <td class="px-4 py-3">
                                            <span class="rounded-[6px] border border-[#090909]/15 bg-[#f7f9fa] px-2 py-0.5 font-mono-tabular text-[10px] text-[#090909]">{{ $lockMode }}</span>
                                        </td>
                                        <td class="px-4 py-3">
                                            @if($lockStatus === 'GRANTED')
                                                <span class="rounded-full bg-[#090909] px-2.5 py-0.5 font-mono-tabular text-[10px] font-medium text-[#f7f9fa]">GRANTED</span>
                                            @elseif($lockStatus === 'WAITING')
                                                <span class="inline-flex items-center gap-1 rounded-full bg-[#af50ff] px-2.5 py-0.5 font-mono-tabular text-[10px] font-medium text-white">
                                                    <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-white"></span>
                                                    WAITING
                                                </span>
                                            @else
                                                <span class="rounded-full bg-[#f0f0f0] px-2.5 py-0.5 font-mono-tabular text-[10px] text-[#474747]">{{ $lockStatus }}</span>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3 font-mono-tabular text-[#474747]">{{ $lockData ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Right (7 Cols): Committed Candidates --}}
            <div class="overflow-hidden rounded-[19.2px] border border-[#090909]/12 bg-white lg:col-span-7">
                <div class="flex items-center justify-between gap-3 border-b border-[#090909]/10 px-6 py-5">
                    <div>
                        <h3 class="font-stamp text-[14px] text-[#090909]">COMMITTED CANDIDATES</h3>
                        <p class="mt-1 text-[12px] text-[#6b6b6b]">
                            Tersimpan permanen di tabel <code class="font-mono-tabular text-[#090909]">lamaran</code>
                        </p>
                    </div>
                    <span class="rounded-full border border-[#090909] bg-[#090909] px-3 py-1 font-mono-tabular text-[11px] font-medium text-[#f7f9fa]">
                        {{ $pelamarList->count() }} / {{ $kuotaAwalInt }}
                    </span>
                </div>

                @if($pelamarList->isEmpty())
                    <div class="px-6 py-12 text-center">
                        <p class="font-mono-tabular text-[12px] font-medium uppercase tracking-[0.1em] text-[#090909]">EMPTY MANIFEST</p>
                        <p class="mx-auto mt-2 max-w-sm text-[13px] leading-[1.5] text-[#6b6b6b]">
                            Kandidat yang berhasil lolos transaksi (Committed) pada Lowongan #{{ $idLowongan }} akan ditampilkan di sini.
                        </p>
                    </div>
                @else
                    <div class="max-h-80 overflow-auto">
                        <table class="min-w-full divide-y divide-[#090909]/10 text-left text-[13px]">
                            <thead class="sticky top-0 bg-[#f0f0f0] font-mono-tabular text-[10px] font-medium uppercase tracking-[0.12em] text-[#6b6b6b]">
                                <tr>
                                    <th class="w-12 px-5 py-3">NO</th>
                                    <th class="px-4 py-3">ID KANDIDAT</th>
                                    <th class="px-4 py-3">NAMA KANDIDAT</th>
                                    <th class="px-5 py-3">STATUS</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#090909]/10">
                                @foreach($pelamarList as $kandidat)
                                    @php
                                        $kandidatId = data_get($kandidat, 'id_kandidat', data_get($kandidat, 'id_pelamar', data_get($kandidat, 'id', '—')));
                                        $kandidatNama = data_get($kandidat, 'nama', data_get($kandidat, 'nama_kandidat', data_get($kandidat, 'nama_pelamar', '—')));
                                        $kandidatStatus = data_get($kandidat, 'status_lamaran', data_get($kandidat, 'status', 'baru'));
                                    @endphp
                                    <tr class="hover:bg-[#f7f9fa]">
                                        <td class="px-5 py-3 font-mono-tabular text-[#828384]">{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</td>
                                        <td class="px-4 py-3 font-mono-tabular text-[#474747]">#{{ $kandidatId }}</td>
                                        <td class="px-4 py-3">
                                            <div class="flex items-center gap-3">
                                                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full border border-[#090909]/15 bg-[#f7f9fa] font-mono-tabular text-[11px] font-medium text-[#090909]">
                                                    {{ mb_strtoupper(mb_substr((string) $kandidatNama, 0, 1)) }}
                                                </span>
                                                <span class="font-medium text-[#090909]">{{ $kandidatNama }}</span>
                                            </div>
                                        </td>
                                        <td class="px-5 py-3">
                                            <span class="inline-flex rounded-full border border-[#090909]/20 bg-[#f7f9fa] px-2.5 py-0.5 font-mono-tabular text-[10px] font-medium uppercase tracking-[0.08em] text-[#090909]">
                                                {{ $kandidatStatus }}
                                            </span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

        </section>
    </main>

    {{-- Signature dope.security Coordinate Footer --}}
    <footer class="border-t border-[#090909]/10 bg-[#f7f9fa] py-5">
        <div class="mx-auto flex max-w-[1200px] flex-wrap items-center justify-between gap-4 px-6 text-[13px] text-[#474747]">
            <div class="flex items-center gap-3">
                <span class="font-mono-tabular text-[#090909]">+</span>
                <span>Terminal Telemetry</span>
                <span class="text-[#828384]">·</span>
                <span>InnoDB & OCC Observability</span>
            </div>
            <div class="flex items-center gap-2 font-mono-tabular text-[12px] text-[#6b6b6b]">
                <span>7.8332° S, 110.3831° E · WIB</span>
                <svg class="h-3.5 w-3.5 text-[#090909]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8">
                    <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
                </svg>
            </div>
        </div>
    </footer>

    <script>
        (function () {
            var isPaused = false;
            var isFetching = false;
            var activeFilter = 'all';

            var toggleBtn = document.getElementById('toggle-polling-btn');
            var dotEl = document.getElementById('polling-dot');
            var labelEl = document.getElementById('polling-label');
            var syncTimeEl = document.getElementById('last-sync-time');
            var progressEl = document.getElementById('poll-progress-bar');

            function formatClock(date) {
                return [
                    String(date.getHours()).padStart(2, '0'),
                    String(date.getMinutes()).padStart(2, '0'),
                    String(date.getSeconds()).padStart(2, '0')
                ].join(':');
            }

            function restartProgressAnimation() {
                if (!progressEl || isPaused) return;
                progressEl.classList.remove('poll-sweep-active');
                void progressEl.offsetWidth;
                progressEl.classList.add('poll-sweep-active');
            }

            function applyLogFilter(filterValue) {
                activeFilter = filterValue || 'all';
                var root = document.getElementById('monitor-live-content');
                if (!root) return;

                var buttons = root.querySelectorAll('.log-filter-btn');
                buttons.forEach(function (btn) {
                    var isMatch = btn.getAttribute('data-log-filter') === activeFilter;
                    if (isMatch) {
                        btn.className = 'log-filter-btn rounded-full border border-[#090909] bg-[#090909] px-3.5 py-1.5 font-medium text-[#f7f9fa] transition-colors';
                    } else {
                        btn.className = 'log-filter-btn rounded-full border border-[#090909]/20 bg-white px-3.5 py-1.5 font-medium text-[#474747] transition-colors hover:border-[#090909] hover:text-[#090909]';
                    }
                });

                var rows = root.querySelectorAll('tr[data-log-status]');
                rows.forEach(function (row) {
                    var rowStatus = row.getAttribute('data-log-status');
                    row.style.display = (activeFilter === 'all' || rowStatus === activeFilter) ? '' : 'none';
                });
            }

            document.addEventListener('click', function (event) {
                var btn = event.target.closest('.log-filter-btn');
                if (btn) {
                    applyLogFilter(btn.getAttribute('data-log-filter'));
                }
            });

            if (toggleBtn) {
                toggleBtn.addEventListener('click', function () {
                    isPaused = !isPaused;
                    if (isPaused) {
                        if (dotEl) dotEl.className = 'h-2 w-2 rounded-full bg-[#828384]';
                        if (labelEl) labelEl.textContent = 'PAUSED';
                        if (progressEl) progressEl.classList.remove('poll-sweep-active');
                    } else {
                        if (dotEl) dotEl.className = 'h-2 w-2 animate-pulse rounded-full bg-[#af50ff]';
                        if (labelEl) labelEl.textContent = 'LIVE · 2S';
                        restartProgressAnimation();
                        pollServerState();
                    }
                });
            }

            async function pollServerState() {
                if (isPaused || isFetching || document.hidden) return;
                isFetching = true;

                try {
                    var response = await fetch(window.location.href, {
                        headers: { 'X-Requested-With': 'XMLHttpRequest' },
                        cache: 'no-store'
                    });

                    if (response.ok) {
                        var html = await response.text();
                        var doc = new DOMParser().parseFromString(html, 'text/html');
                        var nextRoot = doc.getElementById('monitor-live-content');
                        var currentRoot = document.getElementById('monitor-live-content');

                        if (nextRoot && currentRoot) {
                            var prevScrolls = Array.from(currentRoot.querySelectorAll('.overflow-auto, .overflow-x-auto'))
                                .map(function (el) { return { top: el.scrollTop, left: el.scrollLeft }; });

                            currentRoot.innerHTML = nextRoot.innerHTML;
                            applyLogFilter(activeFilter);

                            var nextScrolls = currentRoot.querySelectorAll('.overflow-auto, .overflow-x-auto');
                            prevScrolls.forEach(function (pos, idx) {
                                if (nextScrolls[idx]) {
                                    nextScrolls[idx].scrollTop = pos.top;
                                    nextScrolls[idx].scrollLeft = pos.left;
                                }
                            });
                        }

                        if (syncTimeEl) {
                            syncTimeEl.textContent = formatClock(new Date());
                        }
                    }
                } catch (e) {
                    // Lewati jika terjadi gangguan jaringan sesaat
                } finally {
                    isFetching = false;
                    restartProgressAnimation();
                }
            }

            window.setInterval(pollServerState, 2000);
        })();
    </script>
@endif

</body>
</html>
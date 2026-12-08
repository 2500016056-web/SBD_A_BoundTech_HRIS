@php
    $isServerView = !empty($monitor);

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
    <title>{{ $isServerView ? 'BoundTech Console — Server Observability' : 'BoundTech Careers — ' . $judulLowongan }}</title>

    @if($isServerView)
        <noscript><meta http-equiv="refresh" content="2"></noscript>
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        :root {
            --color-whiteout: #ffffff;
            --color-haze: #f5f5f5;
            --color-ink: #1b1b1b;
            --color-black-void: #000000;
            --color-twilight-blue: #426188;
            --color-signal-blue: #2b7fff;

            --font-control: 'Inter', ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            --font-mono: 'JetBrains Mono', ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
        }

        body {
            font-family: var(--font-control);
            font-weight: 400;
            font-size: 16px;
            line-height: 1.5;
            background-color: #f5f5f5;
            color: #1b1b1b;
            -webkit-font-smoothing: antialiased;
            -moz-osx-font-smoothing: grayscale;
        }

        .font-control-medium {
            font-family: var(--font-control);
            font-weight: 500;
        }

        .font-mono-tabular {
            font-family: var(--font-mono);
            font-variant-numeric: tabular-nums;
        }

        @keyframes airFadeIn {
            from { opacity: 0; transform: translateY(4px); }
            to { opacity: 1; transform: translateY(0); }
        }
        .air-enter {
            animation: airFadeIn 0.22s cubic-bezier(0.22, 1, 0.36, 1) both;
        }

        @keyframes pollSweep {
            0% { transform: scaleX(0); }
            100% { transform: scaleX(1); }
        }
        .poll-sweep-active {
            transform-origin: left center;
            animation: pollSweep 2s linear infinite;
        }
    </style>
</head>
<body class="min-h-screen bg-[#f5f5f5] text-[#1b1b1b] selection:bg-[#2b7fff] selection:text-white">

@if(!$isServerView)
    {{-- =================================================================
         APPLICANT PORTAL (/ & /flashsale)
         Light Mode — Clean Whiteout & Haze Bento Grid + Simple Header
    ================================================================== --}}
    <div class="flex min-h-screen flex-col">
        <header class="sticky top-0 z-30 h-[68px] border-b border-black/10 bg-[#ffffff]/90 backdrop-blur-md">
            <div class="mx-auto flex h-full max-w-[1150px] items-center justify-between gap-4 px-6">
                <a href="{{ route('flashsale') }}" class="flex items-center gap-2.5 text-[#1b1b1b] transition-opacity hover:opacity-80">
                    <span class="flex h-7 w-7 items-center justify-center rounded-[8px] border border-[#1b1b1b] bg-[#1b1b1b] text-[13px] font-medium text-[#ffffff]">B</span>
                    <span class="font-control-medium text-[16px] tracking-[-0.01em]">BoundTech Careers</span>
                </a>

                <div class="flex items-center gap-2.5">
                    <span class="inline-flex items-center gap-2 rounded-full border border-black/10 bg-[#f5f5f5] px-3.5 py-1 text-[12px] font-medium text-[#1b1b1b]">
                        <span class="h-1.5 w-1.5 rounded-full {{ $isOpen ? 'bg-[#2b7fff]' : 'bg-[#1b1b1b]/35' }}"></span>
                        <span>{{ $isOpen ? 'Pendaftaran Dibuka' : 'Kuota Penuh' }}</span>
                    </span>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-[1150px] flex-1 px-6 py-8 sm:py-10">
            {{-- Simple & Clean Job Header --}}
            <section class="mb-8 flex flex-col justify-between gap-4 border-b border-black/10 pb-8 sm:flex-row sm:items-end">
                <div>
                    <div class="mb-2 flex items-center gap-2 text-[12px] font-medium uppercase tracking-[0.04em] text-[#2b7fff]">
                        <span>Rekrutmen Terbuka</span>
                        <span class="text-[#1b1b1b]/25">·</span>
                        <span class="text-[#1b1b1b]/60">Posisi #{{ $idLowongan }}</span>
                    </div>

                    <h1 class="text-[32px] font-medium leading-[1.12] tracking-[-0.02em] text-[#1b1b1b] sm:text-[42px]">
                        {{ $judulLowongan }}
                    </h1>

                    <p class="mt-2.5 max-w-xl text-[15px] text-[#1b1b1b]/65">
                        Lengkapi data diri Anda pada formulir pendaftaran untuk mengajukan lamaran pada kuota yang tersedia.
                    </p>
                </div>

                <div class="shrink-0 text-left sm:text-right">
                    <span class="block text-[12px] font-medium text-[#1b1b1b]/55">Kapasitas Penerimaan</span>
                    <span class="font-mono-tabular text-[18px] font-semibold text-[#1b1b1b]">{{ $kuotaAwalInt }} Kandidat</span>
                </div>
            </section>

            {{-- Main Bento Grid: 7 Cols Overview Cards + 5 Cols Application Form --}}
            <div class="grid grid-cols-1 items-stretch gap-6 lg:grid-cols-12">

                {{-- Left Column (7 Cols): 2-Row Bento Grid --}}
                <div class="flex flex-col gap-4 lg:col-span-7">

                    {{-- Bento Row 1: 3-Column Metrics Grid --}}
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <article class="flex flex-col justify-between rounded-[12px] border border-black/10 bg-[#ffffff] p-5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[13px] font-medium text-[#1b1b1b]/65">Sisa Kuota</span>
                                <span class="text-[12px] font-medium text-[#2b7fff]">{{ $isOpen ? 'Tersedia' : 'Habis' }}</span>
                            </div>

                            <div class="my-4 flex items-baseline gap-1.5 font-mono-tabular">
                                <span class="text-[36px] font-semibold leading-none tracking-[-0.03em] text-[#1b1b1b]">{{ $sisaInt }}</span>
                                <span class="text-[15px] font-medium text-[#1b1b1b]/45">/ {{ $kuotaAwalInt }}</span>
                            </div>

                            <div class="h-1.5 w-full overflow-hidden rounded-[4px] bg-[#f5f5f5]" role="progressbar" aria-valuenow="{{ $sisaInt }}" aria-valuemin="0" aria-valuemax="{{ $kuotaAwalInt }}">
                                <div class="h-full bg-[#1b1b1b] transition-all duration-500" style="width: {{ $persenSisa }}%"></div>
                            </div>
                        </article>

                        <article class="flex flex-col justify-between rounded-[12px] border border-black/10 bg-[#ffffff] p-5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[13px] font-medium text-[#1b1b1b]/65">Ketersediaan</span>
                                <span class="text-[12px] font-medium text-[#1b1b1b]/55">Persentase</span>
                            </div>

                            <div class="my-4 font-mono-tabular">
                                <span class="text-[36px] font-semibold leading-none tracking-[-0.03em] text-[#1b1b1b]">{{ $persenSisa }}%</span>
                            </div>

                            <p class="text-[12px] font-medium text-[#1b1b1b]/60">
                                {{ $kuotaTerpakaiInt }} terisi · {{ $sisaInt }} tersisa
                            </p>
                        </article>

                        <article class="flex flex-col justify-between rounded-[12px] border border-black/10 bg-[#ffffff] p-5">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[13px] font-medium text-[#1b1b1b]/65">Sesi Kuota</span>
                                <span class="text-[12px] font-medium text-[#2b7fff]">Aktif</span>
                            </div>

                            <div class="my-4 font-mono-tabular">
                                <span class="text-[36px] font-semibold leading-none tracking-[-0.03em] text-[#1b1b1b]">v{{ $versiDb }}</span>
                            </div>

                            <p class="text-[12px] font-medium text-[#1b1b1b]/60">
                                Pembaruan data otomatis
                            </p>
                        </article>
                    </div>

                    {{-- Bento Row 2: 12-Col Inner Grid (7 Cols Seat Matrix + 5 Cols Guide Card) --}}
                    <div class="grid flex-1 grid-cols-1 gap-4 md:grid-cols-12">
                        <article class="flex flex-col justify-between rounded-[12px] border border-black/10 bg-[#ffffff] p-5 md:col-span-7">
                            <div>
                                <div class="flex items-center justify-between gap-2">
                                    <h2 class="text-[15px] font-medium text-[#1b1b1b]">Peta Slot Kursi</h2>
                                    <span class="font-mono-tabular text-[12px] font-medium text-[#2b7fff]">{{ $sisaInt }} / {{ $kuotaAwalInt }}</span>
                                </div>
                                <p class="mt-1 text-[13px] text-[#1b1b1b]/60">
                                    Gambaran langsung slot posisi yang masih terbuka dan yang sudah terisi.
                                </p>

                                <div class="mt-5 grid grid-cols-10 gap-2" aria-hidden="true">
                                    @for($i = 1; $i <= $kuotaAwalInt; $i++)
                                        <div
                                            class="flex h-7 items-center justify-center rounded-[4px] font-mono-tabular text-[10px] font-medium transition-colors {{ $i <= $sisaInt ? 'border border-black/15 bg-[#f5f5f5] text-[#1b1b1b]' : 'bg-[#1b1b1b] text-[#ffffff]' }}"
                                            title="Slot {{ $i }} ({{ $i <= $sisaInt ? 'Tersedia' : 'Terisi' }})"
                                        >
                                            {{ $i }}
                                        </div>
                                    @endfor
                                </div>
                            </div>

                            <div class="mt-5 flex items-center gap-5 border-t border-black/10 pt-3.5 text-[12px] font-medium text-[#1b1b1b]/65">
                                <span class="inline-flex items-center gap-2">
                                    <span class="h-3 w-3 rounded-[4px] border border-black/15 bg-[#f5f5f5]"></span>
                                    Tersedia ({{ $sisaInt }})
                                </span>
                                <span class="inline-flex items-center gap-2">
                                    <span class="h-3 w-3 rounded-[4px] bg-[#1b1b1b]"></span>
                                    Terisi ({{ $kuotaTerpakaiInt }})
                                </span>
                            </div>
                        </article>

                        <article class="flex flex-col justify-between rounded-[12px] border border-black/10 bg-[#ffffff] p-5 md:col-span-5">
                            <div>
                                <h2 class="text-[15px] font-medium text-[#1b1b1b]">Ketentuan Pengajuan</h2>
                                <p class="mt-1 text-[13px] text-[#1b1b1b]/60">
                                    Pastikan data yang dikirim sesuai identitas resmi Anda.
                                </p>
                            </div>

                            <div class="mt-5 divide-y divide-black/10 border-t border-black/10 text-[13px]">
                                <div class="py-3">
                                    <span class="font-medium text-[#1b1b1b]">1. Satu Kali Pendaftaran</span>
                                    <p class="mt-0.5 text-[12px] leading-[1.45] text-[#1b1b1b]/65">
                                        Setiap nama kandidat hanya dapat tercatat satu kali pada lowongan ini.
                                    </p>
                                </div>

                                <div class="pt-3">
                                    <span class="font-medium text-[#1b1b1b]">2. Konfirmasi Instan</span>
                                    <p class="mt-0.5 text-[12px] leading-[1.45] text-[#1b1b1b]/65">
                                        Status penerimaan kuota langsung diperbarui begitu proses kirim selesai.
                                    </p>
                                </div>
                            </div>
                        </article>
                    </div>

                </div>

                {{-- Right Column (5 Cols): Whiteout Form Card --}}
                <section class="flex flex-col justify-between rounded-[12px] border border-black/10 bg-[#ffffff] p-6 lg:col-span-5" aria-label="Formulir Pengajuan Lamaran">
                    <div>
                        <div class="flex items-center justify-between border-b border-black/10 pb-4">
                            <div>
                                <h2 class="text-[20px] font-medium leading-[1.3] text-[#1b1b1b]">Formulir Lamaran</h2>
                                <p class="mt-0.5 text-[13px] text-[#1b1b1b]/60">Masukkan nama lengkap untuk mengirim lamaran.</p>
                            </div>
                            <span class="font-mono-tabular text-[12px] font-medium text-[#2b7fff]">#{{ $idLowongan }}</span>
                        </div>

                        @if($errors->any())
                            <div class="air-enter mt-5 rounded-[8px] border border-[#1b1b1b] bg-[#f5f5f5] p-4 text-[13px] text-[#1b1b1b]" role="alert">
                                <p class="font-medium">Periksa kembali input Anda:</p>
                                <ul class="mt-1 list-disc space-y-0.5 pl-4 text-[#1b1b1b]/80">
                                    @foreach($errors->all() as $err)
                                        <li>{{ $err }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if($feedbackMessage !== null)
                            @php $isCommitted = $feedbackType === 'committed'; @endphp
                            <div id="feedback-banner" class="air-enter mt-5 flex items-start justify-between gap-3 rounded-[8px] border {{ $isCommitted ? 'border-[#1b1b1b] bg-[#f5f5f5]' : 'border-black/25 bg-[#f5f5f5]' }} p-4" role="status">
                                <div class="space-y-1.5">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="rounded-full {{ $isCommitted ? 'bg-[#1b1b1b] text-[#ffffff]' : 'border border-[#1b1b1b] bg-[#ffffff] text-[#1b1b1b]' }} px-2.5 py-0.5 font-mono-tabular text-[11px] font-medium">
                                            {{ $isCommitted ? 'Berhasil' : 'Gagal' }}
                                        </span>
                                        @if(!empty($feedbackMethod))
                                            @php $normBadge = $normalizeMethod($feedbackMethod); @endphp
                                            <span class="text-[12px] font-medium text-[#2b7fff]">
                                                {{ $normBadge }}
                                            </span>
                                        @endif
                                    </div>
                                    <p class="text-[13px] leading-[1.5] text-[#1b1b1b]">
                                        {{ $feedbackMessage }}
                                    </p>
                                </div>

                                <button
                                    type="button"
                                    onclick="document.getElementById('feedback-banner').remove()"
                                    class="rounded-[8px] p-1 text-[#1b1b1b]/60 transition-colors hover:bg-black/10 hover:text-[#1b1b1b]"
                                    aria-label="Tutup notifikasi"
                                >
                                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                        <line x1="18" y1="6" x2="6" y2="18"/>
                                        <line x1="6" y1="6" x2="18" y2="18"/>
                                    </svg>
                                </button>
                            </div>
                        @endif

                        @if(!$isOpen)
                            <div class="mt-5 rounded-[8px] border border-black/20 bg-[#f5f5f5] p-4 text-[13px] text-[#1b1b1b]" role="note">
                                <p class="font-medium">Kuota Pendaftaran Telah Terpenuhi (0 / {{ $kuotaAwalInt }})</p>
                                <p class="mt-1 text-[#1b1b1b]/70">Pengajuan baru saat ini tidak dapat diproses karena seluruh posisi telah terisi.</p>
                            </div>
                        @endif

                        <form id="lamaran-form" method="POST" action="{{ route('lamar.pakai_lock') }}" class="mt-6 space-y-5" novalidate>
                            @csrf
                            <input type="hidden" name="version_awal" id="version-awal" value="{{ $versiDb }}">

                            <div>
                                <div class="flex items-center justify-between">
                                    <label for="nama-kandidat" class="text-[14px] font-medium text-[#1b1b1b]">
                                        Nama Lengkap Kandidat
                                    </label>
                                    <span id="nama-counter" class="font-mono-tabular text-[12px] font-medium text-[#1b1b1b]/55">0 / 100</span>
                                </div>

                                <div class="mt-2">
                                    <input
                                        type="text"
                                        id="nama-kandidat"
                                        name="nama"
                                        value="{{ $namaInputValue }}"
                                        placeholder="Masukkan nama lengkap Anda..."
                                        minlength="2"
                                        maxlength="100"
                                        autocomplete="off"
                                        required
                                        class="w-full rounded-[4px] border {{ $errors->has('nama') ? 'border-[#1b1b1b]' : 'border-black/15' }} bg-[#f5f5f5] p-3 text-[16px] font-medium text-[#1b1b1b] placeholder:font-normal placeholder:text-[#1b1b1b]/40 transition-colors focus:border-[#1b1b1b] focus:bg-[#ffffff] focus:outline-none"
                                    >
                                </div>

                                <p id="nama-inline-error" class="mt-1.5 hidden text-[12px] font-medium text-[#2b7fff]"></p>
                                <p class="mt-1.5 text-[12px] text-[#1b1b1b]/55">
                                    Gunakan 2–100 karakter sesuai identitas Anda.
                                </p>
                            </div>

                            <div class="pt-1">
                                <span class="mb-2.5 block text-[13px] font-medium text-[#1b1b1b]">Kirim Pengajuan</span>

                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <button
                                        type="submit"
                                        id="btn-2pl"
                                        formaction="{{ route('lamar.pakai_lock') }}"
                                        data-method="2PL"
                                        class="inline-flex items-center justify-center gap-2 rounded-[8px] border border-[#1b1b1b] bg-[#1b1b1b] px-4 py-3 text-[14px] font-medium text-[#ffffff] transition-opacity hover:opacity-90 active:scale-[0.99] focus:outline-none disabled:pointer-events-none disabled:opacity-40"
                                    >
                                        <span>Lamar (Strict 2PL)</span>
                                    </button>

                                    <button
                                        type="submit"
                                        id="btn-occ"
                                        formaction="{{ route('lamar.occ') }}"
                                        data-method="OCC"
                                        class="inline-flex items-center justify-center gap-2 rounded-[8px] border border-[#1b1b1b] bg-[#f5f5f5] px-4 py-3 text-[14px] font-medium text-[#1b1b1b] transition-colors hover:bg-black/10 active:scale-[0.99] focus:outline-none disabled:pointer-events-none disabled:opacity-40"
                                    >
                                        <span>Lamar (OCC · v{{ $versiDb }})</span>
                                    </button>
                                </div>
                            </div>

                            <div id="processing-panel" class="hidden rounded-[8px] border border-black/15 bg-[#f5f5f5] p-4" aria-live="polite">
                                <div class="flex items-center justify-between gap-3">
                                    <div class="flex items-center gap-3">
                                        <span class="relative flex h-2.5 w-2.5 shrink-0">
                                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-[#2b7fff] opacity-75"></span>
                                            <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-[#2b7fff]"></span>
                                        </span>
                                        <div>
                                            <div class="flex items-center gap-2">
                                                <span class="text-[13px] font-medium text-[#1b1b1b]">Mengirim Lamaran</span>
                                                <span id="processing-method-badge" class="font-mono-tabular text-[12px] font-medium text-[#2b7fff]">2PL</span>
                                            </div>
                                            <p id="processing-desc" class="mt-0.5 text-[12px] text-[#1b1b1b]/65">
                                                Mohon tunggu sebentar...
                                            </p>
                                        </div>
                                    </div>

                                    <div class="rounded-[4px] border border-black/10 bg-[#ffffff] px-2.5 py-1 font-mono-tabular text-[13px] font-medium text-[#1b1b1b]">
                                        <span id="processing-timer">0.0</span><span class="ml-0.5 text-[11px] text-[#1b1b1b]/55">dtk</span>
                                    </div>
                                </div>
                            </div>
                        </form>
                    </div>

                    <div class="mt-6 border-t border-black/10 pt-4 text-[12px] text-[#1b1b1b]/55">
                        Pastikan nama lengkap sudah benar sebelum menekan tombol kirim.
                    </div>
                </section>

            </div>
        </main>

        <footer class="border-t border-black/10 bg-[#ffffff] py-5">
            <div class="mx-auto flex max-w-[1150px] flex-wrap items-center justify-between gap-4 px-6 text-[13px] font-medium text-[#1b1b1b]/55">
                <span>BoundTech HRIS · Portal Rekrutmen</span>
                <span class="font-mono-tabular text-[12px]">Waktu Server (WIB)</span>
            </div>
        </footer>
    </div>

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
                namaCounter.style.color = len >= 90 ? '#2b7fff' : 'rgba(27, 27, 27, 0.55)';
            }

            function showInlineError(msg) {
                if (!namaInput || !namaInlineError) return;
                namaInput.classList.remove('border-black/15');
                namaInput.classList.add('border-[#1b1b1b]');
                namaInlineError.textContent = msg;
                namaInlineError.classList.remove('hidden');
                namaInput.focus();
            }

            if (namaInput) {
                updateCounter();
                namaInput.addEventListener('input', function () {
                    namaInput.classList.remove('border-[#1b1b1b]');
                    namaInput.classList.add('border-black/15');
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
                        methodBadge.textContent = methodCode === 'OCC' ? 'OCC' : 'Strict 2PL';
                        descEl.textContent = 'Sedang memproses pendaftaran Anda ke sistem...';

                        panel.classList.remove('hidden');
                        panel.classList.add('air-enter');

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
         SERVER OBSERVABILITY CONSOLE (/flashsale?monitor=1)
         Dedicated Admin Dashboard Architecture:
         Fixed Left Sidebar Rail + Top Utility Bar + 8/4 Asymmetric Split
    ================================================================== --}}
    <div class="flex min-h-screen bg-[#f5f5f5] text-[#1b1b1b]">

        {{-- Left Sidebar Navigation Rail (Desktop Fixed, Mobile Drawer) --}}
        <aside id="dashboard-sidebar" class="fixed inset-y-0 left-0 z-40 flex w-64 -translate-x-full flex-col justify-between border-r border-black/10 bg-[#ffffff] transition-transform duration-200 lg:static lg:translate-x-0">
            <div>
                {{-- Brand Area --}}
                <div class="flex h-16 items-center justify-between border-b border-black/10 px-5">
                    <div class="flex items-center gap-2.5">
                        <span class="flex h-7 w-7 items-center justify-center rounded-[8px] border border-[#1b1b1b] bg-[#1b1b1b] text-[13px] font-medium text-[#ffffff]">B</span>
                        <div>
                            <span class="block text-[14px] font-medium leading-tight text-[#1b1b1b]">BoundTech Console</span>
                            <span class="block font-mono-tabular text-[11px] text-[#1b1b1b]/55">DB Observability</span>
                        </div>
                    </div>

                    <button type="button" id="close-sidebar-btn" class="rounded-[8px] p-1.5 text-[#1b1b1b]/60 hover:bg-[#f5f5f5] lg:hidden" aria-label="Tutup menu">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="18" y1="6" x2="6" y2="18"/>
                            <line x1="6" y1="6" x2="18" y2="18"/>
                        </svg>
                    </button>
                </div>

                {{-- Navigation Links --}}
                <nav class="space-y-1 p-4" aria-label="Navigasi Dashboard">
                    <span class="mb-2 block px-3 text-[11px] font-medium uppercase tracking-[0.06em] text-[#1b1b1b]/45">Monitor</span>

                    <a href="#section-kpi" class="flex items-center justify-between rounded-[8px] bg-[#f5f5f5] px-3 py-2 text-[13px] font-medium text-[#1b1b1b]">
                        <span class="flex items-center gap-2.5">
                            <svg class="h-4 w-4 text-[#1b1b1b]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="3" width="7" height="7" rx="1"/>
                                <rect x="14" y="3" width="7" height="7" rx="1"/>
                                <rect x="14" y="14" width="7" height="7" rx="1"/>
                                <rect x="3" y="14" width="7" height="7" rx="1"/>
                            </svg>
                            <span>Ringkasan Metrik</span>
                        </span>
                        <span class="font-mono-tabular text-[11px] text-[#2b7fff]">4</span>
                    </a>

                    <a href="#section-logs" class="flex items-center justify-between rounded-[8px] px-3 py-2 text-[13px] font-medium text-[#1b1b1b]/75 transition-colors hover:bg-[#f5f5f5] hover:text-[#1b1b1b]">
                        <span class="flex items-center gap-2.5">
                            <svg class="h-4 w-4 text-[#1b1b1b]/65" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <line x1="8" y1="6" x2="21" y2="6"/>
                                <line x1="8" y1="12" x2="21" y2="12"/>
                                <line x1="8" y1="18" x2="21" y2="18"/>
                                <line x1="3" y1="6" x2="3.01" y2="6"/>
                                <line x1="3" y1="12" x2="3.01" y2="12"/>
                                <line x1="3" y1="18" x2="3.01" y2="18"/>
                            </svg>
                            <span>Log Transaksi</span>
                        </span>
                        <span id="sidebar-log-count" class="rounded-full bg-[#f5f5f5] px-2 py-0.5 font-mono-tabular text-[11px] text-[#1b1b1b]">{{ $totalLogs }}</span>
                    </a>

                    <a href="#section-locks" class="flex items-center justify-between rounded-[8px] px-3 py-2 text-[13px] font-medium text-[#1b1b1b]/75 transition-colors hover:bg-[#f5f5f5] hover:text-[#1b1b1b]">
                        <span class="flex items-center gap-2.5">
                            <svg class="h-4 w-4 text-[#1b1b1b]/65" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <rect x="3" y="11" width="18" height="11" rx="2"/>
                                <path d="M7 11V7a5 5 0 0 1 10 0v4"/>
                            </svg>
                            <span>Kunci InnoDB</span>
                        </span>
                        <span id="sidebar-lock-count" class="rounded-full bg-[#f5f5f5] px-2 py-0.5 font-mono-tabular text-[11px] text-[#1b1b1b]">{{ $lockList->count() }}</span>
                    </a>

                    <a href="#section-candidates" class="flex items-center justify-between rounded-[8px] px-3 py-2 text-[13px] font-medium text-[#1b1b1b]/75 transition-colors hover:bg-[#f5f5f5] hover:text-[#1b1b1b]">
                        <span class="flex items-center gap-2.5">
                            <svg class="h-4 w-4 text-[#1b1b1b]/65" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/>
                                <circle cx="9" cy="7" r="4"/>
                                <path d="M23 21v-2a4 4 0 0 0-3-3.87"/>
                                <path d="M16 3.13a4 4 0 0 1 0 7.75"/>
                            </svg>
                            <span>Pelamar Masuk</span>
                        </span>
                        <span id="sidebar-candidate-count" class="rounded-full bg-[#f5f5f5] px-2 py-0.5 font-mono-tabular text-[11px] text-[#1b1b1b]">{{ $pelamarList->count() }}</span>
                    </a>
                </nav>

                {{-- Environment Spec Box --}}
                <div class="mx-4 mt-2 rounded-[12px] border border-black/10 bg-[#f5f5f5] p-3.5 text-[12px]">
                    <div class="flex items-center justify-between">
                        <span class="font-medium text-[#1b1b1b]/65">Target Row</span>
                        <span class="font-mono-tabular font-medium text-[#1b1b1b]">#{{ $idLowongan }}</span>
                    </div>
                    <div class="mt-2 flex items-center justify-between">
                        <span class="font-medium text-[#1b1b1b]/65">Database</span>
                        <span class="max-w-[115px] truncate font-mono-tabular font-medium text-[#1b1b1b]" title="{{ config('database.connections.' . config('database.default') . '.database') }}">
                            {{ config('database.connections.' . config('database.default') . '.database') }}
                        </span>
                    </div>
                    <div class="mt-2 flex items-center justify-between">
                        <span class="font-medium text-[#1b1b1b]/65">Status Kuota</span>
                        <span class="font-medium text-[#2b7fff]">{{ $isOpen ? 'Dibuka' : 'Penuh' }}</span>
                    </div>
                </div>
            </div>

            {{-- Sidebar Bottom Actions --}}
            <div class="space-y-2.5 border-t border-black/10 p-4">
                <a
                    href="{{ route('flashsale') }}"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="flex w-full items-center justify-center gap-2 rounded-[8px] border border-[#1b1b1b] bg-[#ffffff] px-3.5 py-2.5 text-[13px] font-medium text-[#1b1b1b] transition-colors hover:bg-[#f5f5f5]"
                >
                    <span>Buka Portal Pelamar</span>
                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="7" y1="17" x2="17" y2="7"/>
                        <polyline points="7 7 17 7 17 17"/>
                    </svg>
                </a>

                <form
                    method="POST"
                    action="{{ route('flashsale.reset') }}"
                    onsubmit="return confirm('Reset skenario simulasi sekarang?\n\n• Kuota kembali ke {{ $kuotaAwalInt }} posisi\n• Versi baris lowongan kembali ke v1\n• Semua lamaran pada lowongan #{{ $idLowongan }} dihapus\n• Tabel transaction_logs dikosongkan');"
                >
                    @csrf
                    <button
                        type="submit"
                        class="flex w-full items-center justify-center gap-2 rounded-[8px] border border-[#1b1b1b] bg-[#1b1b1b] px-3.5 py-2.5 text-[13px] font-medium text-[#ffffff] transition-opacity hover:opacity-90"
                    >
                        Reset Skenario
                    </button>
                </form>
            </div>
        </aside>

        {{-- Mobile Sidebar Backdrop --}}
        <div id="sidebar-backdrop" class="fixed inset-0 z-30 hidden bg-black/30 lg:hidden"></div>

        {{-- Right Main Area --}}
        <div class="flex min-w-0 flex-1 flex-col">

            {{-- Top Utility Bar --}}
            <header class="sticky top-0 z-20 flex h-16 items-center justify-between gap-4 border-b border-black/10 bg-[#ffffff]/95 px-6 backdrop-blur-md">
                <div class="flex min-w-0 items-center gap-3">
                    <button type="button" id="open-sidebar-btn" class="rounded-[8px] border border-black/10 bg-[#f5f5f5] p-2 text-[#1b1b1b] lg:hidden" aria-label="Buka menu">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <line x1="3" y1="6" x2="21" y2="6"/>
                            <line x1="3" y1="12" x2="21" y2="12"/>
                            <line x1="3" y1="18" x2="21" y2="18"/>
                        </svg>
                    </button>

                    <div class="min-w-0">
                        <div class="flex items-center gap-2 text-[12px] font-medium text-[#1b1b1b]/55">
                            <span>Server Monitor</span>
                            <span>/</span>
                            <span class="text-[#2b7fff]">Requisition #{{ $idLowongan }}</span>
                        </div>
                        <h1 class="truncate text-[16px] font-medium text-[#1b1b1b]">{{ $judulLowongan }}</h1>
                    </div>
                </div>

                {{-- Polling Pill Control --}}
                <div class="flex shrink-0 items-center gap-2.5">
                    <button
                        type="button"
                        id="toggle-polling-btn"
                        title="Klik untuk menjeda atau melanjutkan pembaruan otomatis"
                        class="relative inline-flex h-9 items-center gap-2 overflow-hidden rounded-full border border-black/10 bg-[#f5f5f5] px-3.5 font-mono-tabular text-[12px] font-medium text-[#1b1b1b] transition-colors hover:bg-black/10"
                    >
                        <span id="polling-dot" class="h-2 w-2 animate-pulse rounded-full bg-[#2b7fff]"></span>
                        <span id="polling-label">Live · 2d</span>
                        <span id="last-sync-time" class="text-[#1b1b1b]/55">{{ now()->format('H:i:s') }}</span>
                        <span id="poll-progress-bar" class="poll-sweep-active absolute bottom-0 left-0 h-[2px] w-full bg-[#2b7fff]"></span>
                    </button>
                </div>
            </header>

            {{-- Live-Morphed Workspace Container --}}
            <main id="monitor-live-content" class="mx-auto w-full max-w-[1360px] flex-1 space-y-6 p-6">
                <span id="meta-counts" class="hidden" data-logs="{{ $totalLogs }}" data-locks="{{ $lockList->count() }}" data-candidates="{{ $pelamarList->count() }}"></span>

                @if($feedbackMessage !== null)
                    <div class="air-enter flex items-center gap-3 rounded-[12px] border border-[#1b1b1b] bg-[#ffffff] px-5 py-3.5 text-[14px] font-medium text-[#1b1b1b]" role="status">
                        <span class="h-2 w-2 shrink-0 rounded-full bg-[#2b7fff]"></span>
                        <p>{{ $feedbackMessage }}</p>
                    </div>
                @endif

                {{-- Section 1: 4-Card KPI Row --}}
                <section id="section-kpi" class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Ringkasan Metrik">
                    {{-- KPI 1: Sisa Kuota --}}
                    <article class="flex flex-col justify-between rounded-[12px] border border-black/10 bg-[#ffffff] p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-[13px] font-medium text-[#1b1b1b]/65">Sisa Kuota</span>
                            <span class="rounded-full bg-[#f5f5f5] px-2.5 py-0.5 font-mono-tabular text-[11px] font-medium text-[#2b7fff]">
                                {{ $persenSisa }}%
                            </span>
                        </div>
                        <div class="my-3 flex items-baseline gap-1.5 font-mono-tabular">
                            <span class="text-[32px] font-semibold leading-none tracking-[-0.02em] text-[#1b1b1b]">{{ $sisaInt }}</span>
                            <span class="text-[14px] font-medium text-[#1b1b1b]/45">/ {{ $kuotaAwalInt }} kursi</span>
                        </div>
                        <div class="h-1.5 w-full overflow-hidden rounded-[4px] bg-[#f5f5f5]">
                            <div class="h-full bg-[#1b1b1b] transition-all duration-300" style="width: {{ $persenSisa }}%"></div>
                        </div>
                    </article>

                    {{-- KPI 2: Pelamar vs Terpakai --}}
                    <article class="flex flex-col justify-between rounded-[12px] border border-black/10 bg-[#ffffff] p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-[13px] font-medium text-[#1b1b1b]/65">Pelamar Tersimpan</span>
                            <span class="font-mono-tabular text-[11px] font-medium text-[#1b1b1b]/55">lamaran</span>
                        </div>
                        <div class="my-3 flex items-baseline gap-2 font-mono-tabular">
                            <span class="text-[32px] font-semibold leading-none tracking-[-0.02em] text-[#1b1b1b]">{{ $jumlahPelamarInt }}</span>
                            <span class="text-[13px] font-medium text-[#1b1b1b]/55">kandidat</span>
                        </div>
                        <p class="text-[12px] text-[#1b1b1b]/60">
                            Kuota terpakai di tabel lowongan: <span class="font-mono-tabular font-medium text-[#1b1b1b]">{{ $kuotaTerpakaiInt }}</span>
                        </p>
                    </article>

                    {{-- KPI 3: Konsistensi Data --}}
                    <article class="flex flex-col justify-between rounded-[12px] border {{ $selisihInt === 0 ? 'border-black/10' : 'border-[#1b1b1b]' }} bg-[#ffffff] p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-[13px] font-medium text-[#1b1b1b]/65">Integritas Data</span>
                            <span class="rounded-full {{ $selisihInt === 0 ? 'bg-[#f5f5f5] text-[#2b7fff]' : 'bg-[#1b1b1b] text-[#ffffff]' }} px-2.5 py-0.5 text-[11px] font-medium">
                                {{ $selisihInt === 0 ? 'Konsisten' : 'Lost Update!' }}
                            </span>
                        </div>
                        <div class="my-3 flex items-baseline gap-2 font-mono-tabular">
                            <span class="text-[32px] font-semibold leading-none tracking-[-0.02em] text-[#1b1b1b]">{{ $selisihInt }}</span>
                            <span class="text-[13px] font-medium text-[#1b1b1b]/55">selisih</span>
                        </div>
                        <p class="text-[12px] text-[#1b1b1b]/60">
                            {{ $selisihInt === 0 ? 'Jumlah pelamar = kuota terpakai' : 'Terjadi anomali pembaruan konkuren' }}
                        </p>
                    </article>

                    {{-- KPI 4: Versi Row (OCC) --}}
                    <article class="flex flex-col justify-between rounded-[12px] border border-black/10 bg-[#ffffff] p-5">
                        <div class="flex items-center justify-between">
                            <span class="text-[13px] font-medium text-[#1b1b1b]/65">Versi Row (OCC)</span>
                            <span class="font-mono-tabular text-[11px] font-medium text-[#2b7fff]">Optimistic</span>
                        </div>
                        <div class="my-3 flex items-baseline gap-2 font-mono-tabular">
                            <span class="text-[32px] font-semibold leading-none tracking-[-0.02em] text-[#1b1b1b]">v{{ $versiDb }}</span>
                        </div>
                        <p class="text-[12px] text-[#1b1b1b]/60">
                            Bertambah setiap transaksi OCC sukses
                        </p>
                    </article>
                </section>

                {{-- Section 2: Asymmetric 8/4 Split Workspace --}}
                <div class="grid grid-cols-1 items-start gap-6 xl:grid-cols-12">

                    {{-- Primary Column (8 Cols): Transaction Execution Stream --}}
                    <section id="section-logs" class="overflow-hidden rounded-[12px] border border-black/10 bg-[#ffffff] xl:col-span-8" aria-label="Log Eksekusi Transaksi">
                        <div class="space-y-4 border-b border-black/10 p-5">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div>
                                    <h2 class="text-[17px] font-medium text-[#1b1b1b]">Transaction Execution Stream</h2>
                                    <p class="mt-0.5 text-[13px] text-[#1b1b1b]/60">
                                        Urutan eksekusi pada <code class="font-mono-tabular font-medium text-[#1b1b1b]">transaction_logs</code> dalam presisi milidetik (<code class="font-mono-tabular font-medium text-[#1b1b1b]">H:i:s.v</code>)
                                    </p>
                                </div>

                                {{-- Search Input --}}
                                <div class="w-full sm:w-56">
                                    <input
                                        type="text"
                                        id="log-search-input"
                                        placeholder="Cari nama kandidat..."
                                        class="w-full rounded-[4px] border border-black/10 bg-[#f5f5f5] px-3 py-1.5 text-[13px] text-[#1b1b1b] placeholder:text-[#1b1b1b]/45 focus:border-[#1b1b1b] focus:bg-[#ffffff] focus:outline-none"
                                    >
                                </div>
                            </div>

                            {{-- Filter Bar: Status Pills + Method Pills --}}
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <div class="flex flex-wrap items-center gap-1.5 font-mono-tabular text-[12px]">
                                    <button type="button" data-log-filter="all" class="log-filter-btn rounded-full bg-[#1b1b1b] px-3 py-1 font-medium text-[#ffffff] transition-colors">
                                        Semua ({{ $totalLogs }})
                                    </button>
                                    <button type="button" data-log-filter="committed" class="log-filter-btn rounded-full bg-[#f5f5f5] px-3 py-1 font-medium text-[#1b1b1b] transition-colors hover:bg-black/10">
                                        Committed ({{ $committedLogs }})
                                    </button>
                                    <button type="button" data-log-filter="rolled_back" class="log-filter-btn rounded-full bg-[#f5f5f5] px-3 py-1 font-medium text-[#1b1b1b] transition-colors hover:bg-black/10">
                                        Rolled Back ({{ $rolledBackLogs }})
                                    </button>
                                    <button type="button" data-log-filter="waiting" class="log-filter-btn rounded-full bg-[#f5f5f5] px-3 py-1 font-medium text-[#1b1b1b] transition-colors hover:bg-black/10">
                                        Waiting ({{ $waitingLogs }})
                                    </button>
                                </div>

                                <div class="flex items-center gap-1.5 font-mono-tabular text-[12px]">
                                    <button type="button" data-method-filter="all" class="method-filter-btn rounded-full bg-[#1b1b1b] px-2.5 py-1 font-medium text-[#ffffff] transition-colors">
                                        All Mode
                                    </button>
                                    <button type="button" data-method-filter="2PL" class="method-filter-btn rounded-full bg-[#f5f5f5] px-2.5 py-1 font-medium text-[#1b1b1b] transition-colors hover:bg-black/10">
                                        2PL
                                    </button>
                                    <button type="button" data-method-filter="OCC" class="method-filter-btn rounded-full bg-[#f5f5f5] px-2.5 py-1 font-medium text-[#1b1b1b] transition-colors hover:bg-black/10">
                                        OCC
                                    </button>
                                </div>
                            </div>
                        </div>

                        @if($logList->isEmpty())
                            <div class="px-6 py-14 text-center">
                                <p class="text-[15px] font-medium text-[#1b1b1b]">Belum ada transaksi yang tercatat</p>
                                <p class="mx-auto mt-1 max-w-md text-[13px] text-[#1b1b1b]/60">
                                    Kirim lamaran dari <span class="font-medium text-[#2b7fff]">Portal Pelamar</span> untuk melihat urutan mulai, validasi, hingga commit/rollback secara langsung.
                                </p>
                            </div>
                        @else
                            <div class="max-h-[560px] overflow-auto">
                                <table class="min-w-full divide-y divide-black/10 text-left text-[13px]">
                                    <thead class="sticky top-0 z-10 bg-[#f5f5f5] text-[11px] font-medium uppercase tracking-[0.04em] text-[#1b1b1b]/65">
                                        <tr>
                                            <th class="px-4 py-3">ID</th>
                                            <th class="px-4 py-3">Kandidat</th>
                                            <th class="px-3 py-3">Mode</th>
                                            <th class="px-3 py-3">Mulai</th>
                                            <th class="px-3 py-3">Validasi</th>
                                            <th class="px-3 py-3">Selesai</th>
                                            <th class="px-3 py-3">Status</th>
                                            <th class="px-4 py-3">Keterangan</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-black/10 bg-[#ffffff]">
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
                                            <tr
                                                data-log-status="{{ $statusCat }}"
                                                data-log-method="{{ $logMethod }}"
                                                data-log-name="{{ mb_strtolower((string) $logNama) }}"
                                                class="transition-colors {{ $statusCat === 'rolled_back' ? 'bg-[#f5f5f5]/55 hover:bg-[#f5f5f5]' : 'hover:bg-[#f5f5f5]/50' }}"
                                            >
                                                <td class="whitespace-nowrap px-4 py-3 font-mono-tabular font-medium text-[#1b1b1b]">#{{ $logId }}</td>
                                                <td class="whitespace-nowrap px-4 py-3 font-medium text-[#1b1b1b]">{{ $logNama }}</td>
                                                <td class="whitespace-nowrap px-3 py-3">
                                                    @if($logMethod === '2PL')
                                                        <span class="inline-flex rounded-full bg-[#1b1b1b] px-2.5 py-0.5 font-mono-tabular text-[11px] font-medium text-[#ffffff]">2PL</span>
                                                    @elseif($logMethod === 'OCC')
                                                        <span class="inline-flex rounded-full border border-black/15 bg-[#f5f5f5] px-2.5 py-0.5 font-mono-tabular text-[11px] font-medium text-[#2b7fff]">OCC</span>
                                                    @else
                                                        <span class="inline-flex rounded-full bg-[#f5f5f5] px-2.5 py-0.5 font-mono-tabular text-[11px] text-[#1b1b1b]">{{ $logMethod }}</span>
                                                    @endif
                                                </td>
                                                <td class="whitespace-nowrap px-3 py-3 font-mono-tabular text-[12px] text-[#1b1b1b]/80">{{ $formatMs($rawMulai) }}</td>
                                                <td class="whitespace-nowrap px-3 py-3 font-mono-tabular text-[12px] text-[#1b1b1b]/80">{{ $formatMs($rawValidasi) }}</td>
                                                <td class="whitespace-nowrap px-3 py-3 font-mono-tabular text-[12px] text-[#1b1b1b]/80">
                                                    <span>{{ $formatMs($rawSelesai) }}</span>
                                                    @if($durMs !== null)
                                                        <span class="ml-1 rounded-[4px] border border-black/10 bg-[#f5f5f5] px-1.5 py-0.5 text-[10px] font-medium text-[#1b1b1b]">{{ $durMs }}ms</span>
                                                    @endif
                                                </td>
                                                <td class="whitespace-nowrap px-3 py-3">
                                                    @if($statusCat === 'committed')
                                                        <span class="inline-flex rounded-full bg-[#1b1b1b] px-2.5 py-0.5 text-[11px] font-medium text-[#ffffff]">
                                                            {{ $rawStatus }}
                                                        </span>
                                                    @elseif($statusCat === 'rolled_back')
                                                        <span class="inline-flex rounded-full border border-black/25 bg-[#ffffff] px-2.5 py-0.5 text-[11px] font-medium text-[#1b1b1b]/75">
                                                            {{ $rawStatus }}
                                                        </span>
                                                    @elseif($statusCat === 'waiting')
                                                        <span class="inline-flex items-center gap-1 rounded-full border border-[#2b7fff]/40 bg-[#f5f5f5] px-2.5 py-0.5 text-[11px] font-medium text-[#2b7fff]">
                                                            <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-[#2b7fff]"></span>
                                                            {{ $rawStatus }}
                                                        </span>
                                                    @else
                                                        <span class="inline-flex rounded-full bg-[#f5f5f5] px-2.5 py-0.5 text-[11px] text-[#1b1b1b]">
                                                            {{ $rawStatus }}
                                                        </span>
                                                    @endif
                                                </td>
                                                <td class="min-w-[200px] px-4 py-3 text-[12px] leading-[1.45] text-[#1b1b1b]/75">{{ $logKet ?: '—' }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </section>

                    {{-- Secondary Inspector Column (4 Cols): Stacked InnoDB Locks + Committed Candidates --}}
                    <div class="space-y-6 xl:col-span-4">

                        {{-- Inspector Card A: InnoDB Active Row Locks --}}
                        <section id="section-locks" class="overflow-hidden rounded-[12px] border border-black/10 bg-[#ffffff]" aria-label="Kunci Aktif InnoDB">
                            <div class="flex flex-wrap items-start justify-between gap-2 border-b border-black/10 p-5">
                                <div>
                                    <h3 class="text-[15px] font-medium text-[#1b1b1b]">InnoDB Lock Inspector</h3>
                                    <p class="mt-0.5 font-mono-tabular text-[11px] text-[#1b1b1b]/55">performance_schema.data_locks</p>
                                </div>
                                <div class="flex items-center gap-1.5 font-mono-tabular text-[11px] font-medium">
                                    <span class="rounded-full bg-[#f5f5f5] px-2.5 py-0.5 text-[#1b1b1b]">
                                        GRANTED {{ $grantedLocks }}
                                    </span>
                                    <span class="rounded-full {{ $waitingLocks > 0 ? 'border border-[#2b7fff]/40 bg-[#f5f5f5] text-[#2b7fff]' : 'bg-[#f5f5f5] text-[#1b1b1b]/55' }} px-2.5 py-0.5">
                                        WAIT {{ $waitingLocks }}
                                    </span>
                                </div>
                            </div>

                            @if(!empty($lockError))
                                <div class="m-4 rounded-[8px] border border-black/15 bg-[#f5f5f5] p-3.5 text-[12px] text-[#1b1b1b]" role="alert">
                                    <p class="font-medium">Akses data_locks Terbatas</p>
                                    <p class="mt-1 text-[#1b1b1b]/70">
                                        User database belum memiliki hak baca ke <code class="font-mono-tabular font-medium">performance_schema</code>.
                                    </p>
                                    @if(is_string($lockError))
                                        <pre class="mt-2 overflow-x-auto rounded-[4px] bg-[#ffffff] p-2 font-mono-tabular text-[10px] text-[#1b1b1b]">{{ $lockError }}</pre>
                                    @endif
                                </div>
                            @elseif($lockList->isEmpty())
                                <div class="px-5 py-9 text-center">
                                    <p class="text-[13px] font-medium text-[#1b1b1b]">Tidak ada lock baris aktif</p>
                                    <p class="mt-1 text-[12px] leading-[1.45] text-[#1b1b1b]/60">
                                        Row lock terlihat saat transaksi Strict 2PL sedang menahan baris. Pada OCC panel ini selalu kosong.
                                    </p>
                                </div>
                            @else
                                <div class="max-h-60 overflow-auto">
                                    <table class="min-w-full divide-y divide-black/10 text-left text-[12px]">
                                        <thead class="sticky top-0 bg-[#f5f5f5] text-[11px] font-medium uppercase tracking-[0.04em] text-[#1b1b1b]/65">
                                            <tr>
                                                <th class="px-4 py-2.5">Tipe</th>
                                                <th class="px-3 py-2.5">Mode</th>
                                                <th class="px-3 py-2.5">Status</th>
                                                <th class="px-4 py-2.5">Data</th>
                                            </tr>
                                        </thead>
                                        <tbody class="divide-y divide-black/10">
                                            @foreach($lockList as $lock)
                                                @php
                                                    $lockType = data_get($lock, 'tipe_kunci', data_get($lock, 'LOCK_TYPE', data_get($lock, 'lock_type', '—')));
                                                    $lockMode = data_get($lock, 'mode_kunci', data_get($lock, 'LOCK_MODE', data_get($lock, 'lock_mode', '—')));
                                                    $lockStatus = strtoupper((string) data_get($lock, 'status_kunci', data_get($lock, 'LOCK_STATUS', data_get($lock, 'lock_status', 'UNKNOWN'))));
                                                    $lockData = data_get($lock, 'data_kunci', data_get($lock, 'LOCK_DATA', data_get($lock, 'lock_data', '—')));
                                                @endphp
                                                <tr class="hover:bg-[#f5f5f5]/60">
                                                    <td class="px-4 py-2.5 font-mono-tabular font-medium text-[#1b1b1b]">{{ $lockType }}</td>
                                                    <td class="px-3 py-2.5">
                                                        <span class="rounded-[4px] border border-black/10 bg-[#f5f5f5] px-1.5 py-0.5 font-mono-tabular text-[11px] text-[#1b1b1b]">{{ $lockMode }}</span>
                                                    </td>
                                                    <td class="px-3 py-2.5">
                                                        @if($lockStatus === 'GRANTED')
                                                            <span class="rounded-full bg-[#1b1b1b] px-2 py-0.5 font-mono-tabular text-[10px] font-medium text-[#ffffff]">GRANTED</span>
                                                        @elseif($lockStatus === 'WAITING')
                                                            <span class="inline-flex items-center gap-1 rounded-full border border-[#2b7fff]/40 bg-[#f5f5f5] px-2 py-0.5 font-mono-tabular text-[10px] font-medium text-[#2b7fff]">
                                                                <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-[#2b7fff]"></span>
                                                                WAITING
                                                            </span>
                                                        @else
                                                            <span class="rounded-full bg-[#f5f5f5] px-2 py-0.5 font-mono-tabular text-[10px] text-[#1b1b1b]">{{ $lockStatus }}</span>
                                                        @endif
                                                    </td>
                                                    <td class="px-4 py-2.5 font-mono-tabular text-[#1b1b1b]/75">{{ $lockData ?? '—' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @endif
                        </section>

                        {{-- Inspector Card B: Committed Candidates Roster --}}
                        <section id="section-candidates" class="overflow-hidden rounded-[12px] border border-black/10 bg-[#ffffff]" aria-label="Kandidat Berhasil Masuk">
                            <div class="flex items-center justify-between gap-2 border-b border-black/10 p-5">
                                <div>
                                    <h3 class="text-[15px] font-medium text-[#1b1b1b]">Kandidat Tersimpan</h3>
                                    <p class="mt-0.5 text-[12px] text-[#1b1b1b]/60">Baris permanen pada tabel <code class="font-mono-tabular font-medium text-[#1b1b1b]">lamaran</code></p>
                                </div>
                                <span class="rounded-full bg-[#1b1b1b] px-2.5 py-0.5 font-mono-tabular text-[12px] font-medium text-[#ffffff]">
                                    {{ $pelamarList->count() }} / {{ $kuotaAwalInt }}
                                </span>
                            </div>

                            @if($pelamarList->isEmpty())
                                <div class="px-5 py-9 text-center">
                                    <p class="text-[13px] font-medium text-[#1b1b1b]">Belum ada kandidat masuk</p>
                                    <p class="mt-1 text-[12px] text-[#1b1b1b]/60">
                                        Kandidat yang berhasil commit pada lowongan #{{ $idLowongan }} akan tampil di daftar ini.
                                    </p>
                                </div>
                            @else
                                <div class="max-h-72 divide-y divide-black/10 overflow-auto">
                                    @foreach($pelamarList as $kandidat)
                                        @php
                                            $kandidatId = data_get($kandidat, 'id_kandidat', data_get($kandidat, 'id_pelamar', data_get($kandidat, 'id', '—')));
                                            $kandidatNama = data_get($kandidat, 'nama', data_get($kandidat, 'nama_kandidat', data_get($kandidat, 'nama_pelamar', '—')));
                                            $lamaranId = data_get($kandidat, 'id_lamaran', '—');
                                            $kandidatStatus = data_get($kandidat, 'status_lamaran', data_get($kandidat, 'status', 'baru'));
                                        @endphp
                                        <div class="flex items-center justify-between gap-3 px-5 py-3 transition-colors hover:bg-[#f5f5f5]/60">
                                            <div class="flex min-w-0 items-center gap-3">
                                                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full border border-black/10 bg-[#f5f5f5] font-mono-tabular text-[11px] font-medium text-[#1b1b1b]">
                                                    {{ $loop->iteration }}
                                                </span>
                                                <div class="min-w-0">
                                                    <p class="truncate text-[13px] font-medium text-[#1b1b1b]">{{ $kandidatNama }}</p>
                                                    <p class="font-mono-tabular text-[11px] text-[#1b1b1b]/55">
                                                        Kandidat #{{ $kandidatId }} · Lamaran #{{ $lamaranId }}
                                                    </p>
                                                </div>
                                            </div>

                                            <span class="shrink-0 rounded-full bg-[#f5f5f5] px-2.5 py-0.5 text-[11px] font-medium text-[#2b7fff]">
                                                {{ ucfirst((string) $kandidatStatus) }}
                                            </span>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </section>

                    </div>

                </div>
            </main>

            <footer class="border-t border-black/10 bg-[#ffffff] px-6 py-4">
                <div class="mx-auto flex max-w-[1360px] flex-wrap items-center justify-between gap-4 text-[12px] font-medium text-[#1b1b1b]/55">
                    <span>BoundTech HRIS · Server Concurrency Console</span>
                    <span class="font-mono-tabular">Waktu Server Lokal (WIB)</span>
                </div>
            </footer>
        </div>
    </div>

    <script>
        (function () {
            var isPaused = false;
            var isFetching = false;
            var activeStatusFilter = 'all';
            var activeMethodFilter = 'all';
            var activeSearchQuery = '';

            var toggleBtn = document.getElementById('toggle-polling-btn');
            var dotEl = document.getElementById('polling-dot');
            var labelEl = document.getElementById('polling-label');
            var syncTimeEl = document.getElementById('last-sync-time');
            var progressEl = document.getElementById('poll-progress-bar');

            var sidebarEl = document.getElementById('dashboard-sidebar');
            var backdropEl = document.getElementById('sidebar-backdrop');
            var openSidebarBtn = document.getElementById('open-sidebar-btn');
            var closeSidebarBtn = document.getElementById('close-sidebar-btn');

            function setSidebarOpen(open) {
                if (!sidebarEl || !backdropEl) return;
                if (open) {
                    sidebarEl.classList.remove('-translate-x-full');
                    backdropEl.classList.remove('hidden');
                } else {
                    sidebarEl.classList.add('-translate-x-full');
                    backdropEl.classList.add('hidden');
                }
            }

            if (openSidebarBtn) openSidebarBtn.addEventListener('click', function () { setSidebarOpen(true); });
            if (closeSidebarBtn) closeSidebarBtn.addEventListener('click', function () { setSidebarOpen(false); });
            if (backdropEl) backdropEl.addEventListener('click', function () { setSidebarOpen(false); });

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

            function syncSidebarCounts() {
                var meta = document.getElementById('meta-counts');
                if (!meta) return;
                var logCountEl = document.getElementById('sidebar-log-count');
                var lockCountEl = document.getElementById('sidebar-lock-count');
                var candCountEl = document.getElementById('sidebar-candidate-count');
                if (logCountEl) logCountEl.textContent = meta.getAttribute('data-logs') || '0';
                if (lockCountEl) lockCountEl.textContent = meta.getAttribute('data-locks') || '0';
                if (candCountEl) candCountEl.textContent = meta.getAttribute('data-candidates') || '0';
            }

            function applyAllLogFilters() {
                var root = document.getElementById('monitor-live-content');
                if (!root) return;

                root.querySelectorAll('.log-filter-btn').forEach(function (btn) {
                    var isMatch = btn.getAttribute('data-log-filter') === activeStatusFilter;
                    btn.className = isMatch
                        ? 'log-filter-btn rounded-full bg-[#1b1b1b] px-3 py-1 font-medium text-[#ffffff] transition-colors'
                        : 'log-filter-btn rounded-full bg-[#f5f5f5] px-3 py-1 font-medium text-[#1b1b1b] transition-colors hover:bg-black/10';
                });

                root.querySelectorAll('.method-filter-btn').forEach(function (btn) {
                    var isMatch = btn.getAttribute('data-method-filter') === activeMethodFilter;
                    btn.className = isMatch
                        ? 'method-filter-btn rounded-full bg-[#1b1b1b] px-2.5 py-1 font-medium text-[#ffffff] transition-colors'
                        : 'method-filter-btn rounded-full bg-[#f5f5f5] px-2.5 py-1 font-medium text-[#1b1b1b] transition-colors hover:bg-black/10';
                });

                var searchInput = document.getElementById('log-search-input');
                if (searchInput && searchInput.value !== activeSearchQuery) {
                    searchInput.value = activeSearchQuery;
                }

                var query = activeSearchQuery.trim().toLowerCase();
                root.querySelectorAll('tr[data-log-status]').forEach(function (row) {
                    var rowStatus = row.getAttribute('data-log-status') || '';
                    var rowMethod = row.getAttribute('data-log-method') || '';
                    var rowName = row.getAttribute('data-log-name') || '';

                    var statusOk = activeStatusFilter === 'all' || rowStatus === activeStatusFilter;
                    var methodOk = activeMethodFilter === 'all' || rowMethod === activeMethodFilter;
                    var searchOk = query === '' || rowName.indexOf(query) !== -1;

                    row.style.display = (statusOk && methodOk && searchOk) ? '' : 'none';
                });
            }

            document.addEventListener('click', function (event) {
                var statusBtn = event.target.closest('.log-filter-btn');
                if (statusBtn) {
                    activeStatusFilter = statusBtn.getAttribute('data-log-filter') || 'all';
                    applyAllLogFilters();
                    return;
                }

                var methodBtn = event.target.closest('.method-filter-btn');
                if (methodBtn) {
                    activeMethodFilter = methodBtn.getAttribute('data-method-filter') || 'all';
                    applyAllLogFilters();
                }
            });

            document.addEventListener('input', function (event) {
                if (event.target && event.target.id === 'log-search-input') {
                    activeSearchQuery = event.target.value;
                    applyAllLogFilters();
                }
            });

            if (toggleBtn) {
                toggleBtn.addEventListener('click', function () {
                    isPaused = !isPaused;
                    if (isPaused) {
                        if (dotEl) dotEl.className = 'h-2 w-2 rounded-full bg-[#1b1b1b]/35';
                        if (labelEl) labelEl.textContent = 'Dijeda';
                        if (progressEl) progressEl.classList.remove('poll-sweep-active');
                    } else {
                        if (dotEl) dotEl.className = 'h-2 w-2 animate-pulse rounded-full bg-[#2b7fff]';
                        if (labelEl) labelEl.textContent = 'Live · 2d';
                        restartProgressAnimation();
                        pollServerState();
                    }
                });
            }

            async function pollServerState() {
                if (isPaused || isFetching || document.hidden) return;

                var searchEl = document.getElementById('log-search-input');
                var hadSearchFocus = (searchEl && document.activeElement === searchEl);
                var selStart = hadSearchFocus ? searchEl.selectionStart : null;
                var selEnd = hadSearchFocus ? searchEl.selectionEnd : null;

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
                            var prevScrolls = Array.from(currentRoot.querySelectorAll('.overflow-auto'))
                                .map(function (el) { return { top: el.scrollTop, left: el.scrollLeft }; });

                            currentRoot.innerHTML = nextRoot.innerHTML;
                            applyAllLogFilters();
                            syncSidebarCounts();

                            if (hadSearchFocus) {
                                var nextSearch = document.getElementById('log-search-input');
                                if (nextSearch) {
                                    nextSearch.focus();
                                    if (selStart !== null && selEnd !== null) {
                                        nextSearch.setSelectionRange(selStart, selEnd);
                                    }
                                }
                            }

                            var nextScrolls = currentRoot.querySelectorAll('.overflow-auto');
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
                    // Lewati gangguan jaringan sesaat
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
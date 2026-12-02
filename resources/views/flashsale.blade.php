@php
    $habis   = $sisa <= 0;
    $masuk   = ! $monitor; // animasi masuk hanya di mode klien (mode monitor refresh tiap 2 detik)

    // Ikon inline (tanpa library tambahan)
    $icon = fn (string $isi, string $cls = 'h-5 w-5') => '<svg class="' . $cls . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $isi . '</svg>';
    $ic = [
        'user'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
        'minus'  => '<path d="M6 12h12"/>',
        'check'  => '<circle cx="12" cy="12" r="10"/><path d="m8 12 3 3 5-6"/>',
        'x'      => '<circle cx="12" cy="12" r="10"/><path d="m9 9 6 6M15 9l-6 6"/>',
        'warn'   => '<path d="M12 3 2 20h20L12 3z"/><path d="M12 10v4M12 17h.01"/>',
        'lock'   => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'unlock' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 7.5-2"/>',
        'reset'  => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5"/>',
        'info'   => '<circle cx="12" cy="12" r="10"/><path d="M12 11v5M12 8h.01"/>',
    ];

    // Hasil pemeriksaan konsistensi data
    if ($jumlahPelamar === 0 && $kuotaTerpakai === 0) {
        $cek = ['tone' => 'netral', 'judul' => 'Belum ada transaksi', 'teks' => 'Tekan tombol lamar dari beberapa perangkat sekaligus untuk memulai pengujian.'];
    } elseif ($selisih !== 0) {
        $teks = $selisih > 0
            ? "{$jumlahPelamar} pelamar tercatat, tetapi kuota hanya berkurang {$kuotaTerpakai}. {$selisih} pembaruan kuota saling menimpa."
            : "Kuota berkurang {$kuotaTerpakai}, padahal hanya {$jumlahPelamar} pelamar tercatat. Periksa data lowongan dan lamaran.";
        if ($jumlahPelamar > $kuotaAwal) {
            $teks .= " Jumlah pelamar melebihi kapasitas awal ({$kuotaAwal}).";
        }
        $cek = ['tone' => 'anomali', 'judul' => $selisih > 0 ? 'Lost Update terdeteksi' : 'Data tidak konsisten', 'teks' => $teks];
    } else {
        $cek = ['tone' => 'ok', 'judul' => 'Data konsisten', 'teks' => "Kuota berkurang {$kuotaTerpakai} dan tepat {$jumlahPelamar} pelamar tercatat."];
    }

    $tone = [
        'netral'  => ['box' => 'border-slate-200 bg-white/70',     'ikon' => 'bg-slate-200 text-slate-600',   'judul' => 'text-slate-800',   'ic' => 'info'],
        'ok'      => ['box' => 'border-emerald-200 bg-white/70',   'ikon' => 'bg-emerald-600 text-white',     'judul' => 'text-emerald-800', 'ic' => 'check'],
        'anomali' => ['box' => 'border-amber-300 bg-amber-50',     'ikon' => 'bg-amber-500 text-amber-950',   'judul' => 'text-amber-900',   'ic' => 'warn'],
    ][$cek['tone']];

    $flashTipe = session('status_type', 'success');
    $flashSkenario = session('skenario');

    // Ringkasan kunci (hanya baris RECORD)
    $rec     = $locks->where('tipe_kunci', 'RECORD');
    $granted = $rec->where('status_kunci', 'GRANTED')->count();
    $waiting = $rec->where('status_kunci', 'WAITING')->count();
@endphp
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Flash Sale Rekrutmen - Concurrency Control HRIS</title>
    @if($monitor)
        <meta http-equiv="refresh" content="2">
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,500..800&family=IBM+Plex+Sans:wght@400;500;600&display=swap" rel="stylesheet">

    <script src="https://cdn.tailwindcss.com"></script>
    @verbatim
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        display: ['"Bricolage Grotesque"', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                        sans: ['"IBM Plex Sans"', 'ui-sans-serif', 'system-ui', 'sans-serif'],
                    },
                    keyframes: {
                        pop: {
                            '0%': { opacity: '0', transform: 'scale(.6)' },
                            '60%': { opacity: '1', transform: 'scale(1.08)' },
                            '100%': { opacity: '1', transform: 'scale(1)' },
                        },
                        shimmer: {
                            '0%': { transform: 'translateX(-100%)' },
                            '100%': { transform: 'translateX(300%)' },
                        },
                    },
                    animation: {
                        pop: 'pop .55s cubic-bezier(.2,.9,.3,1.2) both',
                        shimmer: 'shimmer 1.3s ease-in-out infinite',
                    },
                },
            },
        };
    </script>
    <style>
        @media (prefers-reduced-motion: reduce) {
            *, *::before, *::after { animation: none !important; transition: none !important; }
        }
    </style>
    @endverbatim
</head>

<body class="min-h-screen bg-slate-50 font-sans text-slate-800 antialiased">
<main class="mx-auto max-w-3xl px-4 py-8 sm:py-12">
<article class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">

    {{-- Pita warna: amber = skenario A, emerald = skenario B --}}
    <div class="h-1.5 bg-gradient-to-r from-amber-400 to-emerald-500"></div>

    {{-- ===================== HEADER ===================== --}}
    <header class="p-6 pb-5 sm:p-8 sm:pb-6">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div class="min-w-0">
                <div class="flex flex-wrap gap-2">
                    <span class="rounded-full bg-indigo-50 px-3 py-1 text-xs font-semibold text-indigo-700 ring-1 ring-inset ring-indigo-200">Praktikum Concurrency Control</span>
                    <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-semibold text-slate-600 ring-1 ring-inset ring-slate-200">Kelompok BoundTech</span>
                </div>
                <h1 class="mt-4 font-display text-4xl font-extrabold tracking-tight text-slate-900 sm:text-5xl">Lowongan #2</h1>
                <p class="mt-2 max-w-md text-base text-slate-500">Rebut kuota yang sama dari beberapa perangkat, lalu bandingkan hasilnya dengan dan tanpa penguncian.</p>
            </div>

            <div class="flex flex-col items-start gap-2 sm:items-end">
                @if($monitor)
                    <span class="inline-flex items-center gap-2 rounded-full bg-emerald-50 px-3 py-1.5 text-sm font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-200">
                        <span class="relative flex h-2.5 w-2.5">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-emerald-400 opacity-75"></span>
                            <span class="relative inline-flex h-2.5 w-2.5 rounded-full bg-emerald-500"></span>
                        </span>
                        Live Server Monitor
                    </span>
                    <span class="text-xs text-slate-500">Diperbarui otomatis tiap 2 detik</span>
                    <a href="{{ route('flashsale') }}" class="text-sm font-medium text-indigo-600 underline-offset-4 hover:underline">Buka tampilan pelamar</a>
                @else
                    <span class="inline-flex items-center rounded-full bg-slate-100 px-3 py-1.5 text-sm font-semibold text-slate-600 ring-1 ring-inset ring-slate-200">Tampilan pelamar</span>
                    <a href="{{ route('flashsale', ['monitor' => 1]) }}" class="text-sm font-medium text-indigo-600 underline-offset-4 hover:underline">Buka tampilan monitor</a>
                @endif
            </div>
        </div>
    </header>

    {{-- ===================== KUOTA (hero) ===================== --}}
    <section class="px-6 pb-6 sm:px-8 sm:pb-8" aria-label="Sisa kuota lowongan">
        <div class="rounded-2xl border p-5 sm:p-7 {{ $habis ? 'border-rose-200 bg-gradient-to-br from-rose-50 to-white' : 'border-emerald-200 bg-gradient-to-br from-emerald-50 to-white' }}">
            <div class="grid gap-6 sm:grid-cols-[auto_1fr] sm:items-center sm:gap-10">

                {{-- Angka sisa --}}
                <div class="text-center sm:text-left">
                    <p class="text-sm font-semibold text-slate-600">Sisa posisi</p>
                    <p class="mt-1 font-display text-8xl font-extrabold leading-none tabular-nums {{ $habis ? 'text-rose-500' : 'text-emerald-600' }} {{ $masuk ? 'animate-pop' : '' }}">{{ $sisa }}</p>
                    @if($habis)
                        <span class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-rose-500 px-3 py-1 text-sm font-semibold text-white">
                            {!! $icon($ic['x'], 'h-4 w-4') !!} Kuota habis
                        </span>
                    @else
                        <span class="mt-3 inline-flex items-center gap-1.5 rounded-full bg-emerald-600 px-3 py-1 text-sm font-semibold text-white">
                            {!! $icon($ic['check'], 'h-4 w-4') !!} Lowongan {{ $lowongan->status_lowongan }}
                        </span>
                    @endif
                </div>

                {{-- Dua baris pembanding: kuota di database vs pelamar tercatat --}}
                <div class="space-y-5">
                    <div>
                        <p class="text-sm font-semibold text-slate-700">Kuota di tabel lowongan</p>
                        <div class="mt-2 flex flex-wrap justify-center gap-2 sm:justify-start">
                            @for($i = 1; $i <= $kuotaAwal; $i++)
                                @if($i <= $sisa)
                                    <span class="grid h-10 w-10 place-items-center rounded-xl bg-emerald-500 text-white shadow-sm {{ $masuk ? 'animate-pop' : '' }}"
                                          @if($masuk) style="animation-delay: {{ min($i * 45, 600) }}ms" @endif
                                          title="Posisi {{ $i }} masih tersedia">
                                        {!! $icon($ic['user'], 'h-5 w-5') !!}
                                        <span class="sr-only">Posisi {{ $i }} masih tersedia</span>
                                    </span>
                                @else
                                    <span class="grid h-10 w-10 place-items-center rounded-xl border-2 border-dashed border-slate-300 bg-white/70 text-slate-300"
                                          title="Posisi {{ $i }} sudah terisi">
                                        {!! $icon($ic['minus'], 'h-5 w-5') !!}
                                        <span class="sr-only">Posisi {{ $i }} sudah terisi</span>
                                    </span>
                                @endif
                            @endfor
                        </div>
                    </div>

                    <div>
                        <p class="text-sm font-semibold text-slate-700">Pelamar tercatat di tabel lamaran</p>
                        <div class="mt-2 flex flex-wrap items-center justify-center gap-2 sm:justify-start">
                            @forelse($pelamar as $p)
                                @php $lebih = $loop->iteration > $kuotaAwal; @endphp
                                <span title="{{ $p->nama }}{{ $lebih ? ' (melebihi kapasitas)' : '' }}"
                                      class="grid h-10 w-10 place-items-center rounded-full text-sm font-bold ring-2 {{ $lebih ? 'bg-rose-100 text-rose-700 ring-rose-400' : 'bg-white text-slate-700 ring-slate-300' }}">
                                    {{ mb_strtoupper(mb_substr($p->nama, 0, 1)) }}
                                </span>
                            @empty
                                <p class="text-sm text-slate-500">Belum ada pelamar yang tercatat.</p>
                            @endforelse
                        </div>
                        @if($jumlahPelamar > $kuotaAwal)
                            <p class="mt-2 text-center text-xs text-rose-600 sm:text-left">Lingkaran merah adalah pelamar di atas kapasitas awal.</p>
                        @endif
                    </div>
                </div>
            </div>

            {{-- Hasil pemeriksaan konsistensi --}}
            <div class="mt-6 rounded-xl border p-4 {{ $tone['box'] }}" role="status">
                <div class="flex items-start gap-3">
                    <span class="grid h-9 w-9 shrink-0 place-items-center rounded-lg {{ $tone['ikon'] }}">{!! $icon($ic[$tone['ic']], 'h-5 w-5') !!}</span>
                    <div class="min-w-0">
                        <p class="font-display text-lg font-bold {{ $tone['judul'] }}">{{ $cek['judul'] }}</p>
                        <p class="text-sm text-slate-600">{{ $cek['teks'] }}</p>
                    </div>
                </div>
                <dl class="mt-3 grid grid-cols-3 gap-2 text-center">
                    <div class="rounded-lg bg-white px-2 py-2 ring-1 ring-slate-200">
                        <dt class="text-xs text-slate-500">Pelamar masuk</dt>
                        <dd class="font-display text-2xl font-bold tabular-nums text-slate-800">{{ $jumlahPelamar }}</dd>
                    </div>
                    <div class="rounded-lg bg-white px-2 py-2 ring-1 ring-slate-200">
                        <dt class="text-xs text-slate-500">Kuota berkurang</dt>
                        <dd class="font-display text-2xl font-bold tabular-nums text-slate-800">{{ $kuotaTerpakai }}</dd>
                    </div>
                    <div class="rounded-lg bg-white px-2 py-2 ring-1 {{ $selisih !== 0 ? 'ring-amber-300' : 'ring-slate-200' }}">
                        <dt class="text-xs text-slate-500">Selisih</dt>
                        <dd class="font-display text-2xl font-bold tabular-nums {{ $selisih !== 0 ? 'text-amber-600' : 'text-slate-800' }}">{{ $selisih }}</dd>
                    </div>
                </dl>
            </div>
        </div>
    </section>

    {{-- ===================== NOTIFIKASI TRANSAKSI ===================== --}}
    @if(session('status') || $errors->has('nama'))
        <section class="px-6 pb-6 sm:px-8" aria-live="polite">
            @if(session('status'))
                @php $sukses = $flashTipe === 'success'; @endphp
                <div role="alert" class="flex items-start gap-3 rounded-xl border p-4 {{ $sukses ? 'border-emerald-200 bg-emerald-50' : 'border-rose-200 bg-rose-50' }}">
                    <span class="mt-0.5 {{ $sukses ? 'text-emerald-600' : 'text-rose-500' }}">{!! $icon($ic[$sukses ? 'check' : 'x'], 'h-6 w-6') !!}</span>
                    <div class="min-w-0">
                        <p class="flex flex-wrap items-center gap-2 font-display text-lg font-bold {{ $sukses ? 'text-emerald-800' : 'text-rose-800' }}">
                            {{ $sukses ? 'Transaksi berhasil' : 'Transaksi ditolak' }}
                            @if($flashSkenario)
                                <span class="rounded-full px-2 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $flashSkenario === 'A' ? 'bg-amber-100 text-amber-800 ring-amber-300' : 'bg-emerald-100 text-emerald-800 ring-emerald-300' }}">Skenario {{ $flashSkenario }}</span>
                            @endif
                        </p>
                        <p class="text-sm {{ $sukses ? 'text-emerald-900/80' : 'text-rose-900/80' }}">{{ session('status') }}</p>
                    </div>
                </div>
            @endif
            @error('nama')
                <div role="alert" class="mt-3 flex items-start gap-3 rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800">
                    <span class="text-rose-500">{!! $icon($ic['x'], 'h-5 w-5') !!}</span>
                    <p>{{ $message }}</p>
                </div>
            @enderror
        </section>
    @endif

    @unless($monitor)
    {{-- ===================== PANEL PENGUJIAN (MODE KLIEN) ===================== --}}
    <section class="border-t border-slate-200 p-6 sm:p-8" aria-labelledby="judul-form">
        <h2 id="judul-form" class="font-display text-2xl font-bold text-slate-900">Panel pengujian konkuren</h2>
        <p class="mt-1 text-slate-500">Ketik nama kamu di bawah (1 nama hanya untuk 1 kali lamaran), lalu tekan salah satu tombol bersamaan di semua perangkat.</p>

        <form id="form-lamar" method="POST" action="{{ route('lamar.tanpa_lock') }}" class="mt-5 space-y-4">
            @csrf

            <div>
                <label for="nama" class="block text-sm font-semibold text-slate-700">Nama lengkap kandidat</label>
                <input type="text" id="nama" name="nama" value="{{ old('nama') }}"
                       placeholder="Ketik nama kamu di sini..." autocomplete="name" required
                       class="mt-1.5 w-full rounded-xl border border-slate-300 bg-white px-4 py-3 text-base font-medium text-slate-800 placeholder:font-normal placeholder:text-slate-400 shadow-sm transition focus:border-indigo-500 focus:outline-none focus:ring-4 focus:ring-indigo-100">
            </div>

            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <button type="submit" formaction="{{ route('lamar.tanpa_lock') }}"
                        data-judul="Skenario A sedang berjalan"
                        data-proses="SELECT biasa tanpa kunci, jeda sleep(3), lalu UPDATE dari nilai yang sudah basi."
                        class="rounded-2xl bg-amber-500 px-5 py-4 text-left text-amber-950 shadow-sm ring-1 ring-amber-600/20 transition hover:-translate-y-0.5 hover:bg-amber-400 hover:shadow-md focus:outline-none focus-visible:ring-4 focus-visible:ring-amber-300 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0">
                    <span class="flex items-center gap-3">
                        <span class="btn-icon grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-white/40">{!! $icon($ic['unlock'], 'h-6 w-6') !!}</span>
                        <span class="min-w-0">
                            <span class="btn-title block font-display text-lg font-bold leading-tight">Lamar (Tanpa Lock)</span>
                            <span class="btn-sub block text-sm opacity-80">Skenario A, rawan Lost Update</span>
                        </span>
                    </span>
                </button>

                <button type="submit" formaction="{{ route('lamar.pakai_lock') }}"
                        data-judul="Skenario B sedang berjalan"
                        data-proses="Meminta Exclusive Lock (X) pada baris lowongan #2. Jika klien lain memegang kunci, permintaan ini mengantre."
                        class="rounded-2xl bg-emerald-600 px-5 py-4 text-left text-white shadow-sm ring-1 ring-emerald-700/30 transition hover:-translate-y-0.5 hover:bg-emerald-500 hover:shadow-md focus:outline-none focus-visible:ring-4 focus-visible:ring-emerald-300 disabled:cursor-not-allowed disabled:opacity-50 disabled:hover:translate-y-0">
                    <span class="flex items-center gap-3">
                        <span class="btn-icon grid h-11 w-11 shrink-0 place-items-center rounded-xl bg-white/20">{!! $icon($ic['lock'], 'h-6 w-6') !!}</span>
                        <span class="min-w-0">
                            <span class="btn-title block font-display text-lg font-bold leading-tight">Lamar (Strict 2PL)</span>
                            <span class="btn-sub block text-sm opacity-90">Skenario B, aman dengan FOR UPDATE</span>
                        </span>
                    </span>
                </button>
            </div>

            {{-- Indikator proses: tampil saat tombol ditekan --}}
            <div id="proses" class="hidden rounded-xl border border-indigo-200 bg-indigo-50 p-4" role="status" aria-live="polite">
                <div class="flex items-center justify-between gap-3">
                    <p id="proses-judul" class="font-display text-base font-bold text-indigo-900"></p>
                    <p id="proses-timer" class="font-mono text-sm tabular-nums text-indigo-700">0.0 dtk</p>
                </div>
                <div class="relative mt-3 h-2 overflow-hidden rounded-full bg-indigo-100">
                    <div class="absolute inset-y-0 w-1/3 rounded-full bg-gradient-to-r from-indigo-400 to-indigo-600 animate-shimmer"></div>
                </div>
                <p id="proses-teks" class="mt-2 text-sm text-indigo-800"></p>
            </div>
        </form>

        <div class="mt-6 grid gap-3 sm:grid-cols-2">
            <div class="border-l-4 border-amber-400 bg-amber-50/70 py-2 pl-4 pr-3">
                <p class="font-display font-bold text-amber-900">Hasil yang diharapkan di skenario A</p>
                <p class="text-sm text-slate-600">Banyak klien membaca kuota yang sama lalu saling menimpa. Pelamar masuk lebih banyak daripada pengurangan kuota.</p>
            </div>
            <div class="border-l-4 border-emerald-500 bg-emerald-50/70 py-2 pl-4 pr-3">
                <p class="font-display font-bold text-emerald-900">Hasil yang diharapkan di skenario B</p>
                <p class="text-sm text-slate-600">Maksimal 20 pelamar masuk sesuai kuota, sisa kuota 0, dan pendaftar berikutnya ditolak otomatis.</p>
            </div>
        </div>
    </section>
    @else
    {{-- ===================== LIVE LOCK MONITORING (MODE MONITOR) ===================== --}}
    <section class="border-t border-slate-200 p-6 sm:p-8" aria-labelledby="judul-lock">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 id="judul-lock" class="font-display text-2xl font-bold text-slate-900">Kunci aktif di tabel lowongan</h2>
                <p class="mt-1 text-sm text-slate-500">Dibaca langsung dari <code class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-xs text-slate-700">performance_schema.data_locks</code></p>
            </div>
            <div class="flex gap-2">
                <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-50 px-3 py-1 text-sm font-semibold text-emerald-700 ring-1 ring-inset ring-emerald-200">
                    <span class="font-display text-lg tabular-nums">{{ $granted }}</span> GRANTED
                </span>
                <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-3 py-1 text-sm font-semibold text-amber-700 ring-1 ring-inset ring-amber-200">
                    <span class="font-display text-lg tabular-nums">{{ $waiting }}</span> WAITING
                </span>
            </div>
        </div>

        @if($lockError)
            <div class="mt-4 flex items-start gap-3 rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
                <span class="text-amber-600">{!! $icon($ic['warn'], 'h-5 w-5') !!}</span>
                <p>Data kunci tidak bisa dibaca. Beri user database akses SELECT ke <code class="font-mono">performance_schema</code>, atau jalankan kueri kunci manual di klien MySQL.</p>
            </div>
        @elseif($locks->isEmpty())
            <div class="mt-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-6 text-center">
                <p class="font-display text-lg font-bold text-slate-700">Tidak ada kunci aktif</p>
                <p class="text-sm text-slate-500">Kunci muncul selama jeda 3 detik saat klien menekan Lamar (Strict 2PL).</p>
            </div>
        @else
            <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5">Tipe</th>
                            <th class="px-4 py-2.5">Mode</th>
                            <th class="px-4 py-2.5">Status</th>
                            <th class="px-4 py-2.5">Data</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($locks as $l)
                            <tr>
                                <td class="px-4 py-2.5 font-medium text-slate-700">{{ $l->tipe_kunci }}</td>
                                <td class="px-4 py-2.5 font-mono text-slate-700">{{ $l->mode_kunci }}</td>
                                <td class="px-4 py-2.5">
                                    @if($l->status_kunci === 'GRANTED')
                                        <span class="inline-flex items-center rounded-full bg-emerald-50 px-2.5 py-0.5 text-xs font-bold text-emerald-700 ring-1 ring-inset ring-emerald-200">GRANTED</span>
                                    @else
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-amber-50 px-2.5 py-0.5 text-xs font-bold text-amber-700 ring-1 ring-inset ring-amber-200">
                                            <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-amber-500"></span>{{ $l->status_kunci }}
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-2.5 font-mono text-slate-500">{{ $l->data_kunci ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif

        {{-- Reset antar-skenario --}}
        <form method="POST" action="{{ route('flashsale.reset') }}"
              onsubmit="return confirm('Kembalikan kuota lowongan #2 ke {{ $kuotaAwal }} dan hapus semua lamaran lowongan #2?')"
              class="mt-6 flex flex-wrap items-center justify-between gap-3 rounded-xl bg-slate-50 p-4 ring-1 ring-slate-200">
            @csrf
            <p class="min-w-0 text-sm text-slate-600">Reset menjalankan <code class="font-mono text-xs">UPDATE lowongan</code> dan <code class="font-mono text-xs">DELETE FROM lamaran</code> khusus <code class="font-mono text-xs">id_lowongan = 2</code>.</p>
            <button type="submit" class="inline-flex items-center gap-2 rounded-xl bg-white px-4 py-2.5 text-sm font-semibold text-rose-600 ring-1 ring-rose-200 transition hover:bg-rose-50 focus:outline-none focus-visible:ring-4 focus-visible:ring-rose-100">
                {!! $icon($ic['reset'], 'h-4 w-4') !!} Reset skenario
            </button>
        </form>
    </section>
    @endunless

    {{-- ===================== KANDIDAT BERHASIL MASUK ===================== --}}
    <section class="border-t border-slate-200 p-6 sm:p-8" aria-labelledby="judul-pelamar">
        <div class="flex items-center justify-between gap-3">
            <h2 id="judul-pelamar" class="font-display text-2xl font-bold text-slate-900">Kandidat berhasil masuk</h2>
            <span class="rounded-full bg-slate-100 px-3 py-1 font-display text-sm font-bold tabular-nums text-slate-700 ring-1 ring-inset ring-slate-200">{{ $jumlahPelamar }} pelamar</span>
        </div>

        @if($pelamar->isEmpty())
            <div class="mt-4 rounded-xl border border-dashed border-slate-300 bg-slate-50 p-8 text-center">
                <p class="font-display text-lg font-bold text-slate-700">Belum ada pelamar masuk</p>
                <p class="text-sm text-slate-500">{{ $monitor ? 'Data akan muncul di sini begitu klien melamar.' : 'Ketik nama kamu dan tekan salah satu tombol lamar di atas.' }}</p>
            </div>
        @else
            @php $warna = ['bg-indigo-100 text-indigo-700', 'bg-emerald-100 text-emerald-700', 'bg-amber-100 text-amber-800', 'bg-rose-100 text-rose-700', 'bg-sky-100 text-sky-700']; @endphp
            <div class="mt-4 overflow-x-auto rounded-xl border border-slate-200">
                <table class="min-w-full text-left text-sm">
                    <thead class="bg-slate-50 text-xs font-semibold text-slate-500">
                        <tr>
                            <th class="px-4 py-2.5">No</th>
                            <th class="px-4 py-2.5">ID Kandidat</th>
                            <th class="px-4 py-2.5">Nama Kandidat</th>
                            <th class="px-4 py-2.5">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($pelamar as $p)
                            <tr class="{{ $loop->iteration > $kuotaAwal ? 'bg-rose-50/60' : '' }}">
                                <td class="px-4 py-3 tabular-nums text-slate-500">{{ $loop->iteration }}</td>
                                <td class="px-4 py-3 font-mono text-slate-700">{{ $p->id_kandidat }}</td>
                                <td class="px-4 py-3">
                                    <span class="flex items-center gap-3">
                                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full text-xs font-bold {{ $warna[$p->id_kandidat % count($warna)] }}">{{ mb_strtoupper(mb_substr($p->nama, 0, 1)) }}</span>
                                        <span class="font-medium text-slate-800">{{ $p->nama }}</span>
                                    </span>
                                </td>
                                <td class="px-4 py-3">
                                    <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-semibold ring-1 ring-inset {{ $p->status_lamaran === 'baru' ? 'bg-sky-50 text-sky-700 ring-sky-200' : 'bg-slate-100 text-slate-600 ring-slate-200' }}">{{ ucfirst($p->status_lamaran) }}</span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </section>

    <footer class="border-t border-slate-200 bg-slate-50 px-6 py-4 text-center text-xs text-slate-500">
        Laravel, MySQL InnoDB, dan Tailwind CSS. HRIS Kelompok BoundTech.
    </footer>
</article>
</main>

@unless($monitor)
@verbatim
<script>
    (function () {
        var form = document.getElementById('form-lamar');
        if (!form) return;

        var tombol = form.querySelectorAll('button[type="submit"]');
        var panel = document.getElementById('proses');
        var judul = document.getElementById('proses-judul');
        var teks = document.getElementById('proses-teks');
        var timer = document.getElementById('proses-timer');
        var spinner = '<svg class="h-6 w-6 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">' +
            '<circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" opacity=".25"></circle>' +
            '<path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round"></path></svg>';

        form.addEventListener('submit', function (e) {
            var dipilih = e.submitter;
            if (!dipilih) return;

            // Ditunda satu tick supaya pengiriman form sudah berjalan sebelum tombol diubah
            setTimeout(function () {
                tombol.forEach(function (b) {
                    if (b !== dipilih) b.disabled = true;
                });
                dipilih.classList.add('pointer-events-none', 'cursor-wait');
                dipilih.setAttribute('aria-busy', 'true');
                dipilih.querySelector('.btn-title').textContent = 'Memproses Transaksi...';
                dipilih.querySelector('.btn-sub').textContent = 'Menunggu jawaban server';
                dipilih.querySelector('.btn-icon').innerHTML = spinner;

                judul.textContent = dipilih.getAttribute('data-judul');
                teks.textContent = dipilih.getAttribute('data-proses');
                panel.classList.remove('hidden');

                var mulai = Date.now();
                setInterval(function () {
                    timer.textContent = ((Date.now() - mulai) / 1000).toFixed(1) + ' dtk';
                }, 100);
            }, 0);
        });

        // Tombol "Kembali" di browser: muat ulang agar tombol tidak tertinggal dalam kondisi loading
        window.addEventListener('pageshow', function (e) {
            if (e.persisted) location.reload();
        });
    })();
</script>
@endverbatim
@endunless
</body>
</html>
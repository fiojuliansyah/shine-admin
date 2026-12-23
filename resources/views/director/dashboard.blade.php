@extends('director.layouts.app')

@section('title', 'Dashboard Direksi')

@php
    $k = $stats['kpi'];
    $p = $stats['previous'];
    $json = fn ($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $nf = fn ($v, $d = 0) => number_format((float) $v, $d, ',', '.');
    $companyName = $companyId
        ? optional($companies->firstWhere('id', $companyId))->name
        : ($allowedIds === null ? 'Semua PT' : 'Semua PT yang diakses (' . $companies->count() . ')');
    $prevPeriod = $period->copy()->subMonthNoOverflow()->format('Y-m');
    $nextPeriod = $period->copy()->addMonthNoOverflow();
    $hasNext = $nextPeriod->lte(now()->startOfMonth());
    $periodUrl = fn ($ym) => request()->fullUrlWithQuery(['period' => $ym, 'refresh' => null]);

    // Perubahan vs bulan lalu. $goodWhenUp: naik = baik (hijau) atau buruk (merah)
    $delta = function ($now, $before, bool $goodWhenUp, bool $points = false) use ($nf) {
        $diff = round($now - $before, 1);
        if ($diff == 0) {
            return ['text' => 'sama', 'icon' => 'ti-minus', 'class' => 'text-muted bg-light'];
        }
        $good = ($diff > 0) === $goodWhenUp;

        return [
            'text' => ($diff > 0 ? '+' : '') . $nf($diff, $points ? 1 : 0) . ($points ? ' poin' : ''),
            'icon' => $diff > 0 ? 'ti-trending-up' : 'ti-trending-down',
            'class' => $good ? 'text-success bg-success-transparent' : 'text-danger bg-danger-transparent',
        ];
    };

    $kpis = [
        ['key' => 'active', 'label' => 'Pegawai Aktif', 'value' => $nf($k['active']), 'icon' => 'ti-users', 'tone' => 'primary',
            'delta' => $delta($k['active'], $p['active'], true), 'spark' => 'headcount',
            'hint' => 'Pegawai tanpa tanggal/status resign per ' . $stats['as_of']],
        ['key' => 'joins', 'label' => 'Pegawai Masuk', 'value' => $nf($k['joins']), 'icon' => 'ti-user-plus', 'tone' => 'success',
            'delta' => $delta($k['joins'], $p['joins'], true), 'spark' => 'joins', 'hint' => 'Tanggal masuk pada periode ini'],
        ['key' => 'resigns', 'label' => 'Pegawai Resign', 'value' => $nf($k['resigns']), 'icon' => 'ti-user-minus', 'tone' => 'danger',
            'delta' => $delta($k['resigns'], $p['resigns'], false), 'spark' => 'resigns', 'hint' => 'Tanggal resign pada periode ini'],
        ['key' => 'turnover', 'label' => 'Turnover', 'value' => $nf($k['turnover'], 1) . '%', 'icon' => 'ti-arrows-exchange', 'tone' => 'warning',
            'delta' => $delta($k['turnover'], $p['turnover'], false, true), 'spark' => 'turnover',
            'hint' => 'Resign ÷ rata-rata pegawai aktif awal & akhir periode'],
    ];

    // Insight otomatis (paling penting di atas)
    $insights = [];
    $hc = $k['active'] - $p['active'];
    $insights[] = ['icon' => $hc >= 0 ? 'ti-trending-up' : 'ti-trending-down', 'tone' => $hc >= 0 ? 'success' : 'danger',
        'text' => 'Pegawai aktif ' . ($hc >= 0 ? 'bertambah ' : 'berkurang ') . $nf(abs($hc)) . ' orang dibanding ' . $p['label'] . '.'];
    if ($k['overdue'] > 0) {
        $insights[] = ['icon' => 'ti-alert-triangle', 'tone' => 'danger', 'anchor' => '#kontrak',
            'text' => $nf($k['overdue']) . ' pegawai aktif kontraknya sudah lewat tanggal dan perlu segera diperpanjang.'];
    }
    if ($k['expiring_30'] > 0) {
        $insights[] = ['icon' => 'ti-calendar-due', 'tone' => 'warning', 'anchor' => '#kontrak',
            'text' => $nf($k['expiring_30']) . ' kontrak berakhir dalam 30 hari ke depan.'];
    }
    $tdiff = round($k['turnover'] - $p['turnover'], 1);
    if (abs($tdiff) >= 0.5) {
        $insights[] = ['icon' => 'ti-arrows-exchange', 'tone' => $tdiff > 0 ? 'danger' : 'success',
            'text' => 'Turnover ' . ($tdiff > 0 ? 'naik ' : 'turun ') . $nf(abs($tdiff), 1) . ' poin menjadi ' . $nf($k['turnover'], 1) . '%.'];
    }
    if ($stats['letters']['pending_hrd'] > 0) {
        $insights[] = ['icon' => 'ti-signature', 'tone' => 'info', 'anchor' => '#operasional',
            'text' => $nf($stats['letters']['pending_hrd']) . ' surat menunggu tanda tangan HRD.'];
    }
    $insights = array_slice($insights, 0, 4);

    $maxProject = max(array_values($stats['by_project']) ?: [1]);
    $activeTotal = max(1, $k['active']);
    $pipelineMax = max(array_values($stats['recruitment']['pipeline']) ?: [1]);
    $movementIcons = ['Mutasi' => 'ti-arrows-right-left', 'Promosi' => 'ti-trending-up', 'Demosi' => 'ti-trending-down',
        'Resign' => 'ti-logout', 'Aktif Kembali' => 'ti-user-check', 'Revisi Kontrak' => 'ti-file-pencil'];
    $demography = ['Jenis Kelamin' => $stats['gender'], 'Usia' => $stats['age'], 'Masa Kerja' => $stats['tenure']];
@endphp

@push('css')
<style>
    :root { --dir-primary: #3E6CFF; --dir-text: #101828; --dir-muted: #667085; --dir-border: #EAECF0; }
    .dir-title { font-size: 22px; font-weight: 700; color: var(--dir-text); }
    .dir-card { background: #fff; border: 1px solid var(--dir-border); border-radius: 14px; box-shadow: 0 1px 2px rgba(16,24,40,.04); }
    .dir-card-header { padding: 14px 18px; border-bottom: 1px solid var(--dir-border); display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .dir-card-header h6 { margin: 0; font-weight: 600; color: var(--dir-text); }
    .dir-card-body { padding: 16px 18px; }
    .dir-section-title { font-size: 13px; font-weight: 600; color: var(--dir-muted); text-transform: uppercase; letter-spacing: .06em; margin: 26px 0 10px; }

    .dir-toolbar { padding: 10px 12px; }
    .dir-month { display: flex; align-items: center; border: 1px solid #D0D5DD; border-radius: 8px; overflow: hidden; background: #fff; }
    .dir-month a, .dir-month span { padding: 6px 10px; color: var(--dir-text); }
    .dir-month a:hover { background: #F2F4F7; }
    .dir-month a.disabled { color: #D0D5DD; pointer-events: none; }
    .dir-month input { border: 0; border-left: 1px solid #EAECF0; border-right: 1px solid #EAECF0; padding: 5px 8px; width: 150px; }

    .dir-hero { background: linear-gradient(135deg, #3E6CFF 0%, #2A4FD6 100%); color: #fff; border-radius: 16px; padding: 20px 22px; }
    .dir-hero .hero-number { font-size: 40px; font-weight: 700; line-height: 1; }
    .dir-hero .hero-label { opacity: .85; font-size: 13px; }
    .dir-insight { display: flex; gap: 10px; align-items: flex-start; background: rgba(255,255,255,.12); border-radius: 10px; padding: 9px 12px; font-size: 13px; color: #fff; text-decoration: none; }
    .dir-insight:hover { background: rgba(255,255,255,.2); color: #fff; }
    .dir-insight .dot { width: 26px; height: 26px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; background: #fff; }

    .dir-kpi { padding: 16px 18px 6px; height: 100%; }
    .dir-kpi .kpi-top { display: flex; justify-content: space-between; align-items: center; }
    .dir-kpi .kpi-label { font-size: 13px; color: var(--dir-muted); font-weight: 500; }
    .dir-kpi .kpi-icon { width: 36px; height: 36px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; font-size: 18px; }
    .dir-kpi .kpi-value { font-size: 28px; font-weight: 700; color: var(--dir-text); margin: 6px 0 4px; }
    .dir-kpi .kpi-delta { display: inline-flex; align-items: center; gap: 3px; font-size: 12px; font-weight: 600; padding: 2px 7px; border-radius: 999px; }
    .dir-kpi .kpi-vs { font-size: 12px; color: var(--dir-muted); }

    .dir-mini { border-radius: 12px; padding: 14px 16px; height: 100%; }
    .dir-mini .mini-value { font-size: 24px; font-weight: 700; color: var(--dir-text); }
    .dir-mini .mini-label { font-size: 12.5px; color: var(--dir-muted); }

    .dir-bar-row { margin-bottom: 12px; }
    .dir-bar-row:last-child { margin-bottom: 0; }
    .dir-bar-row .bar-head { display: flex; justify-content: space-between; font-size: 13px; margin-bottom: 4px; gap: 8px; }
    .dir-bar-row .bar-head .name { color: var(--dir-text); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .dir-bar-row .bar-head .val { color: var(--dir-muted); white-space: nowrap; }
    .dir-bar { height: 8px; background: #F2F4F7; border-radius: 999px; overflow: hidden; }
    .dir-bar > span { display: block; height: 100%; border-radius: 999px; background: var(--dir-primary); }

    .dir-tabs .nav-link { font-size: 13px; padding: 5px 12px; border-radius: 8px; color: var(--dir-muted); }
    .dir-tabs .nav-link.active { background: #EEF2FF; color: var(--dir-primary); font-weight: 600; }

    .dir-table td, .dir-table th { font-size: 13px; vertical-align: middle; padding: 10px 14px; }
    .dir-table thead th { background: #F9FAFB; color: var(--dir-muted); font-weight: 500; border-bottom: 1px solid var(--dir-border); }
    .dir-chip { display: inline-block; font-size: 12px; font-weight: 600; padding: 3px 9px; border-radius: 999px; white-space: nowrap; }

    .dir-list-item { display: flex; align-items: center; justify-content: space-between; padding: 9px 0; border-bottom: 1px dashed var(--dir-border); font-size: 13px; gap: 8px; }
    .dir-list-item:last-child { border-bottom: 0; }
    .dir-list-item .ic { width: 28px; height: 28px; border-radius: 8px; background: #F2F4F7; display: inline-flex; align-items: center; justify-content: center; color: var(--dir-muted); margin-right: 8px; }

    .dir-empty { text-align: center; color: var(--dir-muted); padding: 28px 10px; font-size: 13px; }
    .dir-empty i { font-size: 30px; display: block; margin-bottom: 6px; color: #12B76A; }
    @media print { .dir-hero { -webkit-print-color-adjust: exact; print-color-adjust: exact; } .card, .dir-card { break-inside: avoid; } }
</style>
@endpush

@section('content')
    {{-- Judul & filter --}}
    <div class="d-flex flex-wrap align-items-end justify-content-between gap-3 mb-3">
        <div>
            <div class="dir-title">Ringkasan Sumber Daya Manusia</div>
            <div class="text-muted small">{{ $companyName }} &middot; {{ $period->translatedFormat('F Y') }} &middot; posisi per {{ $stats['as_of'] }}</div>
        </div>
        <form method="GET" class="dir-card dir-toolbar d-flex flex-wrap gap-2 align-items-center dir-noprint" data-loading-text="Memuat dashboard..." id="dirFilter">
            <select name="company_id" class="form-select form-select-sm" style="min-width: 210px;" onchange="this.form.requestSubmit()">
                <option value="">{{ $allowedIds === null ? 'Semua PT' : 'Semua PT yang diakses' }}</option>
                @foreach ($companies as $company)
                    <option value="{{ $company->id }}" @selected($companyId === $company->id)>{{ $company->name }}</option>
                @endforeach
            </select>
            <div class="dir-month">
                <a href="{{ $periodUrl($prevPeriod) }}" title="Bulan sebelumnya"><i class="ti ti-chevron-left"></i></a>
                <input type="month" name="period" value="{{ $period->format('Y-m') }}" max="{{ now()->format('Y-m') }}" onchange="this.form.requestSubmit()">
                <a href="{{ $hasNext ? $periodUrl($nextPeriod->format('Y-m')) : '#' }}" class="{{ $hasNext ? '' : 'disabled' }}" title="Bulan berikutnya"><i class="ti ti-chevron-right"></i></a>
            </div>
            @unless ($stats['is_current'])
                <a href="{{ $periodUrl(now()->format('Y-m')) }}" class="btn btn-sm btn-white border">Bulan ini</a>
            @endunless
            <a href="{{ request()->fullUrlWithQuery(['refresh' => 1]) }}" class="btn btn-sm btn-white border" title="Hitung ulang data"><i class="ti ti-refresh"></i></a>
            <button type="button" class="btn btn-sm btn-white border" onclick="window.print()" title="Cetak / simpan PDF"><i class="ti ti-printer"></i></button>
        </form>
    </div>

    @if ($noAccess)
        <div class="alert alert-warning"><i class="ti ti-lock me-1"></i>Akun Anda belum diberi akses ke PT mana pun. Hubungi admin untuk mengatur akses perusahaan.</div>
    @endif

    {{-- Hero: angka utama + insight --}}
    <div class="dir-hero mb-3">
        <div class="row g-3 align-items-center">
            <div class="col-lg-4">
                <div class="hero-label mb-1">Pegawai aktif</div>
                <div class="hero-number">{{ $nf($k['active']) }}</div>
                <div class="hero-label mt-2">
                    di {{ $nf($k['projects']) }} project &middot; {{ $nf($k['joins']) }} masuk, {{ $nf($k['resigns']) }} resign bulan ini
                </div>
            </div>
            <div class="col-lg-8">
                <div class="row g-2">
                    @foreach ($insights as $insight)
                        <div class="col-md-6">
                            <a href="{{ $insight['anchor'] ?? '#' }}" class="dir-insight h-100">
                                <span class="dot text-{{ $insight['tone'] }}"><i class="ti {{ $insight['icon'] }}"></i></span>
                                <span>{{ $insight['text'] }}</span>
                            </a>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- KPI --}}
    <div class="row g-3">
        @foreach ($kpis as $kpi)
            <div class="col-xl-3 col-md-6">
                <div class="dir-card dir-kpi">
                    <div class="kpi-top">
                        <span class="kpi-label" title="{{ $kpi['hint'] }}">{{ $kpi['label'] }} <i class="ti ti-info-circle text-muted"></i></span>
                        <span class="kpi-icon bg-{{ $kpi['tone'] }}-transparent text-{{ $kpi['tone'] }}"><i class="ti {{ $kpi['icon'] }}"></i></span>
                    </div>
                    <div class="kpi-value">{{ $kpi['value'] }}</div>
                    <div class="d-flex align-items-center gap-2">
                        <span class="kpi-delta {{ $kpi['delta']['class'] }}"><i class="ti {{ $kpi['delta']['icon'] }}"></i>{{ $kpi['delta']['text'] }}</span>
                        <span class="kpi-vs">vs {{ $p['label'] }}</span>
                    </div>
                    <div class="dir-spark" data-series="{{ $kpi['spark'] }}" data-tone="{{ $kpi['tone'] }}" style="height: 46px; margin: 4px -6px 0;"></div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- Tenaga kerja --}}
    <div class="dir-section-title">Tenaga Kerja</div>
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="dir-card h-100">
                <div class="dir-card-header">
                    <h6>Tren 12 Bulan</h6>
                    <small class="text-muted">klik legenda untuk menyembunyikan seri</small>
                </div>
                <div class="dir-card-body pt-2"><div id="chartTrend" style="min-height: 310px;"></div></div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="dir-card h-100">
                <div class="dir-card-header"><h6>Komposisi per PT</h6></div>
                <div class="dir-card-body">
                    @if ($stats['by_company'])
                        <div id="chartCompany" style="min-height: 220px;"></div>
                        <div class="mt-2">
                            @foreach ($stats['by_company'] as $name => $total)
                                <div class="dir-list-item">
                                    <span>{{ $name }}</span>
                                    <span><strong>{{ $nf($total) }}</strong> <span class="text-muted">({{ $nf($total / $activeTotal * 100, 1) }}%)</span></span>
                                </div>
                            @endforeach
                        </div>
                    @else
                        <div class="dir-empty"><i class="ti ti-database-off text-muted"></i>Belum ada data pegawai.</div>
                    @endif
                </div>
            </div>
        </div>
    </div>

    <div class="row g-3 mt-0">
        <div class="col-xl-6">
            <div class="dir-card h-100">
                <div class="dir-card-header">
                    <h6>Project Terbesar</h6>
                    <small class="text-muted">10 dari {{ $nf($stats['project_total']) }} project</small>
                </div>
                <div class="dir-card-body">
                    @forelse ($stats['by_project'] as $name => $total)
                        <div class="dir-bar-row">
                            <div class="bar-head">
                                <span class="name" title="{{ $name }}">{{ $loop->iteration }}. {{ $name }}</span>
                                <span class="val"><strong class="text-dark">{{ $nf($total) }}</strong> &middot; {{ $nf($total / $activeTotal * 100, 1) }}%</span>
                            </div>
                            <div class="dir-bar"><span style="width: {{ max(2, $total / $maxProject * 100) }}%"></span></div>
                        </div>
                    @empty
                        <div class="dir-empty"><i class="ti ti-database-off text-muted"></i>Belum ada data project.</div>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-xl-6">
            <div class="dir-card h-100">
                <div class="dir-card-header">
                    <h6>Demografi</h6>
                    <ul class="nav dir-tabs" role="tablist">
                        @foreach (array_keys($demography) as $i => $tab)
                            <li class="nav-item">
                                <button class="nav-link {{ $i === 0 ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#demo-{{ $i }}" type="button">{{ $tab }}</button>
                            </li>
                        @endforeach
                    </ul>
                </div>
                <div class="dir-card-body tab-content">
                    @foreach (array_values($demography) as $i => $groups)
                        @php $groupMax = max(array_values($groups) ?: [1]) ?: 1; @endphp
                        <div class="tab-pane fade {{ $i === 0 ? 'show active' : '' }}" id="demo-{{ $i }}">
                            @foreach ($groups as $label => $total)
                                <div class="dir-bar-row">
                                    <div class="bar-head">
                                        <span class="name">{{ $label }}</span>
                                        <span class="val"><strong class="text-dark">{{ $nf($total) }}</strong> &middot; {{ $nf($total / $activeTotal * 100, 1) }}%</span>
                                    </div>
                                    <div class="dir-bar"><span style="width: {{ $total ? max(2, $total / $groupMax * 100) : 0 }}%; {{ $label === 'Tidak diisi' ? 'background:#D0D5DD' : '' }}"></span></div>
                                </div>
                            @endforeach
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- Kontrak --}}
    <div class="dir-section-title" id="kontrak">Kontrak Kerja</div>
    <div class="row g-3">
        <div class="col-xl-3 col-md-4">
            <div class="row g-3">
                @foreach ([
                    ['Lewat tanggal', $k['overdue'], 'danger', 'ti-alert-triangle', 'masih aktif, perlu diperpanjang'],
                    ['Habis ≤ 30 hari', $k['expiring_30'], 'warning', 'ti-calendar-due', 'segera siapkan perpanjangan'],
                    ['Habis ≤ 60 hari', $k['expiring_60'], 'info', 'ti-calendar-time', 'termasuk yang ≤ 30 hari'],
                ] as [$label, $value, $tone, $icon, $sub])
                    <div class="col-12">
                        <div class="dir-mini bg-{{ $tone }}-transparent">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <div class="mini-value">{{ $nf($value) }}</div>
                                    <div class="mini-label fw-medium text-dark">{{ $label }}</div>
                                    <div class="mini-label">{{ $sub }}</div>
                                </div>
                                <i class="ti {{ $icon }} text-{{ $tone }}" style="font-size: 28px;"></i>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
        <div class="col-xl-9 col-md-8">
            <div class="dir-card h-100">
                <div class="dir-card-header">
                    <ul class="nav dir-tabs" role="tablist">
                        <li class="nav-item"><button class="nav-link {{ $k['overdue'] ? '' : 'active' }}" data-bs-toggle="tab" data-bs-target="#tab-expiring" type="button">
                            Akan habis <span class="badge bg-warning-transparent text-warning ms-1">{{ $nf($k['expiring_60']) }}</span></button></li>
                        <li class="nav-item"><button class="nav-link {{ $k['overdue'] ? 'active' : '' }}" data-bs-toggle="tab" data-bs-target="#tab-overdue" type="button">
                            Lewat tanggal <span class="badge bg-danger-transparent text-danger ms-1">{{ $nf($k['overdue']) }}</span></button></li>
                    </ul>
                    <small class="text-muted">10 teratas, klik nama untuk detail</small>
                </div>
                <div class="tab-content">
                    @foreach ([
                        ['tab-expiring', $stats['expiring'], ! $k['overdue'], 'Sisa waktu', 'Tidak ada kontrak yang habis dalam 60 hari.'],
                        ['tab-overdue', $stats['overdue'], (bool) $k['overdue'], 'Terlambat', 'Tidak ada kontrak yang lewat tanggal.'],
                    ] as [$id, $rows, $active, $dayLabel, $empty])
                        <div class="tab-pane fade {{ $active ? 'show active' : '' }}" id="{{ $id }}">
                            @if ($rows)
                                <div class="table-responsive">
                                    <table class="table mb-0 dir-table">
                                        <thead><tr><th>Pegawai</th><th>Project</th><th>Akhir kontrak</th><th class="text-end">{{ $dayLabel }}</th></tr></thead>
                                        <tbody>
                                            @foreach ($rows as $row)
                                                @php
                                                    $chip = $id === 'tab-overdue'
                                                        ? 'bg-danger-transparent text-danger'
                                                        : ($row['days'] <= 7 ? 'bg-danger-transparent text-danger' : ($row['days'] <= 30 ? 'bg-warning-transparent text-warning' : 'bg-light text-dark'));
                                                @endphp
                                                <tr>
                                                    <td>
                                                        <a href="{{ route('users.account', $row['id']) }}" target="_blank" class="fw-medium text-dark">{{ $row['name'] }}</a>
                                                        <div class="text-muted small">{{ $row['nik'] ?: '-' }}</div>
                                                    </td>
                                                    <td class="text-muted">{{ $row['project'] ?: '-' }}</td>
                                                    <td class="text-nowrap">{{ $row['end'] }}</td>
                                                    <td class="text-end"><span class="dir-chip {{ $chip }}">{{ $row['days'] }} hari</span></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            @else
                                <div class="dir-empty"><i class="ti ti-circle-check"></i>{{ $empty }}</div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- Rekrutmen, surat, pergerakan --}}
    <div class="dir-section-title" id="operasional">Rekrutmen &amp; Administrasi</div>
    <div class="row g-3">
        <div class="col-xl-4">
            <div class="dir-card h-100">
                <div class="dir-card-header"><h6><i class="ti ti-briefcase me-1 text-primary"></i>Rekrutmen</h6></div>
                <div class="dir-card-body">
                    <div class="row g-2 mb-3">
                        @foreach ([['Pelamar baru', $stats['recruitment']['new_applicants']], ['Diproses', $stats['recruitment']['in_process']], ['Lowongan', $stats['recruitment']['open_jobs']]] as [$label, $value])
                            <div class="col-4"><div class="dir-mini bg-light text-center p-2"><div class="mini-value" style="font-size:20px">{{ $nf($value) }}</div><div class="mini-label">{{ $label }}</div></div></div>
                        @endforeach
                    </div>
                    <div class="small text-muted mb-2">Kandidat per tahap</div>
                    @forelse ($stats['recruitment']['pipeline'] as $stage => $total)
                        <div class="dir-bar-row">
                            <div class="bar-head"><span class="name">{{ $stage }}</span><span class="val"><strong class="text-dark">{{ $nf($total) }}</strong></span></div>
                            <div class="dir-bar"><span style="width: {{ max(2, $total / $pipelineMax * 100) }}%; background:#12B76A"></span></div>
                        </div>
                    @empty
                        <div class="dir-empty py-3">Tidak ada kandidat dalam proses.</div>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="dir-card h-100">
                <div class="dir-card-header"><h6><i class="ti ti-file-text me-1 text-primary"></i>Surat</h6></div>
                <div class="dir-card-body">
                    <div class="row g-2 mb-3">
                        @foreach ([
                            ['Terbit bulan ini', $stats['letters']['issued'], 'bg-light'],
                            ['Tunggu TTD HRD', $stats['letters']['pending_hrd'], $stats['letters']['pending_hrd'] ? 'bg-warning-transparent' : 'bg-light'],
                            ['Tunggu TTD Karyawan', $stats['letters']['pending_employee'], $stats['letters']['pending_employee'] ? 'bg-warning-transparent' : 'bg-light'],
                        ] as [$label, $value, $bg])
                            <div class="col-4"><div class="dir-mini {{ $bg }} text-center p-2"><div class="mini-value" style="font-size:20px">{{ $nf($value) }}</div><div class="mini-label">{{ $label }}</div></div></div>
                        @endforeach
                    </div>
                    <div class="small text-muted mb-1">Terbit per jenis</div>
                    @forelse ($stats['letters']['by_type'] as $type => $total)
                        <div class="dir-list-item"><span>{{ $type }}</span><strong>{{ $nf($total) }}</strong></div>
                    @empty
                        <div class="dir-empty py-3">Belum ada surat terbit di periode ini.</div>
                    @endforelse
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="dir-card h-100">
                <div class="dir-card-header"><h6><i class="ti ti-arrows-exchange me-1 text-primary"></i>Pergerakan Karier</h6><small class="text-muted">bulan ini</small></div>
                <div class="dir-card-body">
                    @foreach ($stats['movements'] as $label => $total)
                        <div class="dir-list-item">
                            <span class="d-flex align-items-center"><span class="ic"><i class="ti {{ $movementIcons[$label] ?? 'ti-point' }}"></i></span>{{ $label }}</span>
                            <strong class="{{ $total ? 'text-dark' : 'text-muted' }}">{{ $nf($total) }}</strong>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    {{-- Kualitas data --}}
    <div class="dir-section-title">Kelengkapan Data Pegawai Aktif</div>
    <div class="row g-3">
        <div class="col-xl-8">
            <div class="dir-card h-100">
                <div class="dir-card-body">
                    @foreach ($stats['quality'] as $label => $missing)
                        @php
                            $complete = max(0, $k['active'] - $missing) / $activeTotal * 100;
                            $color = $complete >= 95 ? '#12B76A' : ($complete >= 80 ? '#F79009' : '#F04438');
                            $fieldName = str_replace([' tidak 16 digit', ' kosong', 'Tanpa '], ['', '', ''], $label);
                        @endphp
                        <div class="dir-bar-row">
                            <div class="bar-head">
                                <span class="name">{{ ucfirst($fieldName) }}</span>
                                <span class="val">
                                    <strong style="color: {{ $color }}">{{ $nf($complete, 1) }}% lengkap</strong>
                                    @if ($missing) &middot; {{ $nf($missing) }} {{ strtolower($label) }} @endif
                                </span>
                            </div>
                            <div class="dir-bar"><span style="width: {{ $complete }}%; background: {{ $color }}"></span></div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
        <div class="col-xl-4">
            <div class="dir-card h-100">
                <div class="dir-card-header"><h6><i class="ti ti-activity me-1 text-primary"></i>Operasional Sistem</h6></div>
                <div class="dir-card-body">
                    @foreach ([
                        ['Data import perlu ditinjau', $stats['operations']['data_conflicts'], 'ti-arrows-diff', 'warning'],
                        ['Tiket support terbuka', $stats['operations']['open_tickets'], 'ti-lifebuoy', 'primary'],
                        ['Bug belum selesai', $stats['operations']['open_bugs'], 'ti-bug', 'danger'],
                    ] as [$label, $value, $icon, $tone])
                        <div class="dir-list-item">
                            <span class="d-flex align-items-center"><span class="ic"><i class="ti {{ $icon }}"></i></span>{{ $label }}</span>
                            <span class="dir-chip {{ $value ? 'bg-' . $tone . '-transparent text-' . $tone : 'bg-light text-muted' }}">{{ $nf($value) }}</span>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </div>

    <div class="text-muted small mt-4 dir-noprint d-flex flex-wrap justify-content-between gap-2">
        <span>Akun App Administrator tidak dihitung. Pegawai dengan tanggal kosong tidak masuk tren dan tercatat di Kelengkapan Data.</span>
        <span>Diperbarui {{ $stats['generated_at'] }} &middot; data disimpan sementara 10 menit</span>
    </div>
@endsection

@push('js')
<script src="/admin/assets/plugins/apexchart/apexcharts.min.js"></script>
<script>
    (function () {
        if (!window.ApexCharts) return;
        var C = { primary: '#3E6CFF', success: '#12B76A', danger: '#F04438', warning: '#F79009', info: '#0BA5EC', gray: '#98A2B3' };
        var fmt = function (v) { return Number(v || 0).toLocaleString('id-ID'); };
        var trend = {!! $json($stats['trend']) !!};

        // Turnover per bulan = resign ÷ rata-rata pegawai aktif (bulan lalu & bulan ini)
        trend.turnover = trend.resigns.map(function (r, i) {
            var prev = i > 0 ? trend.headcount[i - 1] : trend.headcount[i];
            var avg = Math.max(1, (prev + trend.headcount[i]) / 2);
            return Math.round(r / avg * 1000) / 10;
        });

        function chart(el, options) { if (el) new ApexCharts(el, options).render(); }

        // Grafik mini di kartu KPI
        document.querySelectorAll('.dir-spark').forEach(function (el) {
            var key = el.dataset.series, color = C[el.dataset.tone] || C.primary;
            chart(el, {
                chart: { type: 'area', height: 46, sparkline: { enabled: true }, animations: { enabled: false } },
                series: [{ name: key === 'turnover' ? 'Turnover %' : 'Jumlah', data: trend[key] }],
                stroke: { width: 2, curve: 'smooth' }, colors: [color],
                fill: { type: 'gradient', gradient: { opacityFrom: .35, opacityTo: 0 } },
                xaxis: { categories: trend.labels },
                tooltip: { x: { show: true }, y: { formatter: function (v) { return key === 'turnover' ? v + '%' : fmt(v); } }, marker: { show: false } }
            });
        });

        chart(document.getElementById('chartTrend'), {
            chart: { type: 'line', height: 310, fontFamily: 'inherit', toolbar: { show: false } },
            series: [
                { name: 'Pegawai aktif', type: 'area', data: trend.headcount },
                { name: 'Masuk', type: 'column', data: trend.joins },
                { name: 'Resign', type: 'column', data: trend.resigns }
            ],
            colors: [C.primary, C.success, C.danger],
            stroke: { width: [3, 0, 0], curve: 'smooth' },
            fill: { type: ['gradient', 'solid', 'solid'], gradient: { opacityFrom: .25, opacityTo: 0 } },
            plotOptions: { bar: { columnWidth: '42%', borderRadius: 4 } },
            dataLabels: { enabled: false },
            grid: { borderColor: '#EAECF0', strokeDashArray: 4 },
            xaxis: { categories: trend.labels, axisBorder: { show: false }, axisTicks: { show: false } },
            yaxis: [
                { seriesName: 'Pegawai aktif', labels: { formatter: fmt }, title: { text: 'Pegawai aktif', style: { color: '#667085', fontWeight: 500 } } },
                { seriesName: 'Masuk', opposite: true, labels: { formatter: fmt }, title: { text: 'Masuk / Resign', style: { color: '#667085', fontWeight: 500 } } },
                { seriesName: 'Masuk', show: false }
            ],
            legend: { position: 'top', horizontalAlign: 'left' },
            tooltip: { shared: true, intersect: false, y: { formatter: fmt } }
        });

        var byCompany = {!! $json($stats['by_company']) !!};
        chart(document.getElementById('chartCompany'), {
            chart: { type: 'donut', height: 220, fontFamily: 'inherit' },
            series: Object.values(byCompany), labels: Object.keys(byCompany),
            colors: [C.primary, C.success, C.warning, C.info, '#7A5AF8', C.danger, C.gray],
            legend: { show: false }, dataLabels: { enabled: false }, stroke: { width: 2 },
            plotOptions: { pie: { donut: { size: '72%', labels: { show: true,
                value: { fontSize: '20px', fontWeight: 700, formatter: fmt },
                total: { show: true, label: 'Total aktif', formatter: function (w) { return fmt(w.globals.seriesTotals.reduce(function (a, b) { return a + b; }, 0)); } } } } } },
            tooltip: { y: { formatter: fmt } }
        });
    })();
</script>
@endpush

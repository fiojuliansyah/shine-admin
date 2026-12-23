@extends('admin.layouts.main')

@php
    $k = $stats['kpi'];
    $json = fn ($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
    $companyName = $companyId ? optional($companies->firstWhere('id', $companyId))->name : 'Semua PT';
    $delta = $k['active'] - $k['opening'];
@endphp

@push('css')
<style>
    .dir-kpi .card-body { padding: 1rem 1.1rem; }
    .dir-kpi .kpi-label { font-size: 12px; color: #667085; text-transform: uppercase; letter-spacing: .03em; }
    .dir-kpi .kpi-value { font-size: 26px; font-weight: 700; color: #101828; line-height: 1.2; }
    .dir-kpi .kpi-sub { font-size: 12px; color: #667085; }
    .dir-kpi .kpi-icon { width: 40px; height: 40px; border-radius: 10px; display: inline-flex; align-items: center; justify-content: center; font-size: 20px; }
    .dir-stat { display: flex; justify-content: space-between; padding: .45rem 0; border-bottom: 1px dashed #EAECF0; font-size: 13px; }
    .dir-stat:last-child { border-bottom: 0; }
    .dir-table td, .dir-table th { font-size: 12.5px; vertical-align: middle; }
    @media print {
        .sidebar, .header, .dir-noprint { display: none !important; }
        .page-wrapper { margin: 0 !important; padding: 0 !important; }
        .card { break-inside: avoid; }
    }
</style>
@endpush

@section('content')
<div class="page-wrapper">
    <div class="content">

        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">Dashboard Direksi</h2>
                <p class="text-muted mb-0">
                    {{ $companyName }} &middot; periode {{ $period->translatedFormat('F Y') }}
                    &middot; posisi per {{ $stats['as_of'] }}
                </p>
            </div>
            <form method="GET" class="d-flex flex-wrap gap-2 align-items-center mb-2 dir-noprint" data-loading-text="Memuat dashboard...">
                <select name="company_id" class="form-select" style="min-width: 220px;">
                    <option value="">Semua PT</option>
                    @foreach ($companies as $company)
                        <option value="{{ $company->id }}" @selected($companyId === $company->id)>{{ $company->name }}</option>
                    @endforeach
                </select>
                <input type="month" name="period" class="form-control" value="{{ $period->format('Y-m') }}" max="{{ now()->format('Y-m') }}" style="width: 170px;">
                <button type="submit" class="btn btn-primary"><i class="ti ti-filter me-1"></i>Tampilkan</button>
                <a href="{{ request()->fullUrlWithQuery(['refresh' => 1]) }}" class="btn btn-white border" title="Hitung ulang (data di-cache 10 menit)"><i class="ti ti-refresh"></i></a>
                <button type="button" class="btn btn-white border" onclick="window.print()" title="Cetak"><i class="ti ti-printer"></i></button>
            </form>
        </div>

        {{-- KPI --}}
        <div class="row dir-kpi">
            @foreach ([
                ['Pegawai Aktif', number_format($k['active']), ($delta >= 0 ? '+' : '') . number_format($delta) . ' dari awal bulan', 'ti-users', 'bg-primary-transparent text-primary'],
                ['Pegawai Masuk', number_format($k['joins']), 'periode ini', 'ti-user-plus', 'bg-success-transparent text-success'],
                ['Pegawai Resign', number_format($k['resigns']), 'periode ini', 'ti-user-minus', 'bg-danger-transparent text-danger'],
                ['Turnover', $k['turnover'] . '%', 'resign / rata-rata pegawai', 'ti-arrows-exchange', 'bg-warning-transparent text-warning'],
                ['Kontrak Habis ≤ 30 hr', number_format($k['expiring_30']), number_format($k['expiring_60']) . ' dalam 60 hari', 'ti-calendar-due', 'bg-info-transparent text-info'],
                ['Kontrak Lewat Tanggal', number_format($k['overdue']), 'masih aktif, perlu diperpanjang', 'ti-alert-triangle', 'bg-danger-transparent text-danger'],
            ] as [$label, $value, $sub, $icon, $badge])
                <div class="col-xl-2 col-md-4 col-6 d-flex">
                    <div class="card flex-fill">
                        <div class="card-body">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <span class="kpi-label">{{ $label }}</span>
                                <span class="kpi-icon {{ $badge }}"><i class="ti {{ $icon }}"></i></span>
                            </div>
                            <div class="kpi-value">{{ $value }}</div>
                            <div class="kpi-sub">{{ $sub }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Tren & komposisi PT --}}
        <div class="row">
            <div class="col-xl-8 d-flex">
                <div class="card flex-fill">
                    <div class="card-header"><h5 class="mb-0">Tren Tenaga Kerja 12 Bulan</h5></div>
                    <div class="card-body"><div id="chartTrend" style="min-height: 320px;"></div></div>
                </div>
            </div>
            <div class="col-xl-4 d-flex">
                <div class="card flex-fill">
                    <div class="card-header"><h5 class="mb-0">Pegawai Aktif per PT</h5></div>
                    <div class="card-body">
                        @if ($stats['by_company'])
                            <div id="chartCompany" style="min-height: 300px;"></div>
                        @else
                            <p class="text-muted text-center my-5">Belum ada data.</p>
                        @endif
                    </div>
                </div>
            </div>
        </div>

        {{-- Project & demografi --}}
        <div class="row">
            <div class="col-xl-6 d-flex">
                <div class="card flex-fill">
                    <div class="card-header d-flex justify-content-between">
                        <h5 class="mb-0">10 Project Terbesar</h5>
                        <small class="text-muted">dari {{ number_format($stats['project_total']) }} project</small>
                    </div>
                    <div class="card-body"><div id="chartProject" style="min-height: 340px;"></div></div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6 d-flex">
                <div class="card flex-fill">
                    <div class="card-header"><h5 class="mb-0">Jenis Kelamin & Usia</h5></div>
                    <div class="card-body">
                        <div id="chartGender" style="min-height: 220px;"></div>
                        <div class="small text-muted mt-2 mb-1">Kelompok usia</div>
                        @foreach ($stats['age'] as $group => $total)
                            <div class="dir-stat"><span>{{ $group }} {{ $group !== 'Tidak diisi' ? 'tahun' : '' }}</span><span>{{ number_format($total) }}</span></div>
                        @endforeach
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6 d-flex">
                <div class="card flex-fill">
                    <div class="card-header"><h5 class="mb-0">Masa Kerja</h5></div>
                    <div class="card-body"><div id="chartTenure" style="min-height: 260px;"></div></div>
                </div>
            </div>
        </div>

        {{-- Kontrak --}}
        <div class="row">
            @foreach ([
                ['Kontrak Akan Habis (≤ 60 hari)', $stats['expiring'], 'Sisa', 'text-warning', 'Tidak ada kontrak yang habis dalam 60 hari.'],
                ['Kontrak Lewat Tanggal (masih aktif)', $stats['overdue'], 'Lewat', 'text-danger', 'Tidak ada kontrak yang lewat tanggal.'],
            ] as [$title, $rows, $dayLabel, $dayClass, $empty])
                <div class="col-xl-6 d-flex">
                    <div class="card flex-fill">
                        <div class="card-header"><h5 class="mb-0">{{ $title }}</h5></div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-hover mb-0 dir-table">
                                    <thead class="thead-light">
                                        <tr><th>Nama</th><th>Project</th><th>Akhir Kontrak</th><th class="text-end">{{ $dayLabel }}</th></tr>
                                    </thead>
                                    <tbody>
                                        @forelse ($rows as $row)
                                            <tr>
                                                <td>
                                                    <a href="{{ route('users.account', $row['id']) }}" target="_blank" class="fw-medium">{{ $row['name'] }}</a>
                                                    <div class="text-muted small">{{ $row['nik'] ?: '-' }}</div>
                                                </td>
                                                <td>{{ $row['project'] ?: '-' }}</td>
                                                <td class="text-nowrap">{{ $row['end'] }}</td>
                                                <td class="text-end fw-semibold {{ $dayClass }} text-nowrap">{{ $row['days'] }} hari</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="4" class="text-center text-muted py-4">{{ $empty }}</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- Rekrutmen, surat, pergerakan, operasional --}}
        <div class="row">
            <div class="col-xl-3 col-md-6 d-flex">
                <div class="card flex-fill">
                    <div class="card-header"><h5 class="mb-0"><i class="ti ti-briefcase me-1 text-primary"></i>Rekrutmen</h5></div>
                    <div class="card-body">
                        <div class="dir-stat"><span>Pelamar baru (periode)</span><strong>{{ number_format($stats['recruitment']['new_applicants']) }}</strong></div>
                        <div class="dir-stat"><span>Sedang diproses</span><strong>{{ number_format($stats['recruitment']['in_process']) }}</strong></div>
                        <div class="dir-stat"><span>Lowongan</span><strong>{{ number_format($stats['recruitment']['open_jobs']) }}</strong></div>
                        @if ($stats['recruitment']['pipeline'])
                            <div class="small text-muted mt-3 mb-1">Per tahap</div>
                            @foreach ($stats['recruitment']['pipeline'] as $stage => $total)
                                <div class="dir-stat"><span>{{ $stage }}</span><span>{{ number_format($total) }}</span></div>
                            @endforeach
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6 d-flex">
                <div class="card flex-fill">
                    <div class="card-header"><h5 class="mb-0"><i class="ti ti-file-text me-1 text-primary"></i>Surat</h5></div>
                    <div class="card-body">
                        <div class="dir-stat"><span>Terbit (periode)</span><strong>{{ number_format($stats['letters']['issued']) }}</strong></div>
                        <div class="dir-stat"><span>Menunggu TTD HRD</span><strong class="{{ $stats['letters']['pending_hrd'] ? 'text-warning' : '' }}">{{ number_format($stats['letters']['pending_hrd']) }}</strong></div>
                        <div class="dir-stat"><span>Menunggu TTD Karyawan</span><strong class="{{ $stats['letters']['pending_employee'] ? 'text-warning' : '' }}">{{ number_format($stats['letters']['pending_employee']) }}</strong></div>
                        @if ($stats['letters']['by_type'])
                            <div class="small text-muted mt-3 mb-1">Terbit per jenis</div>
                            @foreach ($stats['letters']['by_type'] as $type => $total)
                                <div class="dir-stat"><span>{{ $type }}</span><span>{{ number_format($total) }}</span></div>
                            @endforeach
                        @endif
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6 d-flex">
                <div class="card flex-fill">
                    <div class="card-header"><h5 class="mb-0"><i class="ti ti-arrows-exchange me-1 text-primary"></i>Pergerakan Karier</h5></div>
                    <div class="card-body">
                        @foreach ($stats['movements'] as $label => $total)
                            <div class="dir-stat"><span>{{ $label }}</span><strong>{{ number_format($total) }}</strong></div>
                        @endforeach
                        <div class="small text-muted mt-2">Tercatat di Riwayat Karier pada periode ini.</div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6 d-flex">
                <div class="card flex-fill">
                    <div class="card-header"><h5 class="mb-0"><i class="ti ti-shield-check me-1 text-primary"></i>Kualitas Data & Operasional</h5></div>
                    <div class="card-body">
                        @foreach ($stats['quality'] as $label => $total)
                            <div class="dir-stat">
                                <span>{{ $label }}</span>
                                <strong class="{{ $total ? 'text-danger' : 'text-success' }}">{{ number_format($total) }}</strong>
                            </div>
                        @endforeach
                        <div class="dir-stat">
                            <a href="{{ route('data-validations.index') }}">Data import perlu ditinjau</a>
                            <strong class="{{ $stats['operations']['data_conflicts'] ? 'text-warning' : '' }}">{{ number_format($stats['operations']['data_conflicts']) }}</strong>
                        </div>
                        <div class="dir-stat">
                            <a href="{{ route('support-tickets.index') }}">Tiket support terbuka</a>
                            <strong>{{ number_format($stats['operations']['open_tickets']) }}</strong>
                        </div>
                        <div class="dir-stat">
                            <span>Bug terkonfirmasi belum selesai</span>
                            <strong class="{{ $stats['operations']['open_bugs'] ? 'text-danger' : '' }}">{{ number_format($stats['operations']['open_bugs']) }}</strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <p class="text-muted small dir-noprint">
            Pegawai aktif = pegawai tanpa tanggal/status resign pada tanggal posisi. Turnover = resign periode ini ÷ rata-rata pegawai aktif
            (awal & akhir periode). Akun App Administrator tidak dihitung. Data di-cache 10 menit; klik <i class="ti ti-refresh"></i> untuk menghitung ulang.
        </p>
    </div>
</div>
@endsection

@push('js')
<script src="/admin/assets/plugins/apexchart/apexcharts.min.js"></script>
<script>
    (function () {
        if (!window.ApexCharts) return;
        var C = { primary: '#3E6CFF', success: '#12B76A', danger: '#F04438', warning: '#F79009', info: '#0BA5EC', gray: '#98A2B3' };
        var palette = [C.primary, C.success, C.warning, C.info, C.danger, '#7A5AF8', C.gray];
        var base = { chart: { fontFamily: 'inherit', toolbar: { show: false } }, dataLabels: { enabled: false } };
        var fmt = function (v) { return Number(v || 0).toLocaleString('id-ID'); };
        function render(id, options) {
            var el = document.getElementById(id);
            if (el) new ApexCharts(el, Object.assign({}, base, options, { chart: Object.assign({}, base.chart, options.chart) })).render();
        }

        var trend = {!! $json($stats['trend']) !!};
        render('chartTrend', {
            chart: { type: 'line', height: 320, stacked: false },
            series: [
                { name: 'Pegawai aktif', type: 'line', data: trend.headcount },
                { name: 'Masuk', type: 'column', data: trend.joins },
                { name: 'Resign', type: 'column', data: trend.resigns }
            ],
            colors: [C.primary, C.success, C.danger],
            stroke: { width: [3, 0, 0], curve: 'smooth' },
            plotOptions: { bar: { columnWidth: '45%', borderRadius: 3 } },
            xaxis: { categories: trend.labels },
            // Masuk & Resign berbagi sumbu kanan (seriesName menautkan seri ke sumbu)
            yaxis: [
                { seriesName: 'Pegawai aktif', title: { text: 'Pegawai aktif' }, labels: { formatter: fmt } },
                { seriesName: 'Masuk', opposite: true, title: { text: 'Masuk / Resign' }, labels: { formatter: fmt } },
                { seriesName: 'Masuk', show: false }
            ],
            legend: { position: 'top' },
            tooltip: { shared: true, y: { formatter: fmt } }
        });

        var byCompany = {!! $json($stats['by_company']) !!};
        render('chartCompany', {
            chart: { type: 'donut', height: 300 },
            series: Object.values(byCompany), labels: Object.keys(byCompany), colors: palette,
            legend: { position: 'bottom' },
            plotOptions: { pie: { donut: { labels: { show: true, total: { show: true, label: 'Total', formatter: function (w) { return fmt(w.globals.seriesTotals.reduce(function (a, b) { return a + b; }, 0)); } } } } } },
            tooltip: { y: { formatter: fmt } }
        });

        var byProject = {!! $json($stats['by_project']) !!};
        render('chartProject', {
            chart: { type: 'bar', height: 340 },
            series: [{ name: 'Pegawai aktif', data: Object.values(byProject) }],
            xaxis: { categories: Object.keys(byProject), labels: { formatter: fmt } },
            plotOptions: { bar: { horizontal: true, borderRadius: 3, barHeight: '65%' } },
            colors: [C.primary],
            dataLabels: { enabled: true, formatter: fmt, style: { fontSize: '11px' } },
            tooltip: { y: { formatter: fmt } }
        });

        var gender = {!! $json($stats['gender']) !!};
        render('chartGender', {
            chart: { type: 'pie', height: 220 },
            series: Object.values(gender), labels: Object.keys(gender), colors: [C.primary, '#F670C7', C.gray],
            legend: { position: 'bottom' }, tooltip: { y: { formatter: fmt } }
        });

        var tenure = {!! $json($stats['tenure']) !!};
        render('chartTenure', {
            chart: { type: 'bar', height: 260 },
            series: [{ name: 'Pegawai', data: Object.values(tenure) }],
            xaxis: { categories: Object.keys(tenure) },
            plotOptions: { bar: { borderRadius: 3, columnWidth: '55%', distributed: true } },
            colors: [C.info, C.primary, C.success, C.warning, C.gray],
            legend: { show: false }, tooltip: { y: { formatter: fmt } }
        });
    })();
</script>
@endpush

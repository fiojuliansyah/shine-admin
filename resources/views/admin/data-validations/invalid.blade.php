@extends('admin.layouts.main')

@php
    use App\Models\DataConflict;

    $isPending = $conflict->status === 'pending';
    // Kelompok kolom agar form mudah diisi
    $groups = [
        'Data Utama (wajib)' => ['status', 'pt', 'nik_karyawan', 'nama', 'email', 'jabatan', 'project', 'no_nik_ktp'],
        'Data Pribadi' => ['handphone', 'nama_ibu_kandung', 'tempat_lahir', 'tanggal_lahir', 'jenis_kelamin', 'agama', 'status_pernikahan', 'no_npwp', 'no_kk', 'alamat_ktp'],
        'Kepegawaian' => ['area_wilayah', 'manager', 'join_date', 'end_date', 'tgl_mutasi', 'tgl_resign', 'keterangan'],
        'Rekening & BPJS' => ['no_rekening', 'nama_bank', 'nama_rekenig', 'no_bpjs_tk', 'no_bpjs_kes'],
    ];
    $hints = [
        'pt' => 'Kode perusahaan, mis. CMAJ / IJI',
        'no_nik_ktp' => '16 digit angka',
        'no_kk' => 'Kosong atau 16 digit angka',
        'status' => 'ACTIVE / RESIGN',
        'tanggal_lahir' => 'DD-MM-YYYY', 'join_date' => 'DD-MM-YYYY', 'end_date' => 'DD-MM-YYYY',
        'tgl_mutasi' => 'DD-MM-YYYY', 'tgl_resign' => 'DD-MM-YYYY',
    ];
@endphp

@section('content')
<div class="page-wrapper">
    <div class="content">

        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">Perbaiki Data Import</h2>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="ti ti-smart-home"></i></a></li>
                        <li class="breadcrumb-item"><a href="{{ route('data-validations.index') }}">Validasi Data</a></li>
                        <li class="breadcrumb-item active">{{ $conflict->employee_name ?: 'Baris ' . $conflict->row_number }}</li>
                    </ol>
                </nav>
            </div>
            <a href="{{ route('data-validations.index') }}" class="btn btn-outline-secondary mb-2"><i class="ti ti-arrow-left me-1"></i>Kembali</a>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="d-flex flex-wrap justify-content-between gap-2 mb-2">
                    <div>
                        <span class="badge bg-danger-transparent text-danger">{{ $conflict->type_label }}</span>
                        <span class="badge {{ $conflict->status_badge }}">{{ $conflict->status_label }}</span>
                    </div>
                    <small class="text-muted">{{ $conflict->file_name }} &middot; baris {{ $conflict->row_number }} &middot; {{ $conflict->created_at->format('d-m-Y H:i') }}</small>
                </div>
                @if ($rowErrors)
                    <div class="alert alert-danger mb-0 small">
                        <div class="fw-semibold mb-1"><i class="ti ti-alert-circle me-1"></i>{{ count($rowErrors) }} kesalahan:</div>
                        <ul class="mb-0 ps-3">
                            @foreach ($rowErrors as $error)
                                <li><strong>{{ $error['field'] }}</strong>: {{ $error['message'] }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if (! $isPending)
                    <div class="alert alert-light border small mt-2 mb-0">
                        {{ DataConflict::RESOLUTIONS[$conflict->resolution] ?? $conflict->resolution }}
                        oleh {{ $conflict->resolver?->name ?? '-' }}, {{ $conflict->resolved_at?->format('d-m-Y H:i') }}.
                        {{ $conflict->resolution_note }}
                    </div>
                @endif
            </div>
        </div>

        <form action="{{ route('data-validations.resolve', $conflict) }}" method="POST" id="invalidForm" data-loading-text="Memvalidasi ulang...">
            @csrf
            <input type="hidden" name="action" id="invalidAction" value="revalidate">

            @foreach ($groups as $title => $keys)
                <div class="card">
                    <div class="card-header"><h6 class="mb-0">{{ $title }}</h6></div>
                    <div class="card-body">
                        <div class="row">
                            @foreach ($keys as $key)
                                @php $hasError = in_array($key, $errorFields, true); @endphp
                                <div class="{{ in_array($key, ['alamat_ktp', 'keterangan'], true) ? 'col-12' : 'col-md-4 col-lg-3' }} mb-3">
                                    <label class="form-label small mb-1 {{ $hasError ? 'text-danger fw-semibold' : '' }}">
                                        {{ $fields[$key] ?? $key }}
                                        @if ($hasError)<i class="ti ti-alert-circle"></i>@endif
                                    </label>
                                    <input type="text" name="data[{{ $key }}]" class="form-control form-control-sm {{ $hasError ? 'is-invalid' : '' }}"
                                        value="{{ old('data.' . $key, $data[$key] ?? '') }}" @disabled(! $isPending)
                                        placeholder="{{ $hints[$key] ?? '' }}">
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endforeach

            @if ($isPending)
                <div class="card">
                    <div class="card-body d-flex flex-wrap gap-2 align-items-end">
                        <div class="flex-grow-1">
                            <label class="form-label small mb-1">Catatan (opsional)</label>
                            <input type="text" name="note" class="form-control" value="{{ old('note') }}" placeholder="Mis. NIK KTP dikonfirmasi dari fotokopi KTP">
                        </div>
                        <button type="button" class="btn btn-light" id="ignoreBtn"><i class="ti ti-eye-off me-1"></i>Abaikan</button>
                        <button type="submit" class="btn btn-primary"><i class="ti ti-check me-1"></i>Validasi Ulang &amp; Import</button>
                    </div>
                </div>
            @endif
        </form>
    </div>
</div>
@endsection

@push('js')
<script>
    (function () {
        var btn = document.getElementById('ignoreBtn');
        if (!btn) return;
        btn.addEventListener('click', function () {
            AppDialog.confirm({
                title: 'Abaikan Baris',
                message: 'Baris ini tidak akan diimport dan ditandai diabaikan. Lanjutkan?',
                confirmText: 'Ya, Abaikan'
            }).then(function (ok) {
                if (!ok) return;
                var form = document.getElementById('invalidForm');
                document.getElementById('invalidAction').value = 'ignore';
                form.requestSubmit ? form.requestSubmit() : form.submit();
            });
        });
    })();
</script>
@endpush

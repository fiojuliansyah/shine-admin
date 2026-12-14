@extends('admin.layouts.main')

@php
    use App\Models\DataConflict;

    $emailAcc = $accounts['email'];
    $nikAcc = $accounts['nik'];
    $norm = fn ($v) => preg_replace('/[^A-Z0-9@.]/', '', mb_strtoupper((string) $v));
    $samePerson = fn ($acc) => $acc && (
        $norm($acc['Nama']) === $norm($row['Nama'])
        || ($acc['NIK KTP'] && $acc['NIK KTP'] === $row['NIK KTP'])
    );

    // Rekomendasi penyelesaian
    $recommend = match (true) {
        $emailAcc && $nikAcc && $samePerson($emailAcc) && $samePerson($nikAcc) => 'merge',
        $emailAcc && $nikAcc && $samePerson($emailAcc) => 'release_nik',
        $emailAcc && $nikAcc && $samePerson($nikAcc) => 'apply_nik_user',
        default => 'apply_new',
    };
    $isPending = $conflict->status === 'pending';
    $editable = ['Nama' => 'name', 'Email' => 'email', 'NIK Karyawan' => 'employee_nik', 'NIK KTP' => 'nik_ktp', 'No HP' => 'phone'];
@endphp

@section('content')
<div class="page-wrapper">
    <div class="content">

        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">Tinjau Data Bentrok</h2>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="ti ti-smart-home"></i></a></li>
                        <li class="breadcrumb-item"><a href="{{ route('data-validations.index') }}">Validasi Data</a></li>
                        <li class="breadcrumb-item active">{{ $conflict->employee_name }}</li>
                    </ol>
                </nav>
            </div>
            <a href="{{ route('data-validations.index') }}" class="btn btn-outline-secondary mb-2"><i class="ti ti-arrow-left me-1"></i>Kembali</a>
        </div>

        <div class="card">
            <div class="card-body d-flex flex-wrap gap-3 align-items-center justify-content-between">
                <div>
                    <span class="badge bg-warning-transparent text-warning mb-1">{{ $conflict->type_label }}</span>
                    <span class="badge {{ $conflict->status_badge }} mb-1">{{ $conflict->status_label }}</span>
                    <div class="text-dark">{{ $conflict->message }}</div>
                </div>
                <div class="small text-muted text-end">
                    {{ $conflict->file_name }} &middot; baris {{ $conflict->row_number }}<br>
                    diimport {{ $conflict->created_at->format('d-m-Y H:i') }}
                </div>
            </div>
        </div>

        <form action="{{ route('data-validations.resolve', $conflict) }}" method="POST" id="resolveForm"
            data-loading-text="Menerapkan data...">
            @csrf
            <div class="row">
                {{-- Sandingan --}}
                <div class="col-xl-8">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <h5 class="mb-0"><i class="ti ti-arrows-diff me-1"></i>Sandingan Data</h5>
                            <small class="text-muted">
                                <span class="badge bg-warning-transparent text-warning">berbeda</span>
                                <span class="badge bg-success-transparent text-success">sama</span>
                            </small>
                        </div>
                        <div class="card-body p-0">
                            <div class="table-responsive">
                                <table class="table table-bordered mb-0 align-middle" style="font-size: 13px;">
                                    <thead class="thead-light">
                                        <tr>
                                            <th style="width: 140px;">Kolom</th>
                                            <th class="bg-primary-transparent">Data File <small class="fw-normal">(bisa diubah)</small></th>
                                            <th>Akun Pemilik Email</th>
                                            <th>Akun Pemilik NIK</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach ($row as $label => $fileValue)
                                            <tr>
                                                <td class="fw-medium text-muted">{{ $label }}</td>
                                                <td class="bg-primary-transparent">
                                                    @if (isset($editable[$label]) && $isPending)
                                                        <input type="text" name="{{ $editable[$label] }}" class="form-control form-control-sm"
                                                            value="{{ old($editable[$label], $fileValue) }}" {{ $label === 'No HP' ? '' : 'required' }}>
                                                    @else
                                                        {{ $fileValue !== '' ? $fileValue : '—' }}
                                                    @endif
                                                </td>
                                                @foreach ([$emailAcc, $nikAcc] as $acc)
                                                    @if (! $acc)
                                                        <td class="text-muted text-center">—</td>
                                                    @else
                                                        @php
                                                            $value = (string) ($acc[$label] ?? '');
                                                            $comparable = $fileValue !== '' && $value !== '';
                                                            $same = $comparable && $norm($value) === $norm($fileValue);
                                                        @endphp
                                                        <td class="{{ $comparable ? ($same ? 'bg-success-transparent' : 'bg-warning-transparent') : '' }}">
                                                            {{ $value !== '' ? $value : '—' }}
                                                        </td>
                                                    @endif
                                                @endforeach
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Penyelesaian --}}
                <div class="col-xl-4">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Penyelesaian</h5></div>
                        <div class="card-body">
                            @if (! $isPending)
                                <p class="mb-1"><strong>{{ DataConflict::RESOLUTIONS[$conflict->resolution] ?? $conflict->resolution }}</strong></p>
                                <p class="small text-muted mb-1">oleh {{ $conflict->resolver?->name ?? '-' }}, {{ $conflict->resolved_at?->format('d-m-Y H:i') }}</p>
                                @if ($conflict->resolution_note)
                                    <p class="small mb-0">{{ $conflict->resolution_note }}</p>
                                @endif
                            @else
                                @php
                                    $options = [
                                        'merge' => ['Gabungkan akun', 'Orang yang sama punya 2 akun. Semua data akun pemilik email (lamaran, dokumen, login) dipindah ke akun pemilik NIK, lalu data file diterapkan. Akun pemilik email dihapus.', $emailAcc && $nikAcc],
                                        'release_nik' => ['Lepaskan NIK dari akun pemilik NIK', 'NIK Karyawan milik orang lain di sistem (salah pasang). NIK dikosongkan dari akun tersebut, lalu data file diterapkan.', (bool) $nikAcc],
                                        'apply_email_user' => ['Terapkan ke akun pemilik email', 'Perbarui akun pemilik email dengan data file.', (bool) $emailAcc],
                                        'apply_nik_user' => ['Terapkan ke akun pemilik NIK', 'Perbarui akun pemilik NIK dengan data file (ubah email di kolom Data File bila email dipakai akun lain).', (bool) $nikAcc],
                                        'apply_new' => ['Buat akun baru', 'Buat akun pegawai baru dari data file (email & NIK di Data File harus belum dipakai).', true],
                                        'ignore' => ['Abaikan', 'Tidak ada perubahan data. Tandai bentrok ini selesai ditinjau.', true],
                                    ];
                                @endphp
                                @foreach ($options as $value => [$title, $desc, $available])
                                    @continue(! $available)
                                    <label class="d-flex gap-2 border rounded p-2 mb-2 {{ $recommend === $value ? 'border-primary' : '' }}" style="cursor: pointer;">
                                        <input type="radio" name="action" value="{{ $value }}" class="form-check-input mt-1"
                                            @checked(old('action', $recommend) === $value)>
                                        <span>
                                            <span class="fw-medium">{{ $title }}</span>
                                            @if ($recommend === $value)
                                                <span class="badge bg-primary-transparent text-primary ms-1">Disarankan</span>
                                            @endif
                                            <span class="d-block small text-muted">{{ $desc }}</span>
                                            @if ($value === 'release_nik')
                                                <select name="release_target" class="form-select form-select-sm mt-2">
                                                    @if ($emailAcc)
                                                        <option value="email_user" @selected(old('release_target') !== 'new')>Lalu terapkan ke akun pemilik email ({{ $emailAcc['Nama'] }})</option>
                                                    @endif
                                                    <option value="new" @selected(old('release_target') === 'new' || ! $emailAcc)>Lalu buat akun baru</option>
                                                </select>
                                            @endif
                                        </span>
                                    </label>
                                @endforeach

                                <div class="mb-3 mt-3">
                                    <label class="form-label">Catatan (opsional)</label>
                                    <textarea name="note" class="form-control" rows="2" placeholder="Mis. dikonfirmasi HR: NIK milik Samuel">{{ old('note') }}</textarea>
                                </div>
                                <button type="submit" class="btn btn-primary w-100"><i class="ti ti-check me-1"></i>Terapkan</button>
                            @endif
                        </div>
                    </div>

                    @if ($isPending)
                        <div class="alert alert-light border small">
                            <i class="ti ti-info-circle me-1"></i>Saran dibuat otomatis dari kecocokan <strong>nama</strong> dan <strong>NIK KTP</strong>.
                            Pastikan ke HR bila ragu, terutama sebelum <strong>menggabungkan</strong> akun atau <strong>melepaskan NIK</strong>.
                        </div>
                    @endif
                </div>
            </div>
        </form>
    </div>
</div>
@endsection

@push('js')
<script>
    (function () {
        var form = document.getElementById('resolveForm');
        if (!form) return;
        var titles = {
            merge: 'Gabungkan dua akun ini? Akun pemilik email akan dihapus setelah datanya dipindah.',
            release_nik: 'Kosongkan NIK Karyawan dari akun pemilik NIK lalu terapkan data file?',
            apply_email_user: 'Perbarui akun pemilik email dengan data file?',
            apply_nik_user: 'Perbarui akun pemilik NIK dengan data file?',
            apply_new: 'Buat akun pegawai baru dari data file?',
            ignore: 'Abaikan bentrok ini tanpa mengubah data?'
        };

        // Konfirmasi sesuai aksi yang dipilih (aksi merge/lepas NIK ditandai berbahaya)
        form.addEventListener('submit', function (e) {
            if (form._confirmed) { form._confirmed = false; return; }
            e.preventDefault();
            var action = (form.querySelector('input[name="action"]:checked') || {}).value;
            if (!action) { AppDialog.warning('Pilih Penyelesaian', 'Pilih salah satu penyelesaian terlebih dahulu.'); return; }
            AppDialog.confirm({
                title: 'Terapkan Penyelesaian',
                message: titles[action],
                confirmText: 'Ya, Terapkan',
                danger: action === 'merge' || action === 'release_nik'
            }).then(function (ok) {
                if (!ok) return;
                form._confirmed = true;
                form.requestSubmit ? form.requestSubmit() : form.submit();
            });
        });
    })();
</script>
@endpush

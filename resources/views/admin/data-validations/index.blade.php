@extends('admin.layouts.main')

@php use App\Models\DataConflict; @endphp

@section('content')
<div class="page-wrapper">
    <div class="content">

        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">Validasi Data</h2>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="ti ti-smart-home"></i></a></li>
                        <li class="breadcrumb-item">Data Pegawai</li>
                        <li class="breadcrumb-item active">Validasi Data</li>
                    </ol>
                </nav>
            </div>
            <a href="{{ route('employees.import.form') }}" class="btn btn-outline-primary mb-2"><i class="ti ti-file-import me-1"></i>Import Data Pegawai</a>
        </div>

        <div class="alert alert-info small">
            Saat import, baris yang valid langsung tersimpan. Baris yang <strong>tidak valid</strong> (format salah, kolom wajib kosong,
            NIK/Email ganda di file) atau <strong>bentrok dengan akun yang sudah ada</strong> masuk ke sini.
            Buka <strong>Tinjau</strong> untuk memperbaiki data lalu import, atau melihat sandingan dengan akun di sistem dan memilih penyelesaiannya.
        </div>

        <div class="row">
            @foreach (DataConflict::STATUSES as $key => [$label, $badge])
                <div class="col-md-4 d-flex">
                    <a href="{{ route('data-validations.index', ['status' => $key]) }}" class="card flex-fill text-decoration-none {{ $status === $key ? 'border-primary' : '' }}">
                        <div class="card-body py-3">
                            <span class="badge {{ $badge }} mb-2">{{ $label }}</span>
                            <h3 class="mb-0 text-dark">{{ $counts[$key] ?? 0 }}</h3>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-header">
                <form method="GET" class="row g-2 align-items-end" data-no-loading>
                    <div class="col-md-4">
                        <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari nama / NIK Karyawan / email...">
                    </div>
                    <div class="col-md-3">
                        <select name="type" class="form-select">
                            <option value="">Semua Jenis Bentrok</option>
                            @foreach (DataConflict::TYPES as $key => $label)
                                <option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            @foreach (DataConflict::STATUSES as $key => [$label])
                                <option value="{{ $key }}" @selected($status === $key)>{{ $label }}</option>
                            @endforeach
                            <option value="all" @selected($status === 'all')>Semua Status</option>
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><i class="ti ti-filter me-1"></i>Filter</button>
                        <a href="{{ route('data-validations.index') }}" class="btn btn-outline-secondary"><i class="ti ti-refresh"></i></a>
                    </div>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Data di File</th>
                                <th>Jenis Bentrok</th>
                                <th>Akun Pemilik Email</th>
                                <th>Akun Pemilik NIK</th>
                                <th>Sumber</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($conflicts as $conflict)
                                <tr>
                                    <td>
                                        <div class="fw-medium">{{ $conflict->employee_name ?: '(nama kosong)' }}</div>
                                        <small class="text-muted">{{ $conflict->employee_nik ?: '-' }} &middot; {{ $conflict->email ?: '-' }}</small>
                                    </td>
                                    <td style="max-width: 280px; white-space: normal;">
                                        <span class="badge {{ $conflict->type === 'invalid' ? 'bg-danger-transparent text-danger' : 'bg-warning-transparent text-warning' }}">{{ $conflict->type_label }}</span>
                                        @if ($conflict->type === 'invalid' && $conflict->status === 'pending')
                                            <div class="small text-muted mt-1">{{ \Illuminate\Support\Str::limit($conflict->message, 110) }}</div>
                                        @endif
                                    </td>
                                    <td class="small">
                                        @if ($conflict->emailUser)
                                            {{ $conflict->emailUser->name }}<br><span class="text-muted">{{ $conflict->emailUser->employee_nik ?: 'tanpa NIK' }}</span>
                                        @else <span class="text-muted">-</span> @endif
                                    </td>
                                    <td class="small">
                                        @if ($conflict->nikUser)
                                            {{ $conflict->nikUser->name }}<br><span class="text-muted">{{ $conflict->nikUser->email }}</span>
                                        @else <span class="text-muted">-</span> @endif
                                    </td>
                                    <td class="small text-muted">
                                        {{ $conflict->file_name }}<br>baris {{ $conflict->row_number }} &middot; {{ $conflict->created_at->format('d-m-Y') }}
                                    </td>
                                    <td>
                                        <span class="badge {{ $conflict->status_badge }}">{{ $conflict->status_label }}</span>
                                        @if ($conflict->resolution && $conflict->status !== 'pending')
                                            <div class="small text-muted mt-1">{{ DataConflict::RESOLUTIONS[$conflict->resolution] ?? $conflict->resolution }}</div>
                                        @endif
                                    </td>
                                    <td class="text-end">
                                        <a href="{{ route('data-validations.show', $conflict) }}" class="btn btn-sm {{ $conflict->status === 'pending' ? 'btn-primary' : 'btn-white border' }}">
                                            <i class="ti ti-arrows-diff me-1"></i>{{ $conflict->status === 'pending' ? 'Tinjau' : 'Lihat' }}
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="text-center text-muted py-5">
                                        <i class="ti ti-circle-check fs-1 d-block mb-2 text-success"></i>Tidak ada data bentrok.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($conflicts->hasPages())
                <div class="card-footer">{{ $conflicts->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection

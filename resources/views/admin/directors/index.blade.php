@extends('admin.layouts.main')

@section('content')
<div class="page-wrapper">
    <div class="content">

        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">Akun Direksi</h2>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="ti ti-smart-home"></i></a></li>
                        <li class="breadcrumb-item active">Direksi</li>
                    </ol>
                </nav>
            </div>
            <div class="mb-2">
                <button type="button" class="btn btn-primary d-flex align-items-center" id="btnCreateDirector">
                    <i class="ti ti-circle-plus me-2"></i>Tambah Direksi
                </button>
            </div>
        </div>

        <div class="alert alert-info small">
            Akun Direksi hanya bisa membuka <strong>Dashboard Direksi</strong> di
            <a href="{{ route('director.dashboard') }}" target="_blank">{{ url('/direksi') }}</a>
            (login lewat halaman login admin) dan hanya melihat data <strong>perusahaan yang dicentang</strong>.
        </div>

        <div class="card">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Nama / Email</th>
                                <th>Akses Perusahaan</th>
                                <th>Status</th>
                                <th>Dibuat</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($directors as $director)
                                <tr>
                                    <td>
                                        <div class="fw-medium">{{ $director->name }}</div>
                                        <small class="text-muted">{{ $director->email }}</small>
                                    </td>
                                    <td style="max-width: 420px; white-space: normal;">
                                        @if ($director->can('view-desktop') || $director->hasRole('App Administrator'))
                                            <span class="badge bg-primary-transparent text-primary">Semua PT (akun admin)</span>
                                        @else
                                            @forelse ($director->directorCompanies as $company)
                                                <span class="badge bg-light text-dark border mb-1">{{ $company->short_name ?: $company->name }}</span>
                                            @empty
                                                <span class="badge bg-warning-transparent text-warning">Belum ada akses</span>
                                            @endforelse
                                        @endif
                                    </td>
                                    <td>
                                        @if ($director->isActiveAccount())
                                            <span class="badge bg-success-transparent text-success">Aktif</span>
                                        @else
                                            <span class="badge bg-secondary-transparent text-secondary">Nonaktif</span>
                                        @endif
                                    </td>
                                    <td class="small text-muted text-nowrap">{{ optional($director->created_at)->format('d-m-Y') }}</td>
                                    <td class="text-end text-nowrap">
                                        <button type="button" class="btn btn-sm btn-white border btn-edit-director"
                                            data-action="{{ route('directors.update', $director) }}"
                                            data-director="{{ json_encode(['name' => $director->name, 'email' => $director->email, 'companies' => $director->directorCompanies->pluck('id')]) }}">
                                            <i class="ti ti-edit"></i>
                                        </button>
                                        <form action="{{ route('users.toggle-active', $director->id) }}" method="POST" class="d-inline"
                                            data-confirm="{{ $director->isActiveAccount() ? 'Nonaktifkan' : 'Aktifkan kembali' }} akun {{ $director->email }}?"
                                            @if ($director->isActiveAccount()) data-confirm-danger @endif>
                                            @csrf
                                            <input type="hidden" name="reason" value="Dinonaktifkan dari menu Direksi">
                                            <button type="submit" class="btn btn-sm btn-white border" title="{{ $director->isActiveAccount() ? 'Nonaktifkan' : 'Aktifkan' }}">
                                                <i class="ti {{ $director->isActiveAccount() ? 'ti-lock text-warning' : 'ti-lock-open text-success' }}"></i>
                                            </button>
                                        </form>
                                        @unless ($director->is_employee || $director->can('view-desktop'))
                                            <form action="{{ route('directors.destroy', $director) }}" method="POST" class="d-inline"
                                                data-confirm="Hapus akun Direksi {{ $director->email }}?" data-confirm-title="Hapus Akun" data-confirm-danger>
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-white border" title="Hapus"><i class="ti ti-trash text-danger"></i></button>
                                            </form>
                                        @endunless
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="text-center text-muted py-5">
                                        <i class="ti ti-user-star fs-1 d-block mb-2"></i>Belum ada akun Direksi.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

{{-- Modal tambah / edit --}}
<div class="modal fade" id="directorModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form action="{{ route('directors.store') }}" method="POST" id="directorForm" data-loading-text="Menyimpan akun...">
                @csrf
                <input type="hidden" name="_method" id="directorMethod" value="POST">
                <div class="modal-header">
                    <h5 class="modal-title" id="directorModalTitle">Tambah Direksi</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Email <span class="text-danger">*</span></label>
                        <input type="email" name="email" id="dirEmail" class="form-control" required value="{{ old('email') }}" placeholder="direktur@perusahaan.com">
                    </div>
                    <div class="row">
                        <div class="col-6 mb-3">
                            <label class="form-label">Password <span class="text-danger" id="dirPassRequired">*</span></label>
                            <input type="password" name="password" id="dirPassword" class="form-control" minlength="8" autocomplete="new-password">
                        </div>
                        <div class="col-6 mb-3">
                            <label class="form-label">Ulangi Password</label>
                            <input type="password" name="password_confirmation" id="dirPasswordConfirm" class="form-control" minlength="8" autocomplete="new-password">
                        </div>
                    </div>
                    <small class="text-muted d-block mb-3" id="dirPassHint">Minimal 8 karakter.</small>
                    <div class="mb-3">
                        <label class="form-label">Nama <span class="text-muted small">(opsional)</span></label>
                        <input type="text" name="name" id="dirName" class="form-control" value="{{ old('name') }}" placeholder="Bila kosong, diambil dari email">
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <label class="form-label mb-0">Perusahaan yang bisa diakses <span class="text-danger">*</span></label>
                        <div class="form-check mb-0">
                            <input class="form-check-input" type="checkbox" id="dirCheckAll">
                            <label class="form-check-label small" for="dirCheckAll">Pilih semua</label>
                        </div>
                    </div>
                    <div class="border rounded p-2" style="max-height: 240px; overflow: auto;">
                        @forelse ($companies as $company)
                            <div class="form-check py-1">
                                <input class="form-check-input dir-company" type="checkbox" name="companies[]" value="{{ $company->id }}" id="dirCompany{{ $company->id }}"
                                    @checked(in_array($company->id, old('companies', [])))>
                                <label class="form-check-label" for="dirCompany{{ $company->id }}">
                                    {{ $company->name }} @if ($company->short_name)<span class="text-muted small">({{ $company->short_name }})</span>@endif
                                </label>
                            </div>
                        @empty
                            <p class="text-muted small mb-0">Belum ada perusahaan.</p>
                        @endforelse
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="ti ti-device-floppy me-1"></i>Simpan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('js')
<script>
    (function () {
        var modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('directorModal'));
        var form = document.getElementById('directorForm');
        var boxes = function () { return document.querySelectorAll('.dir-company'); };
        var checkAll = document.getElementById('dirCheckAll');

        function syncCheckAll() {
            var all = boxes(), checked = Array.prototype.filter.call(all, function (b) { return b.checked; }).length;
            checkAll.checked = all.length > 0 && checked === all.length;
            checkAll.indeterminate = checked > 0 && checked < all.length;
        }
        checkAll.addEventListener('change', function () {
            boxes().forEach(function (b) { b.checked = checkAll.checked; });
        });
        boxes().forEach(function (b) { b.addEventListener('change', syncCheckAll); });

        function setMode(isEdit) {
            document.getElementById('directorModalTitle').textContent = isEdit ? 'Ubah Akun Direksi' : 'Tambah Direksi';
            document.getElementById('dirPassword').required = !isEdit;
            document.getElementById('dirPassRequired').style.display = isEdit ? 'none' : '';
            document.getElementById('dirPassHint').textContent = isEdit ? 'Kosongkan bila password tidak diganti.' : 'Minimal 8 karakter.';
        }

        document.getElementById('btnCreateDirector').addEventListener('click', function () {
            form.action = @json(route('directors.store'));
            document.getElementById('directorMethod').value = 'POST';
            form.reset();
            boxes().forEach(function (b) { b.checked = false; });
            setMode(false);
            syncCheckAll();
            modal.show();
        });

        document.querySelectorAll('.btn-edit-director').forEach(function (btn) {
            btn.addEventListener('click', function () {
                var d = JSON.parse(btn.dataset.director);
                form.action = btn.dataset.action;
                document.getElementById('directorMethod').value = 'PUT';
                document.getElementById('dirEmail').value = d.email;
                document.getElementById('dirName').value = d.name || '';
                document.getElementById('dirPassword').value = '';
                document.getElementById('dirPasswordConfirm').value = '';
                var ids = (d.companies || []).map(String);
                boxes().forEach(function (b) { b.checked = ids.indexOf(b.value) !== -1; });
                setMode(true);
                syncCheckAll();
                modal.show();
            });
        });

        // Form tambah tidak lolos validasi: buka lagi modal dengan isian lama
        @if ($errors->any() && old('email'))
            setMode(false);
            syncCheckAll();
            modal.show();
        @endif

        // Minimal satu perusahaan
        form.addEventListener('submit', function (e) {
            if (!Array.prototype.some.call(boxes(), function (b) { return b.checked; })) {
                e.preventDefault();
                e.stopImmediatePropagation();
                AppDialog.warning('Pilih Perusahaan', 'Centang minimal satu perusahaan yang bisa diakses Direksi.');
            }
        }, true);
    })();
</script>
@endpush

@extends('admin.layouts.main')

@section('content')
<div class="page-wrapper">
    <div class="content">

        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">Tambah Admin</h2>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="ti ti-smart-home"></i></a></li>
                        <li class="breadcrumb-item"><a href="{{ route('admins.index') }}">Admin</a></li>
                        <li class="breadcrumb-item active">Tambah</li>
                    </ol>
                </nav>
            </div>
            <a href="{{ route('admins.index') }}" class="btn btn-outline-secondary mb-2"><i class="ti ti-arrow-left me-1"></i>Kembali</a>
        </div>

        <form action="{{ route('admins.store') }}" method="POST" data-loading-text="Membuat akun admin...">
            @csrf
            <div class="row">
                <div class="col-xl-8">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Akun</h5></div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                                    <input type="text" name="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name') }}" required>
                                    @error('name')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Email <span class="text-danger">*</span></label>
                                    <input type="email" name="email" class="form-control @error('email') is-invalid @enderror" value="{{ old('email') }}" required>
                                    @error('email')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <small class="text-muted">Dipakai untuk login dashboard.</small>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Password <span class="text-danger">*</span></label>
                                    <input type="password" name="password" class="form-control @error('password') is-invalid @enderror" minlength="8" required autocomplete="new-password">
                                    @error('password')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">Ulangi Password <span class="text-danger">*</span></label>
                                    <input type="password" name="password_confirmation" class="form-control" minlength="8" required autocomplete="new-password">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">No HP</label>
                                    <input type="text" name="phone" class="form-control" value="{{ old('phone') }}" inputmode="tel" placeholder="08xxxxxxxxxx">
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label class="form-label">NIK Karyawan</label>
                                    <input type="text" name="employee_nik" class="form-control @error('employee_nik') is-invalid @enderror" value="{{ old('employee_nik') }}" placeholder="Opsional">
                                    @error('employee_nik')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    <small class="text-muted">Bisa dipakai login selain email.</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-xl-4">
                    <div class="card">
                        <div class="card-header"><h5 class="mb-0">Akses & Penempatan</h5></div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label">Jabatan / Role <span class="text-danger">*</span></label>
                                <select name="role" id="adminRole" class="form-select select2 @error('role') is-invalid @enderror" required>
                                    <option value="">Pilih role</option>
                                    @foreach ($roles as $role)
                                        @php $desktop = $role->permissions->contains('name', 'view-desktop'); @endphp
                                        <option value="{{ $role->name }}" data-desktop="{{ $desktop ? 1 : 0 }}" @selected(old('role') === $role->name)>
                                            {{ $role->name }}{{ $desktop ? ' — akses dashboard' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                                @error('role')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                                <div id="roleWarning" class="alert alert-warning small py-2 mt-2 mb-0 d-none">
                                    <i class="ti ti-alert-triangle me-1"></i>Role ini <strong>tidak punya akses dashboard admin</strong>
                                    (izin <code>view-desktop</code>), jadi akun belum bisa login ke dashboard. Atur izinnya di menu Jabatan.
                                </div>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Site / Project</label>
                                <select name="site_id" class="form-select select2">
                                    <option value="">Tanpa site (Head Office)</option>
                                    @foreach ($sites as $site)
                                        <option value="{{ $site->id }}" @selected(old('site_id') == $site->id)>
                                            {{ $site->name }}{{ $site->company ? ' — ' . $site->company->name : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Department</label>
                                <select name="department_id" class="form-select">
                                    @foreach (['1' => 'Head Office', '2' => 'Mobile', '3' => 'Reliver'] as $value => $label)
                                        <option value="{{ $value }}" @selected(old('department_id', '1') == $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <button type="submit" class="btn btn-primary w-100"><i class="ti ti-user-plus me-1"></i>Buat Admin</button>
                            <small class="text-muted d-block mt-2">Data lain (profil, site yang dipimpin, notifikasi) bisa dilengkapi setelah akun dibuat.</small>
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>
</div>
@endsection

@push('js')
<script>
    $(function () {
        var $role = $('#adminRole');
        if ($.fn.select2) $('.select2').select2({ width: '100%' });
        function warn() {
            var opt = $role.find('option:selected');
            $('#roleWarning').toggleClass('d-none', !opt.val() || opt.data('desktop') == 1);
        }
        $role.on('change', warn);
        warn();
    });
</script>
@endpush

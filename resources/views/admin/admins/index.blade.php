@extends('admin.layouts.main')

@section('content')
<div class="page-wrapper">
    <div class="content">

        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">Admin</h2>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item">
                            <a href="index.html"><i class="ti ti-smart-home"></i></a>
                        </li>

                        <li class="breadcrumb-item active" aria-current="page">Admin</li>
                    </ol>
                </nav>
            </div>
            <div class="d-flex my-xl-auto right-content align-items-center flex-wrap ">
                <div class="me-2 mb-2">
                    <a href="#" data-bs-toggle="modal" data-bs-target="#exportModal" class="btn btn-white d-inline-flex align-items-center">
                        <i class="ti ti-file-export me-1"></i>Export Admin
                    </a>
                </div>
                <div class="me-2 mb-2">
                    <a href="#" data-bs-toggle="modal" data-bs-target="#importModal" class="btn btn-white d-flex align-items-center">
                        <i class="ti ti-file-import me-1"></i>Import Admin
                    </a>
                </div>
                @can('manage-system')
                    <div class="mb-2">
                        <a href="{{ route('admins.create') }}" class="btn btn-primary d-flex align-items-center">
                            <i class="ti ti-circle-plus me-1"></i>Tambah Admin
                        </a>
                    </div>
                @endcan
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between flex-wrap row-gap-3">
                <h5>List Admin</h5>
                <div class="d-flex my-xl-auto right-content align-items-center flex-wrap row-gap-3">
                    <form id="filter-form" class="d-flex flex-wrap row-gap-3">
                        <div class="me-3">
                            <select name="site_id" id="filter_site" class="form-select select2">
                                <option value="">Semua Site</option>
                                @foreach ($sites as $site)
                                    <option value="{{ $site->id }}" @selected(request('site_id') == $site->id)>
                                        {{ $site->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-2">
                            <button type="submit" class="btn btn-primary me-2">
                                <i class="ti ti-filter me-1"></i> Filter
                            </button>
                            <a href="{{ route('admins.index') }}" class="btn btn-outline-secondary">
                                <i class="ti ti-refresh me-1"></i> Reset
                            </a>
                        </div>
                    </form>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="custom-datatable-filter table-responsive">
                    {{ $dataTable->table(['id' => 'admins-table']) }}
                </div>
            </div>
        </div>

    </div>

    <div class="modal fade" id="importModal">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Import Admin</h4>
                    <button type="button" class="btn-close custom-btn-close" data-bs-dismiss="modal">
                        <i class="ti ti-x"></i>
                    </button>
                </div>
                <form action="{{ route('admins.import') }}" method="POST" enctype="multipart/form-data">
                    @csrf
                    <div class="modal-body pb-0">   
                        <div class="mb-3">
                            <label class="form-label">Site</label>
                            <select class="form-select select2-modal" name="site_id" required>
                                <option value="">-- Pilih Site --</option>
                                @foreach ($sites as $site)
                                    <option value="{{ $site->id }}">{{ $site->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Upload File <span class="text-danger">*</span></label>
                            <input type="file" name="file" class="form-control" required>
                            <small class="text-muted">Accepted formats: CSV, Excel</small>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light me-2" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Import</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="modal fade" id="exportModal">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h4 class="modal-title">Export Admin</h4>
                    <button type="button" class="btn-close custom-btn-close" data-bs-dismiss="modal">
                        <i class="ti ti-x"></i>
                    </button>
                </div>
                <form action="{{ route('admins.export') }}" method="POST">
                    @csrf
                    <div class="modal-body pb-0">   
                        <div class="mb-3">
                            <label class="form-label">Pilih Project <span class="text-danger">*</span></label>
                            <select name="site_id" class="select2-modal form-control" required>
                                <option value="">-- Pilih --</option>
                                @foreach($sites as $site)
                                    <option value="{{ $site->id }}">{{ $site->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light me-2" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-primary">Export</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>
@endsection

@push('css')
<link rel="stylesheet" href="/admin/assets/css/dataTables.bootstrap5.min.css">
@endpush

@push('js')
<script src="/admin/assets/js/jquery.dataTables.min.js"></script>
<script src="/admin/assets/js/dataTables.bootstrap5.min.js"></script>   
{{ $dataTable->scripts(attributes: ['type' => 'module']) }}

<script>
$(document).ready(function() {
    $('.select2').select2();

    window.LaravelDataTables = window.LaravelDataTables || {};
    window.LaravelDataTables["admins-table"].on('preXhr.dt', function(e, settings, data) {
        data.site_id = $('#filter_site').val();
    });

    $('#filter-form').on('submit', function (e) {
        e.preventDefault();
        $('#admins-table').DataTable().ajax.reload();
    });

    $('.modal').on('shown.bs.modal', function () {
        $(this).find('.select2-modal').select2({
            dropdownParent: $(this)
        });
    });
});
</script>

@endpush
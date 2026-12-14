@extends('admin.layouts.main')

@php use App\Models\SupportTicket; @endphp

@section('content')
<div class="page-wrapper">
    <div class="content">

        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">Support Ticket</h2>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="ti ti-smart-home"></i></a></li>
                        <li class="breadcrumb-item active">Support Ticket</li>
                    </ol>
                </nav>
            </div>
            <div class="mb-2">
                <button type="button" class="btn btn-primary d-flex align-items-center" data-bs-toggle="modal" data-bs-target="#createTicketModal">
                    <i class="ti ti-circle-plus me-2"></i>Buat Tiket
                </button>
            </div>
        </div>

        {{-- Ringkasan per status progress --}}
        <div class="row">
            @foreach (SupportTicket::STATUSES as $key => [$label, $badge])
                <div class="col-xl col-md-4 col-6 d-flex">
                    <a href="{{ route('support-tickets.index', ['status' => $key]) }}" class="card flex-fill text-decoration-none {{ request('status') === $key ? 'border-primary' : '' }}">
                        <div class="card-body py-3">
                            <span class="badge {{ $badge }} mb-2">{{ $label }}</span>
                            <h3 class="mb-0 text-dark">{{ $summary[$key] ?? 0 }}</h3>
                        </div>
                    </a>
                </div>
            @endforeach
        </div>

        <div class="card">
            <div class="card-header">
                <form method="GET" class="row g-2 align-items-end" data-no-loading>
                    <div class="col-md-3">
                        <input type="text" name="q" value="{{ request('q') }}" class="form-control" placeholder="Cari kode / judul...">
                    </div>
                    <div class="col-md-2">
                        <select name="status" class="form-select">
                            <option value="">Semua Status</option>
                            @foreach (SupportTicket::STATUSES as $key => [$label])
                                <option value="{{ $key }}" @selected(request('status') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="bug_status" class="form-select">
                            <option value="">Semua Status Bug</option>
                            @foreach (SupportTicket::BUG_STATUSES as $key => [$label])
                                <option value="{{ $key }}" @selected(request('bug_status') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-2">
                        <select name="category" class="form-select">
                            <option value="">Semua Kategori</option>
                            @foreach (SupportTicket::CATEGORIES as $key => $label)
                                <option value="{{ $key }}" @selected(request('category') === $key)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary"><i class="ti ti-filter me-1"></i>Filter</button>
                        <a href="{{ route('support-tickets.index') }}" class="btn btn-outline-secondary"><i class="ti ti-refresh"></i></a>
                    </div>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="thead-light">
                            <tr>
                                <th>Kode</th>
                                <th>Judul</th>
                                <th>Kategori</th>
                                @if ($canManage)<th>Pelapor</th>@endif
                                <th>Status</th>
                                <th>Status Bug</th>
                                <th class="text-center">Foto</th>
                                <th>Dibuat</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($tickets as $ticket)
                                <tr>
                                    <td class="fw-medium text-nowrap">{{ $ticket->code }}</td>
                                    <td style="max-width: 280px; white-space: normal;">{{ $ticket->title }}</td>
                                    <td class="text-nowrap">{{ $ticket->category_label }}</td>
                                    @if ($canManage)<td class="text-nowrap">{{ $ticket->user?->name ?? '-' }}</td>@endif
                                    <td><span class="badge {{ $ticket->status_badge }}">{{ $ticket->status_label }}</span></td>
                                    <td><span class="badge {{ $ticket->bug_status_badge }}">{{ $ticket->bug_status_label }}</span></td>
                                    <td class="text-center">
                                        @if ($ticket->attachments_count)
                                            <i class="ti ti-photo me-1"></i>{{ $ticket->attachments_count }}
                                        @else - @endif
                                    </td>
                                    <td class="text-nowrap small">{{ $ticket->created_at->format('d-m-Y H:i') }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('support-tickets.show', $ticket) }}" class="btn btn-sm btn-white border">
                                            <i class="ti ti-eye me-1"></i>Detail
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="{{ $canManage ? 9 : 8 }}" class="text-center text-muted py-5">
                                        <i class="ti ti-lifebuoy fs-1 d-block mb-2"></i>Belum ada tiket.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
            @if ($tickets->hasPages())
                <div class="card-footer">{{ $tickets->links() }}</div>
            @endif
        </div>
    </div>
</div>

{{-- Modal Buat Tiket --}}
<div class="modal fade" id="createTicketModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form action="{{ route('support-tickets.store') }}" method="POST" enctype="multipart/form-data" id="createTicketForm"
                data-loading-text="Mengirim tiket...">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ti ti-lifebuoy me-1 text-primary"></i>Buat Support Ticket</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="row">
                        <div class="col-md-8 mb-3">
                            <label class="form-label">Judul <span class="text-danger">*</span></label>
                            <input type="text" name="title" class="form-control" maxlength="150" required
                                value="{{ old('title') }}" placeholder="Contoh: Gagal export Surat Terbit folder PKWT">
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label">Kategori <span class="text-danger">*</span></label>
                            <select name="category" class="form-select" required>
                                @foreach (SupportTicket::CATEGORIES as $key => $label)
                                    <option value="{{ $key }}" @selected(old('category', 'bug') === $key)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-12 mb-3">
                            <label class="form-label">Deskripsi / Keterangan <span class="text-danger">*</span></label>
                            <textarea name="description" class="form-control" rows="5" maxlength="5000" required
                                placeholder="Jelaskan masalahnya: halaman/menu, langkah yang dilakukan, yang diharapkan, dan yang terjadi.">{{ old('description') }}</textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Foto / Screenshot <span class="text-muted small">(maks. {{ SupportTicket::MAX_ATTACHMENTS }} foto, @ 5 MB, JPG/PNG/WebP)</span></label>
                            <input type="file" id="ticketPhotoPicker" class="form-control" accept="image/png,image/jpeg,image/webp" multiple>
                            <input type="file" name="attachments[]" id="ticketAttachments" class="d-none" multiple>
                            <div id="ticketPhotoPreview" class="d-flex flex-wrap gap-2 mt-2"></div>
                            <small class="text-muted" id="ticketPhotoCount">0 foto dipilih. Pilih lagi untuk menambah.</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary"><i class="ti ti-send me-1"></i>Kirim Tiket</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@push('js')
<script>
    (function () {
        var MAX = {{ SupportTicket::MAX_ATTACHMENTS }};
        var MAX_BYTES = 5 * 1024 * 1024;
        var picker = document.getElementById('ticketPhotoPicker');
        var target = document.getElementById('ticketAttachments');
        var preview = document.getElementById('ticketPhotoPreview');
        var counter = document.getElementById('ticketPhotoCount');
        var files = [];

        // Foto bisa dipilih bertahap; semuanya dikumpulkan ke input attachments[] yang dikirim.
        function sync() {
            var dt = new DataTransfer();
            files.forEach(function (f) { dt.items.add(f); });
            target.files = dt.files;

            preview.innerHTML = '';
            files.forEach(function (file, index) {
                var wrap = document.createElement('div');
                wrap.className = 'position-relative';
                var img = document.createElement('img');
                img.src = URL.createObjectURL(file);
                img.className = 'rounded border';
                img.style.cssText = 'width:96px;height:96px;object-fit:cover;';
                img.onload = function () { URL.revokeObjectURL(img.src); };
                var btn = document.createElement('button');
                btn.type = 'button';
                btn.className = 'btn btn-sm btn-danger position-absolute top-0 end-0 p-0 px-1 lh-1';
                btn.innerHTML = '&times;';
                btn.title = 'Hapus foto';
                btn.addEventListener('click', function () { files.splice(index, 1); sync(); });
                wrap.appendChild(img);
                wrap.appendChild(btn);
                preview.appendChild(wrap);
            });
            counter.textContent = files.length + ' dari ' + MAX + ' foto dipilih.' + (files.length < MAX ? ' Pilih lagi untuk menambah.' : '');
            picker.disabled = files.length >= MAX;
        }

        picker.addEventListener('change', function () {
            var rejected = [];
            Array.prototype.forEach.call(picker.files, function (file) {
                if (!/^image\/(png|jpe?g|webp)$/.test(file.type)) { rejected.push(file.name + ' (bukan JPG/PNG/WebP)'); return; }
                if (file.size > MAX_BYTES) { rejected.push(file.name + ' (lebih dari 5 MB)'); return; }
                if (files.length >= MAX) { rejected.push(file.name + ' (melebihi ' + MAX + ' foto)'); return; }
                files.push(file);
            });
            picker.value = '';
            sync();
            if (rejected.length) AppDialog.warning('Sebagian Foto Tidak Ditambahkan', rejected);
        });
    })();
</script>
@endpush

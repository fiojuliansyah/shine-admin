@extends('admin.layouts.main')

@php use App\Models\SupportTicket; @endphp

@section('content')
<div class="page-wrapper">
    <div class="content">

        <div class="d-md-flex d-block align-items-center justify-content-between page-breadcrumb mb-3">
            <div class="my-auto mb-2">
                <h2 class="mb-1">{{ $ticket->code }}</h2>
                <nav>
                    <ol class="breadcrumb mb-0">
                        <li class="breadcrumb-item"><a href="{{ route('dashboard') }}"><i class="ti ti-smart-home"></i></a></li>
                        <li class="breadcrumb-item"><a href="{{ route('support-tickets.index') }}">Support Ticket</a></li>
                        <li class="breadcrumb-item active">{{ $ticket->code }}</li>
                    </ol>
                </nav>
            </div>
            <a href="{{ route('support-tickets.index') }}" class="btn btn-outline-secondary mb-2"><i class="ti ti-arrow-left me-1"></i>Kembali</a>
        </div>

        <div class="row">
            <div class="col-xl-8">
                <div class="card">
                    <div class="card-body">
                        <div class="d-flex flex-wrap gap-2 mb-2">
                            <span class="badge {{ $ticket->status_badge }}">{{ $ticket->status_label }}</span>
                            <span class="badge {{ $ticket->bug_status_badge }}"><i class="ti ti-bug me-1"></i>{{ $ticket->bug_status_label }}</span>
                            <span class="badge bg-light text-dark">{{ $ticket->category_label }}</span>
                        </div>
                        <h4 class="mb-3">{{ $ticket->title }}</h4>
                        <div class="text-dark" style="white-space: pre-line; word-break: break-word;">{{ $ticket->description }}</div>

                        @if ($ticket->attachments->isNotEmpty())
                            <hr>
                            <h6 class="mb-2"><i class="ti ti-photo me-1"></i>Foto / Screenshot ({{ $ticket->attachments->count() }})</h6>
                            <div class="d-flex flex-wrap gap-2">
                                @foreach ($ticket->attachments as $photo)
                                    <a href="{{ route('support-tickets.attachment', $photo) }}" data-doc-preview data-kind="image"
                                        data-title="{{ $ticket->code }} - Foto {{ $loop->iteration }}" class="d-block">
                                        <img src="{{ route('support-tickets.attachment', $photo) }}" alt="Foto {{ $loop->iteration }}"
                                            class="rounded border" style="width: 130px; height: 130px; object-fit: cover;" loading="lazy">
                                    </a>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h5 class="mb-0"><i class="ti ti-timeline me-1"></i>Riwayat</h5></div>
                    <div class="card-body">
                        @forelse ($ticket->updates as $update)
                            <div class="d-flex gap-3 {{ $loop->last ? '' : 'mb-3 pb-3 border-bottom' }}">
                                <span class="avatar avatar-sm rounded-circle bg-primary-transparent text-primary flex-shrink-0 d-flex align-items-center justify-content-center">
                                    <i class="ti {{ $update->status_to || $update->bug_status_to ? 'ti-refresh' : 'ti-message' }}"></i>
                                </span>
                                <div class="flex-grow-1">
                                    <div class="d-flex flex-wrap justify-content-between gap-2">
                                        <span class="fw-medium">{{ $update->user?->name ?? 'Sistem' }}</span>
                                        <small class="text-muted">{{ $update->created_at->format('d-m-Y H:i') }}</small>
                                    </div>
                                    @if ($update->status_to && $update->status_from)
                                        <div class="small mt-1">Status:
                                            <span class="badge {{ SupportTicket::STATUSES[$update->status_from][1] ?? 'bg-light text-dark' }}">{{ SupportTicket::STATUSES[$update->status_from][0] ?? $update->status_from }}</span>
                                            <i class="ti ti-arrow-right mx-1"></i>
                                            <span class="badge {{ SupportTicket::STATUSES[$update->status_to][1] ?? 'bg-light text-dark' }}">{{ SupportTicket::STATUSES[$update->status_to][0] ?? $update->status_to }}</span>
                                        </div>
                                    @endif
                                    @if ($update->bug_status_to && $update->bug_status_from)
                                        <div class="small mt-1">Status Bug:
                                            <span class="badge {{ SupportTicket::BUG_STATUSES[$update->bug_status_from][1] ?? 'bg-light text-dark' }}">{{ SupportTicket::BUG_STATUSES[$update->bug_status_from][0] ?? $update->bug_status_from }}</span>
                                            <i class="ti ti-arrow-right mx-1"></i>
                                            <span class="badge {{ SupportTicket::BUG_STATUSES[$update->bug_status_to][1] ?? 'bg-light text-dark' }}">{{ SupportTicket::BUG_STATUSES[$update->bug_status_to][0] ?? $update->bug_status_to }}</span>
                                        </div>
                                    @endif
                                    @if ($update->note)
                                        <div class="mt-1 text-dark" style="white-space: pre-line; word-break: break-word;">{{ $update->note }}</div>
                                    @endif
                                </div>
                            </div>
                        @empty
                            <p class="text-muted mb-0">Belum ada riwayat.</p>
                        @endforelse
                    </div>
                </div>
            </div>

            <div class="col-xl-4">
                <div class="card">
                    <div class="card-body">
                        <dl class="row mb-0 small">
                            <dt class="col-5 text-muted fw-normal">Pelapor</dt><dd class="col-7">{{ $ticket->user?->name ?? '-' }}</dd>
                            <dt class="col-5 text-muted fw-normal">Dibuat</dt><dd class="col-7">{{ $ticket->created_at->format('d-m-Y H:i') }}</dd>
                            <dt class="col-5 text-muted fw-normal">Diperbarui</dt><dd class="col-7">{{ $ticket->updated_at->format('d-m-Y H:i') }}</dd>
                            <dt class="col-5 text-muted fw-normal">Selesai</dt><dd class="col-7 mb-0">{{ $ticket->resolved_at?->format('d-m-Y H:i') ?? '-' }}</dd>
                        </dl>
                    </div>
                </div>

                <div class="card">
                    <div class="card-header"><h5 class="mb-0">{{ $canManage ? 'Tindak Lanjut' : 'Tambah Komentar' }}</h5></div>
                    <div class="card-body">
                        @if (! $canManage && in_array($ticket->status, ['closed'], true))
                            <p class="text-muted small mb-0">Tiket sudah ditutup. Buat tiket baru bila masalah muncul lagi.</p>
                        @else
                            <form action="{{ route('support-tickets.update', $ticket) }}" method="POST" data-loading-text="Menyimpan...">
                                @csrf
                                @method('PUT')
                                @if ($canManage)
                                    <div class="mb-3">
                                        <label class="form-label">Status Progress</label>
                                        <select name="status" class="form-select">
                                            @foreach (SupportTicket::STATUSES as $key => [$label])
                                                <option value="{{ $key }}" @selected($ticket->status === $key)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Status Bug</label>
                                        <select name="bug_status" class="form-select">
                                            @foreach (SupportTicket::BUG_STATUSES as $key => [$label])
                                                <option value="{{ $key }}" @selected($ticket->bug_status === $key)>{{ $label }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                @elseif ($ticket->status === 'waiting')
                                    <div class="alert alert-warning small py-2">Tim membutuhkan informasi tambahan. Balas di bawah; tiket akan kembali diproses.</div>
                                @endif
                                <div class="mb-3">
                                    <label class="form-label">{{ $canManage ? 'Catatan (opsional)' : 'Komentar' }}</label>
                                    <textarea name="note" class="form-control" rows="4" maxlength="3000"
                                        placeholder="{{ $canManage ? 'Mis. penyebab masalah, perbaikan yang dilakukan, atau info yang dibutuhkan.' : 'Tambahkan informasi untuk tim.' }}"></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary w-100"><i class="ti ti-device-floppy me-1"></i>Simpan</button>
                            </form>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

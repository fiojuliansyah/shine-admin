{{--
    Tombol & modal "Update Log" (catatan pembaruan aplikasi) — khusus admin (izin view-desktop).
    Isi diambil dari config/changelog.php. Titik merah muncul bila ada versi yang belum dilihat
    admin di browser ini (disimpan di localStorage).
--}}
@can('view-desktop')
@php
    $changelog = config('changelog', []);
    $latestVersion = $changelog[0]['version'] ?? null;
    $typeMeta = [
        'new' => ['label' => 'Baru', 'class' => 'bg-success-transparent text-success', 'icon' => 'ti-sparkles'],
        'improve' => ['label' => 'Peningkatan', 'class' => 'bg-primary-transparent text-primary', 'icon' => 'ti-trending-up'],
        'fix' => ['label' => 'Perbaikan', 'class' => 'bg-warning-transparent text-warning', 'icon' => 'ti-tool'],
        'security' => ['label' => 'Keamanan', 'class' => 'bg-danger-transparent text-danger', 'icon' => 'ti-shield-lock'],
    ];
@endphp

<button type="button" class="btn btn-white border btn-md position-relative mb-2" id="updateLogBtn"
    data-bs-toggle="modal" data-bs-target="#updateLogModal">
    <i class="ti ti-news me-1"></i>Update Log
    <span id="updateLogDot" class="position-absolute top-0 start-100 translate-middle p-1 bg-danger border border-light rounded-circle d-none">
        <span class="visually-hidden">Ada pembaruan baru</span>
    </span>
</button>

<div class="modal fade" id="updateLogModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <div>
                    <h5 class="modal-title mb-0"><i class="ti ti-news me-1 text-primary"></i>Update Log</h5>
                    <small class="text-muted">Catatan pembaruan aplikasi Ciptakarir</small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                @forelse ($changelog as $entry)
                    <div class="{{ $loop->last ? '' : 'border-bottom pb-3 mb-3' }}">
                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                            <span class="badge bg-dark">v{{ $entry['version'] }}</span>
                            <span class="text-muted small"><i class="ti ti-calendar me-1"></i>{{ format_tanggal($entry['date']) }}</span>
                            @if ($loop->first)
                                <span class="badge bg-primary-transparent text-primary">Terbaru</span>
                            @endif
                        </div>
                        <h6 class="fw-semibold mb-2">{{ $entry['title'] }}</h6>
                        <ul class="list-unstyled mb-0">
                            @foreach ($entry['items'] ?? [] as $item)
                                @php $meta = $typeMeta[$item['type'] ?? 'new'] ?? $typeMeta['new']; @endphp
                                <li class="d-flex align-items-start gap-2 mb-2">
                                    <span class="badge {{ $meta['class'] }} text-nowrap mt-1" style="min-width: 92px;">
                                        <i class="ti {{ $meta['icon'] }} me-1"></i>{{ $meta['label'] }}
                                    </span>
                                    <span class="small">{{ $item['text'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <p class="text-muted text-center mb-0">Belum ada catatan pembaruan.</p>
                @endforelse
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

@if ($latestVersion)
<script>
    (function () {
        var KEY = 'updateLogSeen:{{ auth()->id() }}';
        var latest = @json($latestVersion);
        var dot = document.getElementById('updateLogDot');
        try { if (localStorage.getItem(KEY) !== latest) dot.classList.remove('d-none'); } catch (e) {}

        document.getElementById('updateLogModal').addEventListener('shown.bs.modal', function () {
            try { localStorage.setItem(KEY, latest); } catch (e) {}
            dot.classList.add('d-none');
        });
    })();
</script>
@endif
@endcan

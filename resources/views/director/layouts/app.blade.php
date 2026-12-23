{{-- Layout khusus Direksi: terpisah dari dashboard admin (tanpa sidebar & menu admin). --}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'Dashboard Direksi') - Cipta Karir</title>
    <link rel="shortcut icon" type="image/x-icon" href="/admin/assets/img/favicon-ciptakarir.png">
    <link rel="stylesheet" href="/admin/assets/css/bootstrap.min.css">
    <link rel="stylesheet" href="/admin/assets/plugins/tabler-icons/tabler-icons.css">
    <link rel="stylesheet" href="/admin/assets/css/style.css">
    <style>
        body { background: #F5F6FA; }
        .director-topbar { background: #fff; border-bottom: 1px solid #EAECF0; position: sticky; top: 0; z-index: 1020; }
        .director-content { padding: 1.5rem 0 2rem; }
        @media print { .director-topbar, .dir-noprint { display: none !important; } body { background: #fff; } }
    </style>
    @stack('css')
</head>
<body>
    <header class="director-topbar">
        <div class="container-fluid px-4 py-2 d-flex align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-3">
                <a href="{{ route('director.dashboard') }}"><img src="/admin/assets/img/logo-dark-ciptakarir.svg" alt="Cipta Karir" width="130"></a>
                <span class="badge bg-primary-transparent text-primary d-none d-sm-inline">Direksi</span>
            </div>
            <div class="d-flex align-items-center gap-2">
                <span class="small text-muted d-none d-md-inline">{{ auth()->user()->name }}</span>
                @can('view-desktop')
                    <a href="{{ route('dashboard') }}" class="btn btn-sm btn-white border" title="Ke dashboard admin"><i class="ti ti-layout-dashboard me-1"></i>Admin</a>
                @endcan
                <form action="{{ route('logout') }}" method="POST" class="m-0" data-loading-text="Keluar...">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary"><i class="ti ti-logout me-1"></i>Keluar</button>
                </form>
            </div>
        </div>
    </header>

    <main class="director-content">
        <div class="container-fluid px-4">
            @yield('content')
        </div>
    </main>

    <script src="/admin/assets/js/jquery-3.7.1.min.js"></script>
    <script src="/admin/assets/js/bootstrap.bundle.min.js"></script>
    @include('partials.app-dialog')
    @stack('js')
</body>
</html>

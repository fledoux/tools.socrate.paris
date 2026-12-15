<header class="bg-body border-bottom">
    <nav class="container py-3 d-flex align-items-center justify-content-between gap-3 flex-wrap" aria-label="Navigation principale">
        <a class="link-body-emphasis text-decoration-none fw-semibold fs-5" href="{{ route('dashboard') }}">
            {{ config('app.name') }}<small class="text-body-secondary fw-lighter">{{ $navigationSuffix }}</small>
        </a>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            @unless (request()->routeIs('dashboard'))
                <a class="btn btn-outline-primary" href="{{ route('dashboard') }}"><i class="far fa-house me-1" aria-hidden="true"></i> Tableau de bord</a>
            @endunless
            <form method="post" action="{{ route('logout') }}">
                @csrf
                <button class="btn btn-outline-secondary" type="submit"><i class="far fa-right-from-bracket me-1" aria-hidden="true"></i> Se déconnecter</button>
            </form>
        </div>
    </nav>
</header>

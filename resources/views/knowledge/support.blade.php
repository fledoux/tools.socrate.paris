<dialog id="article-support" class="d-print-none bg-body-tertiary text-body border rounded-3 p-3" aria-labelledby="article-support-title">
    <div class="d-flex align-items-center gap-2 flex-wrap mb-3">
        <h2 class="h6 fw-semibold mb-0 me-auto" id="article-support-title">Question au support</h2>
        <a class="btn btn-sm btn-outline-primary" href="{{ route('support-request.history') }}">Mes demandes</a>
        <button type="button" class="btn-close" aria-label="Fermer le formulaire"></button>
    </div>
    @include('support.form', (new \App\Services\SupportRequestForm($article))->viewData())
</dialog>
<script>
    (() => {
        const toggle = document.getElementById('support-toggle');
        const panel = document.getElementById('article-support');
        const desktop = window.matchMedia('(min-width: 1200px)');

        function openSupport() {
            if (desktop.matches) {
                panel.show();
            } else {
                panel.showModal();
            }
            toggle.setAttribute('aria-expanded', 'true');
            const field = panel.querySelector('.is-invalid, [role="alert"], [role="status"]') || panel.querySelector('#support-description');
            if (field && field.matches('input, textarea')) field.focus({ preventScroll: true });
        }

        toggle.addEventListener('click', () => panel.open ? panel.close() : openSupport());
        panel.querySelector('.btn-close').addEventListener('click', () => panel.close());
        panel.addEventListener('close', () => {
            if (panel.open) return;
            toggle.setAttribute('aria-expanded', 'false');
            toggle.focus();
        });
        desktop.addEventListener('change', () => {
            if (!panel.open) return;
            panel.close();
            openSupport();
        });
        @if (session('support_ticket_id') || $errors->hasAny(['support', 'request_token', 'subject', 'description', 'attachments', 'attachments.*']))
            openSupport();
        @endif
    })();
</script>

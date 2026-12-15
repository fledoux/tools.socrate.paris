<button type="button" class="btn btn-sm btn-outline-primary" id="share-button" aria-haspopup="dialog">
    <i class="far {{ $withShares ? 'fa-plus' : 'fa-share-nodes' }} me-1" aria-hidden="true"></i>
    {{ $withShares ? 'Ajouter un lien' : 'Partager' }}
</button>
@push('scripts')
<dialog id="share-dialog" class="bg-body text-body border rounded-3 shadow p-3 p-sm-4" aria-labelledby="share-title">
    <form method="dialog" class="d-flex align-items-center justify-content-between gap-2">
        <h2 class="h5 mb-0" id="share-title">{{ $editing ? 'Partager la version publiée' : 'Partager la fiche' }}</h2>
        <button type="submit" class="btn-close" aria-label="Fermer"></button>
    </form>
    <p class="text-body-secondary text-break mt-1">{{ $article->title }}</p>
    <form id="share-form" method="post" action="{{ route('knowledge.shares.store', $article) }}">
        @csrf
        <label class="form-label" for="share-email">E-mail du destinataire</label>
        <div class="d-flex flex-wrap gap-2">
            <input type="email" name="email" id="share-email" class="form-control" value="{{ is_string(old('email')) ? old('email') : '' }}"
                   placeholder="nom@exemple.fr" required maxlength="254" autofocus>
            <button class="btn btn-primary" type="submit">Envoyer le lien</button>
        </div>
        @if ($editing)
            <p id="share-error" class="text-danger small mt-2 mb-0" role="alert"></p>
        @elseif ($errors->hasAny(['email', 'duration']))
            <p class="text-danger small mt-2" role="alert">{{ $errors->first() }}</p>
        @endif
        <details class="small mt-3" @if ($errors->has('duration')) open @endif>
            <summary class="text-body-secondary">Lien valable <span id="share-validity"></span></summary>
            <select name="duration" id="share-duration" class="form-select form-select-sm w-auto mt-2" aria-label="Durée du lien">
                @foreach (\App\Services\ArticleSharing::DURATIONS as $value => $label)
                    <option value="{{ $value }}" @selected(old('duration', '1d') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </details>
        <p class="form-text mb-0">{{ $editing ? 'Le brouillon reste privé. Les destinataires verront les mises à jour après publication.' : 'Toute personne ayant le lien pourra lire cette fiche et ses mises à jour.' }}</p>
    </form>
</dialog>
<script>
    const shareDialog = document.getElementById('share-dialog');
    const shareDuration = document.getElementById('share-duration');
    function showShareDuration() {
        document.getElementById('share-validity').textContent = shareDuration.selectedOptions[0].textContent.toLowerCase();
    }
    showShareDuration();
    shareDuration.addEventListener('change', showShareDuration);
    document.getElementById('share-button').addEventListener('click', () => shareDialog.showModal());
    @if ($editing)
        const shareForm = document.getElementById('share-form');
        const shareStatus = document.getElementById('share-status');
        const shareError = document.getElementById('share-error');
        shareForm.addEventListener('submit', async event => {
            event.preventDefault();
            const send = shareForm.querySelector('button[type="submit"]');
            if (send.disabled) return;
            shareStatus.textContent = shareError.textContent = '';
            send.disabled = true;
            send.textContent = 'Envoi…';
            try {
                const response = await fetch(shareForm.action, {
                    method: 'POST', headers: { Accept: 'application/json' }, body: new FormData(shareForm),
                });
                const data = await response.json();
                if (!response.ok) {
                    shareError.textContent = Object.values(data.errors ?? {}).flat()[0]
                        ?? (response.status === 429 ? 'Trop de demandes. Réessayez dans une minute.' : 'Envoi impossible. Vérifiez vos droits et votre session.');
                    return;
                }
                shareStatus.textContent = data.message;
                shareDialog.close();
                shareForm.reset();
                showShareDuration();
            } catch {
                shareError.textContent = 'Envoi non confirmé. Vérifiez l’historique avant de réessayer.';
            } finally {
                send.disabled = false;
                send.textContent = 'Envoyer le lien';
            }
        });
    @elseif ($errors->hasAny(['email', 'duration']))
        shareDialog.showModal();
    @endif
</script>
@endpush

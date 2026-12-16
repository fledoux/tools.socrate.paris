@if (!$article)
    <p class="small text-body-secondary">Chaque ouverture détectée est comptée, y compris si le lien a été transféré. Les horaires sont indiqués en heure de Paris.</p>
@elseif ($showHistory)
    <h3 class="h6">Historique de la fiche</h3>
@endif
@php
    $date = static fn (string $value, bool $seconds = false): string => \Illuminate\Support\Carbon::parse($value)->timezone('Europe/Paris')->format($seconds ? 'd/m/Y à H:i:s' : 'd/m/Y à H:i');
    $now = now()->toDateTimeString();
@endphp
<div class="share-entries">
@forelse ($shares as $share)
    @php($expired = $share->expires_at && $share->expires_at <= $now)
    <div class="d-flex flex-wrap align-items-center gap-2 border-top small {{ $article ? 'py-3' : 'py-2' }}">
        <div class="flex-grow-1 text-break">
            <div class="alert alert-secondary p-2 mb-0">
                @if (!$share->revoked_at && !$expired)
                    <form class="float-end ms-2" method="post" action="{{ route('knowledge.shares.destroy', [$share->article_id, $share->id]) }}">
                        @csrf
                        @method('DELETE')
                        @if ($article)
                            <input type="hidden" name="from_article" value="1">
                            <input type="hidden" name="history" value="{{ (int) $showHistory }}">
                        @endif
                        <input type="hidden" name="shares" value="{{ $shares->currentPage() }}">
                        <button class="btn btn-sm btn-outline-danger" aria-label="Révoquer le lien pour {{ $share->recipient_email }}">Révoquer</button>
                    </form>
                @endif
                @if (!$article)
                    @if ($share->archived)
                        <strong>{{ $share->title }} (archivé)</strong>
                    @else
                        <a class="fw-semibold" href="{{ route('knowledge.show', $share->article_id) }}">{{ $share->title }}</a>
                    @endif
                @endif
                @if (!$article || $showHistory)
                    @if ($share->revoked_at)
                        <div class="float-end d-flex align-items-center gap-2 ms-2">
                            <span class="badge text-bg-secondary">Révoqué</span>
                            @if ($canPublish)
                                <form method="post" action="{{ route('knowledge.shares.purge', [$share->article_id, $share->id]) }}"
                                      onsubmit="return confirm('Supprimer définitivement ce lien révoqué et son historique de consultations et de tentatives ?')">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="from_article" value="{{ (int) (bool) $article }}">
                                    <input type="hidden" name="shares" value="{{ $shares->count() === 1 ? max(1, $shares->currentPage() - 1) : $shares->currentPage() }}">
                                    <button type="submit" class="btn btn-sm btn-outline-danger py-0 px-1" title="Supprimer de l’historique"
                                            aria-label="Supprimer le lien révoqué pour {{ $share->recipient_email }} envoyé le {{ $date($share->created_at) }}">
                                        <i class="far fa-trash-can" aria-hidden="true"></i>
                                    </button>
                                </form>
                            @endif
                        </div>
                    @elseif ($expired)
                        <span class="badge text-bg-secondary">Expiré</span>
                    @elseif ($canPublish && isset($activeShares[$share->article_id][$share->user_id]))
                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">Actif</span>
                    @elseif ($canPublish)
                        <span class="badge text-bg-warning">Suspendu</span>
                    @endif
                @endif
                <div>
                    <span class="text-primary">{{ $share->recipient_email }}</span>
                    @if ($article)
                        <span class="d-block text-body-secondary">Envoyé par {{ $share->sender_name }} ({{ $share->sender_email }})</span>
                    @elseif ($canPublish)
                        <span class="text-body-secondary">· Envoyé par {{ $share->sender_name }} ({{ $share->sender_email }})</span>
                    @endif
                </div>
                <ul class="share-details list-unstyled mb-0 {{ $article ? 'share-bullets mt-2 text-body' : 'text-body-secondary' }}">
                    <li class="text-success">
                        @if ($article)
                            <i class="fa-solid fa-circle-small" aria-hidden="true"></i>
                        @endif
                        <span>Envoyé le {{ $date($share->created_at) }}</span>
                    </li>
                    @if ($share->expires_at)
                        <li class="text-warning">
                            @if ($article)
                                <i class="fa-solid fa-circle-small" aria-hidden="true"></i>
                            @endif
                            <span>Échéance le {{ $date($share->expires_at) }}</span>
                        </li>
                    @else
                        <li>
                            @if ($article)
                                <i class="fa-solid fa-circle-small" aria-hidden="true"></i>
                            @endif
                            <span>Sans expiration</span>
                        </li>
                    @endif
                    @if ($share->revoked_at)
                        <li class="text-danger">
                            @if ($article)
                                <i class="fa-solid fa-circle-small" aria-hidden="true"></i>
                            @endif
                            <span>Révoqué le {{ $date($share->revoked_at) }}</span>
                        </li>
                    @endif
                </ul>
            </div>
            <div @class([$article ? 'mt-2' : 'mt-1', 'alert alert-success p-2 mb-0' => $share->views > 0])>
                <strong>{{ $share->views }} consultation{{ $share->views > 1 ? 's' : '' }}</strong>
                @if ($share->viewTimes->isNotEmpty())
                    <ul class="share-views {{ $article ? 'share-bullets list-unstyled' : 'ps-3' }} mb-0" aria-label="Consultations en heure de Paris">
                        @foreach ($share->viewTimes as $time)
                            <li>
                                @if ($article)
                                    <i class="fa-solid fa-circle-small text-secondary" aria-hidden="true"></i>
                                @endif
                                {{ $date($time, true) }}
                            </li>
                        @endforeach
                    </ul>
                @endif
                @php($missing = $share->views - $share->viewTimes->count())
                @if ($missing > 0)
                    <div>{{ $missing }} consultation{{ $missing > 1 ? 's' : '' }} sans horodatage disponible</div>
                @endif
            </div>
            @if ($share->deniedTimes->isNotEmpty())
                <div class="alert alert-danger p-2 mt-2 mb-0">
                    <strong>{{ $share->deniedTimes->count() }} tentative{{ $share->deniedTimes->count() > 1 ? 's' : '' }} après révocation</strong>
                    <ul class="share-views ps-3 mb-0" aria-label="Tentatives refusées en heure de Paris">
                        @foreach ($share->deniedTimes as $time)
                            <li>{{ $date($time, true) }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    </div>
@empty
    <p class="text-body-secondary">Aucun partage externe.</p>
@endforelse
</div>
@if ($shares->hasPages())
    <nav aria-label="Pagination des partages" class="d-flex gap-2 py-2 small">
        @if ($shares->previousPageUrl())
            <a href="{{ $shares->previousPageUrl() }}">Précédent</a>
        @endif
        @if ($shares->nextPageUrl())
            <a href="{{ $shares->nextPageUrl() }}">Suivant</a>
        @endif
    </nav>
@endif

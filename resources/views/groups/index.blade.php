@extends('applications.layout')
@section('title', 'Groupes et membres')
@section('content')
@php
    $readOnly = $selected->slug === \App\Models\Group::USER;
    $checked = $readOnly ? $members : (array) old('members', $errors->has('name') || $errors->has('members.*') ? [] : $members);
@endphp
<a class="text-decoration-none" href="{{ route('knowledge.index') }}">← Connaissances</a>
<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 my-4">
    <h1 class="h2 mb-0">Groupes et membres</h1>
    <a class="btn btn-success" href="{{ route('groups.create') }}">＋ Nouveau groupe</a>
</div>
<div class="row g-4 align-items-start">
    <aside class="col-lg-3">
        <nav class="list-group" aria-label="Groupes">
            @foreach ($groups as $group)
                <a class="list-group-item list-group-item-action d-flex align-items-center gap-2 py-3 {{ $selected->is($group) ? 'active' : '' }}"
                   href="{{ $group->knowledge_only ? route('groups.edit', $group) : route('groups.index') }}" @if ($selected->is($group)) aria-current="page" @endif>
                    <span class="text-break me-auto">{{ $group->name }}</span>
                    @unless ($group->knowledge_only) <i class="far fa-lock small" title="Groupe automatique"></i> @endunless
                    <span class="badge rounded-pill text-bg-light">{{ $group->users_count }}</span>
                </a>
            @endforeach
        </nav>
    </aside>
    <section class="col-lg-9">
        <form class="card" method="post" action="{{ $selected->exists ? route('groups.update', $selected) : route('groups.store') }}">
            @csrf
            @if ($selected->exists) @method('PUT') @endif
            <div class="card-body p-4">
                @if ($readOnly)
                    <h2 class="h4">{{ $selected->name }}</h2>
                    <p class="text-body-secondary">Tous les comptes sont inclus dès leur première connexion. Les groupes personnalisés déterminent qui peut lire les articles de l’espace de travail.</p>
                @else
                    <label class="form-label fw-semibold" for="group-name">Nom du groupe</label>
                    <input id="group-name" name="name" class="form-control mb-2" value="{{ old('name', $selected->name) }}"
                           required maxlength="100" placeholder="Ex. Direction, Communication…" @if (!$selected->exists) autofocus @endif>
                    <p class="form-text">Cochez les collaborateurs à inclure. Chacun peut appartenir à plusieurs groupes.</p>
                @endif
                <div class="d-flex align-items-center flex-wrap gap-3 mt-4">
                    <input type="search" class="form-control w-auto flex-grow-1" id="member-search" aria-label="Rechercher un collaborateur" placeholder="Rechercher par nom ou e-mail">
                    @unless ($readOnly)
                        <label class="form-check mb-0"><input type="checkbox" class="form-check-input" id="members-only"> Membres uniquement</label>
                    @endunless
                </div>
            </div>
            <div class="list-group list-group-flush overflow-auto" style="max-height: 52vh">
                @foreach ($users as $user)
                    @continue($readOnly && !in_array($user->id, $members))
                    <div class="list-group-item d-flex gap-3 align-items-center px-4 py-3 flex-wrap {{ $readOnly ? '' : 'list-group-item-action' }}" data-user>
                        @unless ($readOnly)
                            <input class="form-check-input mt-0" type="checkbox" name="members[]" id="member-{{ $user->id }}" value="{{ $user->id }}" @checked(in_array($user->id, $checked))>
                        @endunless
                        <label class="flex-grow-1 text-break" @unless ($readOnly) for="member-{{ $user->id }}" @endunless data-identity>
                            <span class="d-block fw-semibold">{{ $user->name }}</span>
                            <span class="small text-body-secondary">{{ $user->email }}</span>
                        </label>
                        <span class="d-flex flex-wrap gap-1">
                            @foreach ($user->groups as $membership)
                                @unless ($membership->is($selected) || $membership->slug === \App\Models\Group::USER)
                                    <span class="badge bg-body-tertiary text-body-secondary border">{{ $membership->name }}</span>
                                @endunless
                            @endforeach
                        </span>
                        @if ($readOnly && $customGroups->isNotEmpty())
                            <button type="button" class="btn btn-sm btn-outline-primary" data-edit="{{ route('groups.memberships', $user) }}"
                                    data-groups="{{ $user->groups->pluck('id')->join(',') }}" aria-label="Modifier les groupes de {{ $user->name }}">Modifier les groupes</button>
                        @endif
                    </div>
                @endforeach
                <p id="no-results" class="px-4 py-3 mb-0 text-body-secondary" hidden>Aucun collaborateur trouvé.</p>
            </div>
            <div class="card-footer p-3 d-flex align-items-center flex-wrap gap-2">
                <span class="me-auto small text-body-secondary" id="member-count" role="status"></span>
                @unless ($readOnly)
                    @if ($selected->exists)
                        <button class="btn btn-outline-danger" form="delete-group">Supprimer le groupe</button>
                    @endif
                    <button class="btn btn-primary">{{ $selected->exists ? 'Enregistrer' : 'Créer le groupe' }}</button>
                @endunless
            </div>
        </form>
        @if ($selected->exists && !$readOnly)
            <form method="post" id="delete-group" action="{{ route('groups.destroy', $selected) }}" onsubmit="return confirm('Supprimer ce groupe ? Les comptes seront conservés.')">
                @csrf @method('DELETE')
            </form>
        @endif
    </section>
</div>
@if ($readOnly && $customGroups->isNotEmpty())
    <dialog id="memberships" class="bg-body text-body rounded-3 shadow border p-4" style="width:min(28rem,95vw)" aria-labelledby="membership-title">
        <form method="post">
            @csrf @method('PUT')
            <h2 class="h5" id="membership-title"></h2>
            <p class="form-text">Le groupe Tous est attribué automatiquement.</p>
            @foreach ($customGroups as $group)
                <label class="form-check py-1 text-break">
                    <input type="checkbox" class="form-check-input" name="groups[]" value="{{ $group->id }}">
                    {{ $group->name }}
                </label>
            @endforeach
            <div class="d-flex justify-content-end gap-2 mt-4">
                <button class="btn btn-outline-secondary" type="button" onclick="this.closest('dialog').close()">Annuler</button>
                <button class="btn btn-primary">Enregistrer</button>
            </div>
        </form>
    </dialog>
@endif
@endsection
@push('scripts')
<script>
    const search = document.getElementById('member-search');
    const onlyMembers = document.getElementById('members-only');
    const rows = [...document.querySelectorAll('[data-user]')];
    const normalize = value => value.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
    function filterMembers() {
        const query = normalize(search.value.trim());
        let members = 0, visible = 0;
        for (const row of rows) {
            const member = row.querySelector('input')?.checked ?? true;
            if (member) members++;
            row.hidden = (onlyMembers?.checked && !member) || !normalize(row.querySelector('[data-identity]').textContent).includes(query);
            if (!row.hidden) visible++;
        }
        document.getElementById('member-count').textContent = members + (members > 1 ? ' membres' : ' membre');
        document.getElementById('no-results').hidden = visible > 0;
    }
    search.addEventListener('input', filterMembers);
    document.querySelectorAll('#members-only, [data-user] input').forEach(box => box.addEventListener('change', filterMembers));
    const dialog = document.getElementById('memberships');
    document.querySelectorAll('[data-edit]').forEach(button => button.addEventListener('click', () => {
        const ids = button.dataset.groups.split(',');
        dialog.querySelector('form').action = button.dataset.edit;
        dialog.querySelector('h2').textContent = button.getAttribute('aria-label');
        dialog.querySelectorAll('input[type=checkbox]').forEach(box => box.checked = ids.includes(box.value));
        dialog.showModal();
    }));
    filterMembers();
</script>
@endpush

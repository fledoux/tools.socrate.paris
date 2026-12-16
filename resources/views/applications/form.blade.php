@extends('applications.layout')
@section('content')
@php
    $returnRoute = $shared ? 'applications.admin.index' : 'applications.index';
    $storeRoute = $shared ? 'applications.admin.store' : 'applications.store';
    $pending = $application->status === 'pending';
@endphp
<a href="{{ route($returnRoute) }}">← {{ $shared ? 'Administration' : 'Mes applications' }}</a>
<h1 class="h2 my-4">{{ $application->exists ? 'Modifier' : 'Ajouter' }} une application {{ $shared ? 'commune' : 'personnelle' }}</h1>
<form class="card card-body p-4" method="post" enctype="multipart/form-data"
      action="{{ $application->exists ? route('applications.update', $application) : route($storeRoute) }}">
    @csrf
    @if ($application->exists)
        @method('PUT')
    @endif
    <div class="row g-3">
        <label class="col-md-6">Nom
            <input class="form-control" name="name" required maxlength="120" value="{{ old('name', $application->name) }}">
        </label>
        <label class="col-md-6">Catégorie
            <select class="form-select" name="category_id" required>
                <option value="">Choisir une catégorie</option>
                @foreach ($categories as $id => $name)
                    <option value="{{ $id }}" @selected(old('category_id', $application->category_id) == $id)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label>Description courte
            <input class="form-control" name="description" required maxlength="255" value="{{ old('description', $application->description) }}">
        </label>
        <label>Description détaillée
            <textarea class="form-control" name="details" maxlength="5000">{{ old('details', $application->details) }}</textarea>
        </label>
        @foreach (['url' => 'Connexion', 'documentation' => 'Documentation (facultatif)'] as $field => $label)
            <label class="col-md-6">{{ $label }}
                <input type="url" class="form-control" name="{{ $field }}" placeholder="https://" maxlength="2048"
                       value="{{ old($field, $application->$field) }}" @required(!$shared && $field === 'url')>
            </label>
        @endforeach
        <small class="text-body-secondary">Privilégiez HTTPS. Ne saisissez aucun mot de passe ni lien contenant un jeton.</small>
        <label class="col-md-6">Logo personnalisé (PNG, JPEG ou WebP, 256 Ko et 1 024 px maximum)
            <input type="file" class="form-control" name="logo" accept="image/png,image/jpeg,image/webp">
        </label>
        <div class="col-md-6 align-self-end">
            @if ($application->logo)
                <img width="36" height="36" src="{{ $application->logo }}" alt="Logo actuel">
                <label><input type="checkbox" name="remove_logo" value="1"> Retirer le logo</label>
            @endif
            <div>
                <small class="text-body-secondary" id="site-icon-hint">Sans logo personnalisé, l’icône du site est utilisée automatiquement.</small>
                <label hidden id="local-icon-option"><input type="checkbox" name="favicon" value="1" @checked(old('favicon', $errors->any() ? false : ($application->favicon)))>
                    Préférer l’icône locale à celle du site</label>
                <img hidden id="preview" referrerpolicy="no-referrer" alt="" width="24" height="24">
            </div>
        </div>
        @if ($shared)
            <label class="col-md-4">Périmètre
                <select class="form-select" name="visibility">
                    <option value="group">Groupe</option>
                    <option value="agency" @selected(old('visibility', $application->visibility) === 'agency')>Agence</option>
                </select>
            </label>
            <label class="col-md-4">Publication
                <select class="form-select" name="status">
                    @foreach (\App\Models\Application::STATES as $key => $label)
                        @if ($pending ? in_array($key, ['pending','published','rejected']) : !in_array($key, ['pending', 'rejected']) && ($application->status !== 'rejected' || $key !== 'draft'))
                            <option value="{{ $key }}" @selected(old('status', $application->status === 'rejected' ? 'archived' : $application->status) === $key)>{{ $label }}</option>
                        @endif
                    @endforeach
                </select>
            </label>
            <label class="col-md-2">Ordre
                <input type="number" min="0" max="1000000" required name="position" class="form-control" value="{{ old('position', $application->position ?? 0) }}">
            </label>
            <label class="col-md-2 align-self-center"><input type="checkbox" name="active" value="1" @checked(old('active', $errors->any() ? false : ($application->active ?? true)))> Active</label>
            @if ($supportsForcedFavorites)
                <div class="col-12">
                    <label class="fw-semibold">
                        <input type="checkbox" name="forced_favorite" value="1"
                               @checked(old('forced_favorite', $errors->any() ? false : $application->forced_favorite))>
                        Forcer l’ajout aux favoris
                    </label>
                    <div class="form-text">L’application apparaîtra en tête des favoris de tous les collaborateurs autorisés, selon l’ordre défini ci-dessus. Ils ne pourront ni la déplacer ni la retirer.</div>
                </div>
            @else
                <p class="text-body-secondary mb-0">Les favoris imposés seront disponibles après la mise à jour de la base de données.</p>
            @endif
            <fieldset class="col-md-6">
                <legend class="fs-6">Agences (périmètre Agence uniquement)</legend>
                @forelse ($agencies as $id => $name)
                    <label class="d-block"><input type="checkbox" name="agencies[]" value="{{ $id }}" @checked(in_array($id, (array) old('agencies', $errors->any() ? [] : ($selectedAgencies))))> {{ $name }}</label>
                @empty
                    Aucune agence configurée.
                @endforelse
            </fieldset>
            <fieldset class="col-md-6">
                <legend class="fs-6">Restreindre aux groupes cochés (aucun = tous)</legend>
                @foreach ($groups as $id => $name)
                    <label class="d-block"><input type="checkbox" name="groups[]" value="{{ $id }}" @checked(in_array($id, (array) old('groups', $errors->any() ? [] : ($selectedGroups))))> {{ $name }}</label>
                @endforeach
            </fieldset>
            @if ($pending)
            <label>Motif obligatoire en cas de refus
                <textarea class="form-control" name="reason" maxlength="1000">{{ old('reason') }}</textarea>
            </label>
            @endif
        @endif
    </div>
    <div class="mt-4"><button class="btn btn-success">Enregistrer</button></div>
</form>
@if ($application->exists && !$pending)
    <form method="post" class="mt-3" action="{{ route('applications.destroy', $application) }}" onsubmit="return confirm('Supprimer cette application ?')">
        @csrf @method('DELETE')
        <button class="btn btn-outline-danger">Supprimer l’application</button>
    </form>
@endif
@endsection
@push('scripts')
<script>
    const localIcons = @js(\App\Models\Application::localIcons());
    function previewIcon() {
        const image = $('#preview').prop('hidden', true);
        $('#local-icon-option').prop('hidden', true);
        $('#site-icon-hint').prop('hidden', false);
        if ($('[name=logo]').val() || $('[name=remove_logo]:not(:checked)').length) return;
        try {
            const url = new URL($('[name=url]').val());
            if (['https:', 'http:'].includes(url.protocol) && !url.username && !url.password) {
                const hasLocalIcon = Object.hasOwn(localIcons, url.hostname);
                $('#local-icon-option').prop('hidden', !hasLocalIcon);
                $('#site-icon-hint').prop('hidden', hasLocalIcon);
                const useLocalIcon = hasLocalIcon && $('[name=favicon]').is(':checked');
                const siteIcon = @js(route('applications.icon')) + '?site=' + encodeURIComponent(url.origin);
                image.attr('src', useLocalIcon ? localIcons[url.hostname] : siteIcon).prop('hidden', false);
            }
        } catch {}
    }
    $('#preview').on('error', function () { this.hidden = true; });
    $('[name=url], [name=favicon], [name=logo], [name=remove_logo]').on('change', previewIcon);
    previewIcon();
</script>
@endpush

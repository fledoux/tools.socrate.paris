@extends('applications.layout')
@section('content')
<a href="{{ route('applications.index') }}">← Mes applications</a>
<div class="d-flex flex-wrap align-items-center justify-content-between gap-2 my-4">
    <h1 class="h2 mb-0">Administration des applications</h1>
    <a class="btn btn-success" href="{{ route('applications.admin.create') }}">Ajouter une application</a>
</div>
@foreach (['agencies' => 'Agences, entités et membres', 'application_categories' => 'Catégories'] as $directory => $label)
    <details class="card p-3 mb-3">
        <summary class="fw-semibold">{{ $label }}</summary>
        @foreach (collect($$directory)->prepend(null) as $item)
            <form method="post" class="d-flex align-items-start flex-wrap gap-2 py-2 border-top" action="{{ route('applications.admin.directory', [$directory, $item?->id]) }}">
                @csrf
                <input class="form-control w-auto" aria-label="Nom" name="name" maxlength="100" required value="{{ $item?->name }}" placeholder="Nouveau nom">
                @if ($directory === 'agencies')
                    <details class="p-2">
                        <summary>Collaborateurs</summary>
                        @foreach ($users as $id => $email)
                            <label class="d-block"><input type="checkbox" name="members[]" value="{{ $id }}" @checked($members->get($item?->id)?->contains('user_id', $id))> {{ $email }}</label>
                        @endforeach
                    </details>
                @endif
                <button class="btn btn-outline-primary">{{ $item ? 'Enregistrer' : 'Ajouter' }}</button>
                @if ($item)
                    <button class="btn btn-outline-danger" name="delete" value="1" onclick="return confirm('Supprimer cet élément ?')">Supprimer</button>
                @endif
            </form>
        @endforeach
    </details>
@endforeach
<div class="card table-responsive">
    <table class="table align-middle mb-0">
        <thead><tr><th>Ordre</th><th>Application</th><th>Périmètre</th><th>Publication</th><th>Créateur</th></tr></thead>
        <tbody>
        @foreach ($applications as $app)
            <tr @class(['table-warning' => $app->status === 'pending'])>
                <td>{{ $app->position }}</td>
                <td><a href="{{ route('applications.edit', $app) }}">{{ $app->name }}</a>
                    @if ($app->forced_favorite)
                        <span class="badge text-bg-secondary">Favori imposé</span>
                    @endif
                </td>
                <td>{{ $app::SCOPES[$app->visibility] }}</td>
                <td>{{ $app::STATES[$app->status] }} {{ $app->active ? '' : '· Inactive' }}</td>
                <td>{{ $users[$app->user_id] ?? '—' }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endsection

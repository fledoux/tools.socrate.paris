<dialog id="link-picker" class="bg-body text-body border rounded-3 shadow p-0" aria-labelledby="link-heading">
    <form method="dialog" class="p-4">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <h2 class="h5 mb-0" id="link-heading">Insérer un lien</h2>
            <button type="button" class="btn-close" aria-label="Fermer" data-dismiss></button>
        </div>
        <label class="form-label" for="link-target">Destination</label>
        <select class="form-select mb-3" id="link-target">
            <option value="">Adresse web (HTTP ou HTTPS)</option>
            <optgroup label="Mes applications">
                @foreach ($applications as $app)
                    <option value="{{ route('applications.open', $app, false) }}" data-scope="{{ $app->visibility }}">{{ $app->name }}</option>
                @endforeach
            </optgroup>
            <optgroup label="Outils internes">
                @foreach (['dashboard'=>'Tableau de bord','applications.index'=>'Mes applications','gmail-signatures'=>'Signature Gmail','support-request'=>'Assistance informatique','support-request.history'=>'Mes demandes','knowledge.index'=>'Base de connaissances','xerox-order.history'=>'Historique des commandes Xerox'] as $name=>$title)
                    <option value="{{ route($name, [], false) }}">{{ $title }}</option>
                @endforeach
                @can('place-xerox-orders')
                    <option value="{{ route('xerox-order', [], false) }}">Commander des consommables Xerox</option>
                @endcan
                @can('manage-xerox-catalog')
                    <option value="{{ route('xerox-catalog.index', [], false) }}">Catalogue Xerox</option>
                @endcan
                @can('manage-applications')
                    <option value="{{ route('applications.admin.index', [], false) }}">Administration des applications</option>
                @endcan
            </optgroup>
        </select>
        <div id="web-address" class="mb-3">
            <label class="form-label" for="link-url">Adresse du site</label>
            <input id="link-url" type="url" required maxlength="2048" placeholder="https://" class="form-control">
        </div>
        <label class="form-label" for="link-label">Texte du lien</label>
        <input class="form-control" id="link-label" placeholder="Par défaut, le nom ou l’adresse">
        <label class="form-check mt-3">
            <input type="checkbox" class="form-check-input" id="link-at-end">
            Ajouter en fin d’article
        </label>
        <div class="form-text">Les droits d’accès de chaque lecteur restent inchangés.</div>
        <div class="d-flex justify-content-end gap-2 mt-4">
            <button class="btn btn-outline-secondary" type="button" data-dismiss>Annuler</button>
            <button class="btn btn-primary" type="submit">Appliquer</button>
        </div>
    </form>
</dialog>

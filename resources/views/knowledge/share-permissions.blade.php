<fieldset id="share-permissions" class="my-3 border-top pt-3" @unless ($isShared) hidden disabled @endunless>
    <legend class="fs-6 fw-semibold">Partage externe par e-mail</legend>
    <p class="form-text mt-0">{{ $article ? 'Les administrateurs peuvent toujours partager les fiches publiées.' : 'Le bouton Partager sera disponible après la première publication.' }}</p>
    @foreach (['external_sharing' => 'Autoriser les lecteurs à partager cette fiche', 'children_external_sharing' => 'Autoriser les lecteurs à partager les sous-articles'] as $field => $label)
        @php
            $setting = $draft ? $draft->{$field} : $article?->{$field};
            $rule = old($field, $setting === null ? 'inherit' : ($setting ? 'allow' : 'deny'));
        @endphp
        <div class="d-flex flex-wrap align-items-baseline gap-2 mb-2" data-share-rule>
            <input type="hidden" name="{{ $field }}" value="{{ $rule }}">
            <label class="form-check form-switch mb-0">
                <input class="form-check-input" type="checkbox" role="switch" @checked($rule === 'allow')>
                {{ $label }}
            </label>
            <span class="text-body-secondary" data-source></span>
            <button type="button" class="btn btn-link btn-sm p-0" hidden>
                {{ $field === 'external_sharing' ? 'Suivre le parent' : 'Suivre cette fiche' }}
            </button>
        </div>
    @endforeach
    <p class="form-text mb-0">Ces choix s’appliquent à la publication. Les sous-articles qui ont leur propre réglage le conservent.</p>
</fieldset>

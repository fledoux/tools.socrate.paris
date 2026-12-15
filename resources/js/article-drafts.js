export function draftSaving(form, uploading, syncBody) {
    const space = document.getElementById('space');
    const status = document.getElementById('draft-status');
    const draftButton = document.getElementById('save-draft');
    const publish = document.getElementById('save');
    const discard = document.getElementById('discard');
    const discardForm = document.getElementById('discard-form');
    const conflict = document.getElementById('draft-conflict');
    const title = document.getElementById('title');
    const draftId = form.elements.draft_id;
    const shared = () => space.value === '1';
    let timer;
    let saving = false;
    let dirty = false;
    let leaving = false;

    function updateButtons() {
        publish.disabled = draftButton.disabled = saving || uploading() || Boolean(conflict);
        discard.disabled = saving || uploading();
        if (space instanceof HTMLSelectElement) {
            space.options[0].disabled = saving || Boolean(draftId.value);
            space.closest('label').hidden = Boolean(draftId.value);
        }
    }

    function changed() {
        dirty = true;
        clearTimeout(timer);
        if (!shared() || conflict || leaving) return;
        status.textContent = 'Modifications non enregistrées';
        timer = setTimeout(saveDraft, 1800);
    }

    function showDraft(data, name, menuTitle) {
        draftId.value = data.id;
        form.elements.draft_version.value = data.version;
        discardForm.elements.version.value = data.version;
        discardForm.action = data.discard;
        discard.hidden = false;
        history.replaceState(history.state, '', data.url);
        const drafts = document.getElementById('drafts');
        drafts.hidden = false;
        let link = drafts.querySelector('[data-draft="' + data.id + '"]');
        if (!link) {
            link = document.createElement('a');
            link.dataset.draft = data.id;
            link.href = data.url;
            link.className = 'tree-link d-flex align-items-center gap-2 py-1 px-2 rounded text-decoration-none';
            link.innerHTML = '<i class="far fa-pen-to-square" aria-hidden="true"></i><span class="text-truncate"></span>';
            document.querySelector('#article-tree [aria-current]')?.removeAttribute('aria-current');
            link.setAttribute('aria-current', 'page');
        }
        link.title = name;
        link.querySelector('span').textContent = menuTitle || name;
        drafts.querySelector('h2').after(link);
    }

    async function saveDraft() {
        if (saving || leaving || conflict || !shared()) return;
        if (uploading()) {
            timer = setTimeout(saveDraft, 1000);
            return;
        }
        clearTimeout(timer);
        if (!syncBody()) return;
        const fields = new FormData(form);
        fields.set('intent', 'draft');
        fields.set('title', title.value.trim() || 'Sans titre');
        saving = true;
        dirty = false;
        updateButtons();
        status.textContent = 'Enregistrement…';
        try {
            const response = await fetch(form.action, {
                method: 'POST', headers: { Accept: 'application/json' }, body: fields,
            });
            const data = await response.json().catch(() => null);
            if (!response.ok || !data?.id) {
                status.textContent = Object.values(data?.errors || {}).flat()[0] || 'Échec de l’enregistrement. Vérifiez votre session.';
                dirty = true;
                return;
            }
            showDraft(data, fields.get('title'), fields.get('menu_title')?.trim());
            if (dirty) changed();
            else status.textContent = 'Brouillon enregistré';
        } catch {
            dirty = true;
            status.textContent = 'Enregistrement interrompu. Réessayez avant de quitter.';
        } finally {
            saving = false;
            updateButtons();
        }
    }

    function submit(event) {
        if (saving || conflict) {
            event.preventDefault();
        } else if (shared() && event.submitter !== publish) {
            event.preventDefault();
            saveDraft();
        } else if (!syncBody()) {
            event.preventDefault();
        } else {
            leaving = true;
            clearTimeout(timer);
        }
    }

    document.getElementById('article-options').addEventListener('input', changed);
    discardForm.addEventListener('submit', event => {
        if (event.defaultPrevented) return;
        leaving = true;
        clearTimeout(timer);
    });
    document.addEventListener('keydown', event => {
        if (!(event.metaKey || event.ctrlKey) || event.key.toLowerCase() !== 's') return;
        event.preventDefault();
        const button = shared() ? draftButton : publish;
        if (!button.disabled && !document.querySelector('dialog[open]')) form.requestSubmit(button);
    });
    window.addEventListener('beforeunload', event => {
        if (leaving || !(dirty || saving || uploading())) return;
        event.preventDefault();
        event.returnValue = true;
    });

    return { changed, submit, updateButtons };
}

export function isWebAddress(value) {
    if (!/^https?:\/\//i.test(value) || /[\s\\]/.test(value)) return false;
    try {
        const url = new URL(value);
        return Boolean(url.hostname && !url.username && !url.password);
    } catch {
        return false;
    }
}

export function linkPicker(editor) {
    const dialog = document.getElementById('link-picker');
    const target = document.getElementById('link-target');
    const url = document.getElementById('link-url');
    const label = document.getElementById('link-label');
    const append = document.getElementById('link-at-end');
    let original;

    function updateDestination() {
        document.getElementById('web-address').hidden = url.disabled = Boolean(target.value);
        label.placeholder = target.value ? target.selectedOptions[0].textContent : 'Par défaut, l’adresse du site';
        url.setCustomValidity('');
    }
    target.addEventListener('change', updateDestination);
    url.addEventListener('input', () => url.setCustomValidity(''));
    dialog.querySelectorAll('[data-dismiss]').forEach(button => button.addEventListener('click', () => dialog.close()));
    dialog.addEventListener('close', () => editor.commands.focus());
    dialog.querySelector('form').addEventListener('submit', event => {
        event.preventDefault();
        if (!target.value && !isWebAddress(url.value.trim())) {
            url.setCustomValidity('Saisissez une adresse HTTP ou HTTPS sans identifiants.');
            url.reportValidity();
            return;
        }
        const href = target.value || new URL(url.value.trim()).href;
        const text = label.value.trim() || (target.value ? target.selectedOptions[0].textContent.trim() : href);
        const link = { type: 'text', text, marks: [{ type: 'link', attrs: { href } }] };
        dialog.close();
        const chain = editor.chain().focus();
        if (append.checked) {
            chain.insertContentAt(editor.state.doc.content.size, { type: 'paragraph', content: [link] }).scrollIntoView().run();
        } else if (original && text === original) {
            chain.setLink({ href }).run();
        } else {
            chain.insertContent(link).unsetLink().run();
        }
    });

    return () => {
        append.checked = false;
        const shared = document.getElementById('space').value === '1';
        target.querySelectorAll('[data-scope="personal"]').forEach(option => {
            option.disabled = option.hidden = shared;
        });
        if (editor.isActive('link')) editor.commands.extendMarkRange('link');
        const { from, to } = editor.state.selection;
        original = editor.state.doc.textBetween(from, to, ' ');
        const href = editor.getAttributes('link').href || '';
        target.value = [...target.options].some(option => option.value === href && !option.disabled) ? href : '';
        url.value = isWebAddress(href) ? href : '';
        label.value = original;
        updateDestination();
        dialog.showModal();
        (target.value ? target : url).focus();
    };
}

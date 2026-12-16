const tree = document.getElementById('article-tree');
const status = document.getElementById('tree-status');
const library = tree.closest('aside');
let moving = false;
let drag;
let feedback;
let suppressClick = false;

function message(text, temporary = false) {
    clearTimeout(feedback);
    status.textContent = text;
    if (temporary) feedback = setTimeout(() => status.textContent = '', 4000);
}

function expand(button, open) {
    document.getElementById(button.getAttribute('aria-controls')).hidden = !open;
    button.setAttribute('aria-expanded', String(open));
}

tree.addEventListener('click', event => {
    if (suppressClick) {
        event.preventDefault();
        return;
    }
    const button = event.target.closest('.branch');
    if (button) expand(button, button.getAttribute('aria-expanded') !== 'true');
});

async function refreshTree(id, keyboard) {
    const expanded = [...tree.querySelectorAll('.branch[aria-expanded=true]')].map(button => button.getAttribute('aria-controls'));
    const response = await fetch(location.href);
    const page = new DOMParser().parseFromString(await response.text(), 'text/html');
    const fresh = page.getElementById('article-tree');
    if (!fresh) throw new Error('Déplacement enregistré. Rechargez la page pour actualiser le menu.');
    tree.replaceChildren(...fresh.children);
    const moved = tree.querySelector('[data-node="' + id + '"]');
    for (const button of tree.querySelectorAll('.branch')) {
        const key = button.getAttribute('aria-controls');
        if (expanded.includes(key) || document.getElementById(key).contains(moved)) expand(button, true);
    }
    const editor = document.getElementById('article-form');
    if (editor) {
        const previous = editor.elements.original_parent_id;
        if (previous && editor.dataset.article === id) {
            const parent = moved.parentElement.closest('[data-node]')?.dataset.node || '';
            if (editor.elements.parent_id.value === previous.value) {
                editor.elements.parent_id.value = parent;
            }
            previous.value = parent;
        }
        editor.elements.parent_id.dispatchEvent(new Event('change'));
        const breadcrumb = page.querySelector('nav[aria-label="Fil d’Ariane"]');
        breadcrumb.querySelector('#current-title').textContent = document.getElementById('current-title').textContent;
        document.querySelector('nav[aria-label="Fil d’Ariane"]').replaceWith(breadcrumb);
    } else {
        document.querySelector('main').replaceWith(page.querySelector('main'));
    }
    if (keyboard) moved.querySelector('.tree-grip').focus({ preventScroll: true });
    moved.querySelector('.tree-row').scrollIntoView({ block: 'nearest' });
}

async function move(node, target, placement, keyboard = false) {
    if (moving || !target || node.contains(target)) return;
    const destination = placement === 'inside' ? target : target.parentElement;
    if (!node.hasAttribute('data-independent')) {
        const previous = node.parentElement.closest('[data-restricted], [data-independent]');
        const keepsRestriction = previous?.contains(destination)
            && previous.closest('[data-independent]') === destination.closest('[data-independent]');
        if (previous?.hasAttribute('data-restricted') && !keepsRestriction
            && !confirm('Ce déplacement peut élargir l’accès à l’article et à ses sous-articles. Confirmer le déplacement ?')) return;
    }
    moving = true;
    message('Déplacement…');
    try {
        const response = await fetch(node.querySelector('.tree-grip').dataset.move, {
            method: 'PATCH',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content },
            body: JSON.stringify({ placement, target_id: target.dataset.node }),
        });
        if (response.status !== 204) {
            const data = await response.json().catch(() => ({}));
            throw new Error(Object.values(data.errors || {}).flat()[0] || 'Déplacement impossible. Actualisez le menu.');
        }
        await refreshTree(node.dataset.node, keyboard);
        message('Déplacement enregistré.', true);
    } catch (error) {
        message(error.message, true);
    } finally {
        moving = false;
    }
}

tree.addEventListener('keydown', event => {
    const node = event.target.closest('.tree-grip')?.closest('[data-node]');
    if (!node || !event.key.startsWith('Arrow')) return;
    event.preventDefault();
    const parent = node.parentElement.closest('[data-node]');
    if (event.key === 'ArrowUp') move(node, node.previousElementSibling, 'before', true);
    if (event.key === 'ArrowDown') move(node, node.nextElementSibling, 'after', true);
    if (event.key === 'ArrowLeft') move(node, parent, 'after', true);
    if (event.key === 'ArrowRight') move(node, node.previousElementSibling, 'inside', true);
});

tree.addEventListener('pointerdown', event => {
    if (moving || drag || event.button !== 0 || !event.isPrimary) return;
    const row = event.target.closest('.tree-row');
    if (!row?.querySelector('.tree-grip')) return;
    if (!event.target.closest('.tree-grip') && (event.pointerType !== 'mouse' || !event.target.closest('.tree-link'))) return;
    drag = { node: row.parentElement, pointer: event.pointerId, x: event.clientX, y: event.clientY };
});

function dropPosition(node, x, y, indent) {
    const row = document.elementFromPoint(x, y)?.closest('.tree-row, [data-root]');
    if (!row || !tree.contains(row)) return null;
    const target = row.closest('[data-node]');
    if (!target) return row.dataset.root === node.dataset.space ? { row, target: row, placement: 'root' } : null;
    if (target.dataset.space !== node.dataset.space || (target !== node && node.contains(target))) return null;

    const rect = row.getBoundingClientRect();
    const ratio = (y - rect.top) / rect.height;
    if (indent && (target === node || ratio < .28)) {
        const previous = target.previousElementSibling;
        if (previous && previous !== node) {
            return { row: previous.querySelector('.tree-row'), target: previous, placement: 'inside' };
        }
    }
    if (target === node) return null;
    const placement = ratio < .28 ? 'before' : ratio > .72 && !indent ? 'after' : 'inside';
    return { row, target, placement };
}

document.addEventListener('pointermove', event => {
    if (!drag || drag.pointer !== event.pointerId) return;
    const { node } = drag;
    const x = event.clientX, y = event.clientY;
    if (!drag.active) {
        if (Math.hypot(x - drag.x, y - drag.y) < 5) return;
        drag.active = true;
        tree.setPointerCapture(event.pointerId);
        tree.classList.add('tree-dragging');
        node.classList.add('tree-moving');
    }
    const bounds = library.getBoundingClientRect();
    if (y < bounds.top + 32) library.scrollTop -= 12;
    if (y > bounds.bottom - 32) library.scrollTop += 12;
    const position = dropPosition(node, x, y, x - drag.x >= 20);
    if (position && position.row === drag.row && position.placement === drag.placement) return;
    clearTimeout(drag.expandTimer);
    drag.row?.removeAttribute('data-drop');
    drag.row = null;
    if (!position) return;
    const { row, placement } = position;
    const branch = row.querySelector('.branch[aria-expanded=false]');
    if (branch && placement === 'inside') {
        drag.expandTimer = setTimeout(() => expand(branch, true), 650);
    }
    row.dataset.drop = placement;
    Object.assign(drag, position);
});

function finish(drop) {
    if (!drag) return;
    const { node, row, active, target, placement } = drag;
    clearTimeout(drag.expandTimer);
    drag = null;
    tree.classList.remove('tree-dragging');
    node.classList.remove('tree-moving');
    row?.removeAttribute('data-drop');
    if (active) {
        suppressClick = true;
        setTimeout(() => suppressClick = false, 0);
        if (drop && row) move(node, target, placement);
    }
}

document.addEventListener('pointerup', event => {
    if (event.pointerId === drag?.pointer) finish(true);
});
document.addEventListener('pointercancel', () => finish(false));
window.addEventListener('blur', () => finish(false));
document.addEventListener('keydown', event => {
    if (event.key === 'Escape') finish(false);
});

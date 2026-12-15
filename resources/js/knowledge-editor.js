import '../css/knowledge-editor.css';
import { ArticleDocument, ArticleTitle, focusBody, updateFields } from './article-title.js';
import { Editor } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { BubbleMenu } from '@tiptap/extension-bubble-menu';
import { DragHandle } from '@tiptap/extension-drag-handle';
import { Image } from '@tiptap/extension-image';
import { TableKit } from '@tiptap/extension-table';
import { NodeSelection } from '@tiptap/pm/state';
import { linkPicker, isWebAddress } from './article-links.js';
import { draftSaving } from './article-drafts.js';

const root = document.getElementById('visual-editor');
const blocks = document.getElementById('blocks');
const title = document.getElementById('title');
const field = document.getElementById('body');
const form = document.getElementById('article-form');
const token = form.elements.namedItem('_token').value;
const menu = document.getElementById('format-menu');
const grip = document.getElementById('block-grip');
const type = document.getElementById('block-type');
const error = document.getElementById('editor-error');
const preview = document.getElementById('preview');
const toggle = document.getElementById('preview-toggle');
const imageInput = document.getElementById('article-image');
const tools = document.getElementById('editor-tools');
const insertMenu = document.getElementById('insert-menu');
const undo = tools.querySelector('[data-command="undo"]');
const redo = tools.querySelector('[data-command="redo"]');
let hovered = -1;
let uploading = false;
const drafts = draftSaving(form, () => uploading);

function updateDocumentState(editor) {
    const doc = editor.state.doc;
    blocks.toggleAttribute('data-empty-title', !doc.firstChild.content.size);
    blocks.toggleAttribute('data-empty-body', doc.childCount === 2
        && doc.lastChild.type.name === 'paragraph' && !doc.lastChild.content.size);
    undo.disabled = !editor.can().undo();
    redo.disabled = !editor.can().redo();
}

function updateControls(editor) {
    document.getElementById('move-actions').hidden = !(editor.state.selection instanceof NodeSelection);
    document.getElementById('table-actions').hidden = !editor.isActive('table') || !preview.hidden;
    type.value = editor.isActive('heading', { level: 2 }) ? 'h2' :
        editor.isActive('heading', { level: 3 }) ? 'h3' : editor.isActive('blockquote') ? 'blockquote' : 'p';
    menu.querySelectorAll('[data-command]').forEach(button => {
        button.setAttribute('aria-pressed', String(editor.isActive(button.dataset.command)));
    });
}

const initial = blocks.innerHTML;
blocks.replaceChildren();
const editor = new Editor({
    element: blocks,
    content: initial,
    extensions: [
        ArticleDocument,
        ArticleTitle,
        StarterKit.configure({
            document: false,
            link: {
                openOnClick: false,
                defaultProtocol: 'https',
                isAllowedUri: href => isWebAddress(href) || /^(\/(?![\/\\])|#|mailto:)/i.test(href),
            },
        }),
        TableKit.configure({ table: { resizable: false } }),
        Image.configure({ allowBase64: false }),
        BubbleMenu.configure({
            element: menu,
            appendTo: () => document.body,
            updateDelay: 80,
            shouldShow: ({ editor, view, state, from }) =>
                (view.hasFocus() || menu.contains(document.activeElement)) && !state.selection.empty
                && from >= state.doc.firstChild.nodeSize && editor.isEditable,
            options: { placement: 'top-start', offset: 8, flip: true, shift: { padding: 8 } },
        }),
        DragHandle.configure({
            render: () => grip,
            computePositionConfig: { placement: 'left-start' },
            onNodeChange: ({ pos }) => {
                hovered = pos;
                grip.toggleAttribute('data-title', pos === 0);
            },
        }),
    ],
    editorProps: {
        attributes: { 'aria-label': 'Titre et contenu de l’article', role: 'textbox', 'aria-multiline': 'true' },
        transformPastedHTML(html) {
            const template = document.createElement('template');
            template.innerHTML = html;
            template.content.querySelectorAll('img,iframe,video,audio,source,object,style,script').forEach(node => node.remove());
            return template.innerHTML;
        },
        handlePaste(view, event) {
            const file = event.clipboardData?.files[0];
            if (!file) return false;
            uploadImage(file);
            return true;
        },
        handleDrop(view, event, slice, moved) {
            const file = event.dataTransfer?.files[0];
            if (moved || !file) return false;
            const target = view.posAtCoords({ left: event.clientX, top: event.clientY });
            if (target) editor.commands.setTextSelection(target.pos);
            uploadImage(file);
            return true;
        },
        handleKeyDown(view, event) {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                focusBody(editor);
                chooseLink();
                return true;
            }
            return false;
        },
    },
    onUpdate({ editor }) {
        updateDocumentState(editor);
        updateFields(editor, title, field, root.dataset.prefix);
        drafts.changed();
        error.textContent = field.value.length > 100000 ? 'Article trop long. Réduisez le contenu.' : '';
        updateControls(editor);
    },
    onSelectionUpdate: ({ editor }) => updateControls(editor),
});

const chooseLink = linkPicker(editor);
updateDocumentState(editor);
document.addEventListener('click', event => {
    if (!insertMenu.contains(event.target)) insertMenu.open = false;
});
insertMenu.addEventListener('keydown', event => {
    if (event.key === 'Escape') {
        insertMenu.open = false;
        insertMenu.querySelector('summary').focus();
    }
});
grip.addEventListener('click', () => {
    if (hovered > 0 && hovered < editor.state.doc.content.size) {
        editor.chain().focus().setNodeSelection(hovered).run();
    }
});

function moveBlock(up) {
    const { selection, tr } = editor.state;
    const { node, from, to, $from, $to } = selection;
    if (!node || $from.depth !== 0) return;
    const adjacent = up ? $from.nodeBefore : $to.nodeAfter;
    if (!adjacent || adjacent.type.name === 'articleTitle') return;
    const position = from + (up ? -adjacent.nodeSize : adjacent.nodeSize);
    tr.delete(from, to).insert(position, node);
    editor.view.dispatch(tr.setSelection(NodeSelection.create(tr.doc, position)).scrollIntoView());
    editor.commands.focus();
}

function runCommand(action) {
    if (['link', 'table', 'image'].includes(action)) focusBody(editor);
    const chain = editor.chain().focus();
    switch (action) {
        case 'link': return chooseLink();
        case 'unlink': return chain.extendMarkRange('link').unsetLink().run();
        case 'bold': return chain.toggleBold().run();
        case 'italic': return chain.toggleItalic().run();
        case 'underline': return chain.toggleUnderline().run();
        case 'strike': return chain.toggleStrike().run();
        case 'bulletList': return chain.toggleBulletList().run();
        case 'orderedList': return chain.toggleOrderedList().run();
        case 'clear': return chain.unsetAllMarks().clearNodes().run();
        case 'undo': return chain.undo().run();
        case 'redo': return chain.redo().run();
        case 'table': return chain.insertTable({ rows: 3, cols: 2, withHeaderRow: true }).run();
        case 'addRowAfter': case 'addColumnAfter': case 'deleteRow': case 'deleteColumn': case 'deleteTable':
            return chain[action]().run();
        case 'image': return imageInput.click();
        case 'up': case 'down': return moveBlock(action === 'up');
        case 'add': return chain.insertContentAt(editor.state.selection.to, { type: 'paragraph' }).run();
        case 'delete': return chain.deleteSelection().run();
    }
}

for (const container of [menu, root, tools]) {
    container.addEventListener('mousedown', event => {
        if (event.target.closest('[data-command]')) event.preventDefault();
    });
    container.addEventListener('click', event => {
        const button = event.target.closest('[data-command]');
        if (!button) return;
        insertMenu.open = false;
        runCommand(button.dataset.command);
    });
}
type.addEventListener('change', () => {
    const chain = editor.chain().focus().clearNodes();
    if (type.value === 'blockquote') chain.setBlockquote();
    if (type.value.startsWith('h')) chain.setHeading({ level: Number(type.value[1]) });
    chain.run();
});

async function uploadImage(file) {
    if (uploading) return;
    if (!['image/png', 'image/jpeg', 'image/webp'].includes(file.type) || file.size > 5 * 1024 * 1024) {
        error.textContent = 'Choisissez une image PNG, JPEG ou WebP de 5 Mo maximum.';
        return;
    }
    const data = new FormData();
    data.append('image', file);
    uploading = toggle.disabled = true;
    drafts.updateButtons();
    error.textContent = 'Envoi de l’image…';
    try {
        const response = await fetch(root.dataset.upload, {
            method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token }, body: data,
        });
        if (!response.ok) throw new Error();
        const { url } = await response.json();
        focusBody(editor);
        editor.chain().focus().setImage({ src: url, alt: file.name }).run();
        error.textContent = '';
    } catch {
        error.textContent = 'Envoi impossible. Vérifiez le format et les dimensions (4 096 px maximum).';
    } finally {
        uploading = toggle.disabled = false;
        drafts.updateButtons();
    }
}
imageInput.addEventListener('change', () => {
    if (imageInput.files.length) uploadImage(imageInput.files[0]);
    imageInput.value = '';
});

toggle.addEventListener('click', async () => {
    const show = preview.hidden;
    error.textContent = '';
    if (show) {
        toggle.disabled = true;
        try {
            const response = await fetch(root.dataset.preview, {
                method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
                body: new URLSearchParams({ body: field.value }),
            });
            if (!response.ok || response.redirected) throw new Error();
            preview.innerHTML = await response.text();
            const heading = document.createElement('h1');
            heading.textContent = title.value || 'Sans titre';
            preview.prepend(heading);
        } catch {
            error.textContent = 'Aperçu indisponible. Votre texte est conservé.';
            return;
        } finally {
            toggle.disabled = false;
        }
    }
    preview.hidden = !show;
    blocks.hidden = show;
    tools.hidden = show;
    toggle.textContent = show ? 'Modifier le texte' : 'Aperçu';
    updateControls(editor);
});
form.addEventListener('submit', event => {
    if (title.value.length > 180) {
        event.preventDefault();
        error.textContent = 'Le titre ne peut pas dépasser 180 caractères.';
        return;
    }
    if (!title.value.trim()) title.value = 'Sans titre';
    if (uploading || field.value.length > 100000) {
        event.preventDefault();
        error.textContent = uploading ? 'Attendez la fin de l’envoi.' : 'Article trop long. Réduisez le contenu.';
        return;
    }
    drafts.submit(event);
});
document.getElementById('editor-status').hidden = true;
if (!title.value) editor.commands.focus('start');
drafts.updateButtons();

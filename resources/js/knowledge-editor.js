import '../css/knowledge-editor.css';
import { ArticleDocument, ArticleTitle, articleBody, focusBody } from './article-title.js';
import { Editor, Mark } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import { Code } from '@tiptap/extension-code';
import { ArticleCodeBlock, ArticleListItem, isCodeSelection } from './article-code.js';
import { BubbleMenu } from '@tiptap/extension-bubble-menu';
import { DragHandle } from '@tiptap/extension-drag-handle';
import { ArticleImage } from './article-image.js';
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
const colorInput = document.getElementById('text-color');
const resetColor = menu.querySelector('[data-command="resetColor"]');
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
const drafts = draftSaving(form, () => uploading, syncBody);

const TextColor = Mark.create({
    name: 'textColor',
    addAttributes: () => ({ color: { default: null, parseHTML: element => element.dataset.color } }),
    parseHTML: () => [{
        tag: 'span[data-color]',
        getAttrs: element => /^#[a-f0-9]{6}$/i.test(element.dataset.color) ? {} : false,
    }],
    renderHTML: ({ mark }) => ['span', {
        'data-color': mark.attrs.color, style: '--article-color:' + mark.attrs.color,
    }, 0],
});

function updateDocumentState(editor) {
    const doc = editor.state.doc;
    blocks.toggleAttribute('data-empty-title', !doc.firstChild.content.size);
    blocks.toggleAttribute('data-empty-body', doc.childCount === 2
        && doc.lastChild.type.name === 'paragraph' && !doc.lastChild.content.size);
    undo.disabled = !editor.can().undo();
    redo.disabled = !editor.can().redo();
}

function updateControls(editor) {
    const image = editor.state.selection.node?.type.name === 'image';
    menu.toggleAttribute('data-image', image);
    if (image) {
        const { width, height } = editor.state.selection.node.attrs;
        document.getElementById('image-size').textContent = width && height ? width + ' × ' + height + ' px' : '';
    }
    document.getElementById('move-actions').hidden = !(editor.state.selection instanceof NodeSelection);
    document.getElementById('table-actions').hidden = !editor.isActive('table') || !preview.hidden;
    const codeBlock = isCodeSelection(editor.state);
    type.value = codeBlock ? 'codeBlock' : editor.isActive('heading', { level: 2 }) ? 'h2' :
        editor.isActive('heading', { level: 3 }) ? 'h3' : editor.isActive('blockquote') ? 'blockquote' : 'p';
    const color = editor.getAttributes('textColor').color;
    colorInput.value = color || '#0d6efd';
    colorInput.parentElement.style.setProperty('--ink', color || 'currentColor');
    resetColor.hidden = !color;
    menu.querySelectorAll('[data-command]').forEach(button => {
        const active = button.dataset.command === 'codeBlock' ? codeBlock : editor.isActive(button.dataset.command);
        button.setAttribute('aria-pressed', String(active));
        button.disabled = codeBlock && ['bold', 'italic', 'underline', 'strike', 'code', 'link', 'unlink'].includes(button.dataset.command);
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
            code: false,
            codeBlock: false,
            listItem: false,
            link: {
                openOnClick: false,
                defaultProtocol: 'https',
                isAllowedUri: href => isWebAddress(href) || /^(\/(?![\/\\])|#|mailto:)/i.test(href),
            },
        }),
        ArticleListItem,
        Code.extend({ excludes: 'code bold italic strike underline link' }),
        ArticleCodeBlock,
        TextColor,
        TableKit.configure({ table: { resizable: false } }),
        ArticleImage,
        BubbleMenu.configure({
            element: menu,
            appendTo: () => document.body,
            updateDelay: 80,
            shouldShow: ({ editor, view, state, from }) =>
                (view.hasFocus() || menu.contains(document.activeElement)) && !state.selection.empty
                && from >= state.doc.firstChild.nodeSize && editor.isEditable,
            options: {
                strategy: 'fixed', placement: 'top-start', offset: 8, flip: true, shift: { padding: 8 },
                onShow: () => menu.showPopover?.(),
            },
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
        title.value = editor.state.doc.firstChild.textContent.trim() || 'Sans titre';
        drafts.changed();
        document.getElementById('current-title').textContent = title.value;
        updateDocumentState(editor);
        error.textContent = '';
        updateControls(editor);
    },
    onSelectionUpdate: ({ editor }) => updateControls(editor),
});

const initialLegacyDoc = field.value.startsWith(root.dataset.prefix) ? null : editor.state.doc;
const originalBody = field.value;

function syncBody() {
    try {
        field.value = editor.state.doc === initialLegacyDoc ? originalBody : articleBody(editor, root.dataset.prefix);
        return true;
    } catch {
        error.textContent = 'Lecture du contenu impossible. Copiez votre texte avant de recharger.';
        return false;
    }
}

const chooseLink = linkPicker(editor);
updateDocumentState(editor);
updateControls(editor);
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
    if (['link', 'table', 'image', 'insertCodeBlock'].includes(action)) focusBody(editor);
    const chain = editor.chain().focus();
    switch (action) {
        case 'resetColor': return chain.unsetMark('textColor').run();
        case 'code': return chain.toggleCode().run();
        case 'codeBlock': return chain.toggleCodeBlock().run();
        case 'insertCodeBlock': {
            const { empty, $from } = editor.state.selection;
            if (!empty || ($from.parent.isTextblock && !$from.parent.content.size)) return chain.setCodeBlock().run();
            return chain.insertContentAt($from.after(1), { type: 'codeBlock' }).run();
        }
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
        case 'resetImage': return chain.resetAttributes('image', ['width', 'height']).run();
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
function applyTextColor() {
    if (!editor.state.selection.empty && !editor.isActive('textColor', { color: colorInput.value })) {
        editor.commands.setMark('textColor', { color: colorInput.value });
    }
}
colorInput.addEventListener('input', applyTextColor);
colorInput.addEventListener('change', () => {
    applyTextColor();
    editor.commands.focus();
});
type.addEventListener('change', () => {
    const chain = editor.chain().focus();
    if (type.value === 'p') {
        if (editor.isActive('blockquote')) chain.unsetBlockquote();
        chain.setParagraph();
    }
    if (type.value === 'codeBlock') chain.setCodeBlock();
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
            const data = new FormData();
            if (!syncBody()) return;
            data.set('body', field.value);
            const response = await fetch(root.dataset.preview, {
                method: 'POST', headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
                body: data,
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
    if (uploading) {
        event.preventDefault();
        error.textContent = 'Attendez la fin de l’envoi.';
        return;
    }
    drafts.submit(event);
});
document.getElementById('editor-status').hidden = true;
if (!title.value) editor.commands.focus('start');
drafts.updateButtons();

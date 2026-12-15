import { Node, getHTMLFromFragment } from '@tiptap/core';

export const ArticleDocument = Node.create({
    name: 'doc',
    topNode: true,
    content: 'articleTitle block+',
});

export const ArticleTitle = Node.create({
    name: 'articleTitle',
    priority: 1000,
    content: 'text*',
    marks: '',
    defining: true,
    selectable: false,
    parseHTML: () => [{ tag: 'h1[data-article-title]' }],
    renderHTML: () => ['h1', { 'data-article-title': '' }, 0],
    addKeyboardShortcuts() {
        return {
            Enter: () => {
                const { state, view } = this.editor;
                const { $from, $to } = state.selection;
                if ($from.parent.type.name !== this.name || !$from.sameParent($to)) return false;
                const tail = $to.parent.textContent.slice($to.parentOffset);
                const tr = state.tr.delete($from.pos, $from.end());
                if (tail || !tr.doc.child(1).isTextblock) {
                    const content = tail ? state.schema.text(tail) : null;
                    tr.insert(tr.doc.firstChild.nodeSize, state.schema.nodes.paragraph.create(null, content));
                }
                view.dispatch(tr);
                return this.editor.commands.setTextSelection(tr.doc.firstChild.nodeSize + 1);
            },
        };
    },
});

export function updateFields(editor, title, field, prefix) {
    const doc = editor.state.doc;
    title.value = doc.firstChild.textContent.trim() || 'Sans titre';
    document.getElementById('current-title').textContent = title.value;
    const body = doc.content.cut(doc.firstChild.nodeSize);
    const empty = body.childCount === 1 && body.firstChild.type.name === 'paragraph' && !body.firstChild.content.size;
    field.value = empty ? '' : prefix + getHTMLFromFragment(body, editor.schema);
}

export function focusBody(editor) {
    const doc = editor.state.doc;
    if (editor.state.selection.from < doc.firstChild.nodeSize) {
        editor.commands.setTextSelection(doc.firstChild.nodeSize + 1);
    }
}

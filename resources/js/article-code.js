import { CodeBlock } from '@tiptap/extension-code-block';
import { ListItem } from '@tiptap/extension-list';

// List boundaries between selected code blocks are not themselves code.
export function isCodeSelection({ doc, selection }) {
    let hasCode = false;
    let hasOtherText = false;
    doc.nodesBetween(selection.from, selection.to, node => {
        if (!node.isTextblock) return;
        if (node.type.name === 'codeBlock') hasCode = true;
        else hasOtherText = true;
        return false;
    });
    return hasCode && !hasOtherText;
}

export const ArticleCodeBlock = CodeBlock.extend({
    marks: 'textColor',
    addCommands() {
        return {
            ...this.parent(),
            toggleCodeBlock: attributes => ({ state, commands }) =>
                isCodeSelection(state) ? commands.setParagraph() : commands.setCodeBlock(attributes),
        };
    },
}).configure({ enableTabIndentation: true });

export const ArticleListItem = ListItem.extend({
    content: '(paragraph | codeBlock | heading) block*',
    addKeyboardShortcuts() {
        const shortcuts = this.parent();
        return {
            ...shortcuts,
            Enter: ({ editor }) => {
                const { empty, $from } = editor.state.selection;
                if (empty && $from.parent.type.name === 'codeBlock' && $from.node(-1).type === this.type
                    && $from.parentOffset > 0 && $from.parentOffset === $from.parent.content.size) {
                    return editor.chain().splitListItem(this.name).setCodeBlock().run();
                }
                return shortcuts.Enter({ editor });
            },
            'Shift-Enter': ({ editor }) => editor.isActive(this.name) && editor.commands.newlineInCode(),
        };
    },
});

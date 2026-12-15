import { Image } from '@tiptap/extension-image';

export const ArticleImage = Image.extend({
    addNodeView() {
        const createView = this.parent();
        if (!createView) return null;

        return props => {
            const view = createView(props);
            const { element, container, wrapper, onUpdate } = view;

            // Tiptap sets pixel sizes on creation and drag. Reapply them on undo, redo and reset.
            function applySize({ width, height }) {
                element.style.width = width ? width + 'px' : '';
                element.style.height = 'auto';
                element.style.aspectRatio = width && height ? width + ' / ' + height : '';
            }
            applySize(props.node.attrs);
            view.onUpdate = (...args) => {
                if (!onUpdate(...args)) return false;
                applySize(view.node.attrs);
                return true;
            };

            for (const handle of wrapper.querySelectorAll('[data-resize-handle]')) {
                const direction = handle.dataset.resizeHandle;
                const corner = direction.includes('-');
                handle.title = corner ? 'Redimensionner en gardant les proportions'
                    : ['left', 'right'].includes(direction) ? 'Ajuster la largeur' : 'Ajuster la hauteur';
                handle.addEventListener('pointerdown', () => {
                    view.preserveAspectRatio = corner;
                    view.maxSize = { width: Math.min(container.clientWidth, 4096), height: 4096 };
                });
            }

            // Tiptap 3.35.2 handles touchmove but commits on mouseup only.
            function finishTouch(event) {
                if (container.dataset.resizeState === 'true') {
                    event.target.dispatchEvent(new MouseEvent('mouseup', { bubbles: true }));
                }
            }
            wrapper.addEventListener('touchend', finishTouch);
            wrapper.addEventListener('touchcancel', finishTouch);
            return view;
        };
    },
}).configure({
    allowBase64: false,
    resize: {
        enabled: true,
        directions: ['left', 'right', 'top', 'bottom', 'top-left', 'top-right', 'bottom-left', 'bottom-right'],
        minWidth: 24,
        minHeight: 24,
    },
});

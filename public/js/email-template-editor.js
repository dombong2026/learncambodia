(() => {
    const root = document.querySelector('[data-email-template-editor]');
    if (!root) return;
    const content = root.querySelector('#email-template-content');
    let target = content.querySelector('#email-subject');
    let selection = null;
    content.addEventListener('focusin', event => {
        if (event.target.matches('#email-subject,[data-editor-visual],[data-editor-source],[data-editor-plain]')) {
            target = event.target;
        }
    });
    document.addEventListener('selectionchange', () => {
        const current = window.getSelection();
        if (target?.isContentEditable && current?.rangeCount && target.contains(current.anchorNode) && target.contains(current.focusNode)) {
            selection = current.getRangeAt(0).cloneRange();
        }
    });
    root.querySelectorAll('[data-email-variable],[data-email-element]').forEach(button => {
        button.addEventListener('mousedown', event => event.preventDefault());
        button.addEventListener('click', () => {
            if (!target || !target.isConnected || target.hidden || !target.getClientRects().length) {
                target = content.querySelector('#email-subject');
                selection = null;
            }
            const variable = button.dataset.emailVariable;
            const kind = button.dataset.emailElement;
            const blocks = {Heading: '<h2>Heading</h2>', Paragraph: '<p>Paragraph text</p>', 'Bullet list': '<ul><li>List item</li></ul>', 'Numbered list': '<ol><li>List item</li></ol>'};
            target.focus();
            if (target.isContentEditable) {
                const current = window.getSelection();
                if (selection && target.contains(selection.commonAncestorContainer)) {
                    current.removeAllRanges();
                    current.addRange(selection);
                } else {
                    const range = document.createRange();
                    range.selectNodeContents(target);
                    range.collapse(false);
                    current.removeAllRanges();
                    current.addRange(range);
                }
                document.execCommand(variable ? 'insertText' : 'insertHTML', false, variable || blocks[kind]);
            } else {
                const value = variable || (target.matches('[data-editor-source]') ? blocks[kind] : kind);
                target.setRangeText(value, target.selectionStart ?? target.value.length, target.selectionEnd ?? target.value.length, 'end');
            }
            target.dispatchEvent(new Event('input', { bubbles: true }));
            root.querySelector('[data-email-element-status]').textContent = 'Element inserted in the selected field.';
        });
    });
})();

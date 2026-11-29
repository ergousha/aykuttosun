/**
 * aykuttosun.org panel zengin metin editörü için özel TipTap düğümleri.
 *
 * Filament 5'in RichEditor'ü TipTap/ProseMirror örneklerini `window.FilamentRichEditor.tiptap` altında
 * paylaştığı için ek npm paketi gerekmez; bütün düğümler modal açmadan doğrudan editör içinde düzenlenir.
 */

function clampFootnoteNumber(value) {
    const parsed = Number.parseInt(String(value ?? ''), 10);

    if (Number.isNaN(parsed) || parsed < 1) {
        return 1;
    }

    return Math.min(999, parsed);
}

function nextFootnoteNumber(doc) {
    const used = new Set();
    const referenced = [];

    doc.descendants((node) => {
        if (node.type.name === 'footnoteBlock') {
            used.add(clampFootnoteNumber(node.attrs.number));
        } else if (node.isText && typeof node.text === 'string') {
            const matches = node.text.matchAll(/\[(\d{1,3})\]/g);

            for (const match of matches) {
                const num = clampFootnoteNumber(match[1]);

                if (!referenced.includes(num)) {
                    referenced.push(num);
                }
            }
        }
    });

    for (const num of referenced) {
        if (!used.has(num)) {
            return { number: num, insertReference: false };
        }
    }

    let max = 0;

    for (const num of used) {
        if (num > max) {
            max = num;
        }
    }

    return { number: Math.min(999, max + 1), insertReference: true };
}

function exitBlockAfter($from, state, dispatch) {
    if ($from.depth < 1) {
        return false;
    }

    const paragraph = state.schema.nodes.paragraph;

    if (!paragraph) {
        return false;
    }

    const afterPos = $from.after(1);
    const tr = state.tr.insert(afterPos, paragraph.create());
    const { TextSelection } = window.FilamentRichEditor.tiptap.pmState;
    tr.setSelection(TextSelection.near(tr.doc.resolve(afterPos + 1)));

    if (dispatch) {
        dispatch(tr.scrollIntoView());
    }

    return true;
}

export default () => {
    const { Extension, Node, mergeAttributes } = window.FilamentRichEditor.tiptap.core;
    const { TextSelection } = window.FilamentRichEditor.tiptap.pmState;

    const ArabicBlock = Node.create({
        name: 'arabicBlock',
        group: 'block',
        content: 'inline*',
        marks: '',
        defining: true,

        parseHTML() {
            return [{ tag: 'p.at-ed-arabic' }, { tag: 'p.ar[dir="rtl"]' }];
        },

        renderHTML({ HTMLAttributes }) {
            return [
                'p',
                mergeAttributes(
                    {
                        class: 'at-ed-arabic',
                        dir: 'rtl',
                        lang: 'ar',
                        'data-block-label': 'Arapça metin',
                    },
                    HTMLAttributes,
                ),
                0,
            ];
        },

        addCommands() {
            return {
                toggleArabicBlock:
                    () =>
                    ({ commands }) =>
                        commands.toggleNode(this.name, 'paragraph'),
            };
        },

        addKeyboardShortcuts() {
            return {
                Enter: ({ editor }) => {
                    const { state } = editor;
                    const { $from, empty } = state.selection;

                    if (!empty || $from.parent.type.name !== this.name) {
                        return false;
                    }

                    if ($from.parent.textContent.trim() === '') {
                        return editor.commands.setNode('paragraph');
                    }

                    return exitBlockAfter($from, state, editor.view.dispatch);
                },
            };
        },
    });

    const CoupletBlock = Node.create({
        name: 'coupletBlock',
        group: 'block',
        content: 'inline*',
        marks: '',
        defining: true,

        parseHTML() {
            return [{ tag: 'p.at-ed-couplet' }, { tag: 'p.r-v' }];
        },

        renderHTML({ HTMLAttributes }) {
            return [
                'p',
                mergeAttributes(
                    {
                        class: 'at-ed-couplet',
                        'data-block-label': 'Beyit',
                    },
                    HTMLAttributes,
                ),
                0,
            ];
        },

        addCommands() {
            return {
                toggleCoupletBlock:
                    () =>
                    ({ commands }) =>
                        commands.toggleNode(this.name, 'paragraph'),
            };
        },

        addKeyboardShortcuts() {
            return {
                Enter: ({ editor }) => {
                    const { state } = editor;
                    const { $from, empty } = state.selection;

                    if (!empty || $from.parent.type.name !== this.name) {
                        return false;
                    }

                    // Boş beyit bloğunda Enter normal paragrafa döner.
                    if ($from.parent.content.size === 0) {
                        return editor.commands.setNode('paragraph');
                    }

                    // Art arda iki Enter (sonda boş mısra): sondaki hardBreak'i silip yeni paragrafa çık.
                    const atEnd = $from.parentOffset === $from.parent.content.size;
                    const lastChild = $from.parent.lastChild;

                    if (atEnd && lastChild && lastChild.type.name === 'hardBreak') {
                        const deleteFrom = $from.pos - lastChild.nodeSize;
                        const afterPos = $from.after(1) - lastChild.nodeSize;
                        const tr = state.tr.delete(deleteFrom, $from.pos);
                        tr.insert(afterPos, state.schema.nodes.paragraph.create());
                        tr.setSelection(TextSelection.near(tr.doc.resolve(afterPos + 1)));
                        editor.view.dispatch(tr.scrollIntoView());

                        return true;
                    }

                    return editor.commands.setHardBreak();
                },
            };
        },
    });

    const QuoteBody = Node.create({
        name: 'quoteBody',
        content: 'inline*',
        marks: 'bold italic',
        defining: true,

        parseHTML() {
            return [{ tag: 'p.at-ed-quote-body' }];
        },

        renderHTML({ HTMLAttributes }) {
            return [
                'p',
                mergeAttributes(
                    {
                        class: 'at-ed-quote-body',
                        'data-placeholder': 'Alıntı metni…',
                    },
                    HTMLAttributes,
                ),
                0,
            ];
        },

        addKeyboardShortcuts() {
            return {
                Enter: ({ editor }) => {
                    const { state } = editor;
                    const { $from } = state.selection;

                    if ($from.parent.type.name !== this.name || $from.depth < 2) {
                        return false;
                    }

                    const quotePos = $from.before($from.depth - 1);
                    const quoteNode = $from.node($from.depth - 1);

                    if (quoteNode.type.name !== 'quoteBlock' || quoteNode.childCount < 2) {
                        return false;
                    }

                    // İmleci alttaki kaynak/râvi satırına geçir.
                    const sourceStart = quotePos + 1 + quoteNode.child(0).nodeSize + 1;
                    const tr = state.tr.setSelection(TextSelection.near(state.doc.resolve(sourceStart)));
                    editor.view.dispatch(tr.scrollIntoView());

                    return true;
                },
            };
        },
    });

    const QuoteSource = Node.create({
        name: 'quoteSource',
        content: 'text*',
        marks: '',
        defining: true,

        parseHTML() {
            return [{ tag: 'div.at-ed-quote-source' }, { tag: 'cite' }];
        },

        renderHTML({ HTMLAttributes }) {
            return [
                'div',
                mergeAttributes(
                    {
                        class: 'at-ed-quote-source',
                        'data-placeholder': 'Kaynak / râvi (isteğe bağlı)',
                    },
                    HTMLAttributes,
                ),
                0,
            ];
        },

        addKeyboardShortcuts() {
            return {
                Enter: ({ editor }) => {
                    const { state } = editor;
                    const { $from } = state.selection;

                    if ($from.parent.type.name !== this.name) {
                        return false;
                    }

                    return exitBlockAfter($from, state, editor.view.dispatch);
                },
            };
        },
    });

    const QuoteBlock = Node.create({
        name: 'quoteBlock',
        group: 'block',
        content: 'quoteBody quoteSource',
        defining: true,

        parseHTML() {
            return [{ tag: 'blockquote.at-ed-quote' }];
        },

        renderHTML({ HTMLAttributes }) {
            return [
                'blockquote',
                mergeAttributes(
                    {
                        class: 'at-ed-quote',
                        'data-block-label': 'Kaynaklı alıntı',
                    },
                    HTMLAttributes,
                ),
                0,
            ];
        },

        addCommands() {
            return {
                toggleQuoteBlock:
                    () =>
                    ({ state, dispatch }) => {
                        const { $from } = state.selection;
                        const { schema } = state;

                        for (let depth = $from.depth; depth >= 1; depth--) {
                            if ($from.node(depth).type.name === this.name) {
                                const quoteNode = $from.node(depth);
                                const bodyContent = quoteNode.child(0)?.content;
                                const paragraph = schema.nodes.paragraph.create(null, bodyContent);
                                const from = $from.before(depth);
                                const to = $from.after(depth);
                                const tr = state.tr.replaceWith(from, to, paragraph);
                                tr.setSelection(TextSelection.near(tr.doc.resolve(from + 1)));

                                if (dispatch) {
                                    dispatch(tr.scrollIntoView());
                                }

                                return true;
                            }
                        }

                        const currentBlock = $from.depth >= 1 ? $from.node(1) : null;
                        const isParagraph = currentBlock?.type.name === 'paragraph';
                        const bodyContent = isParagraph ? currentBlock.content : null;
                        const quoteNode = schema.nodes.quoteBlock.create(null, [
                            schema.nodes.quoteBody.create(null, bodyContent),
                            schema.nodes.quoteSource.create(),
                        ]);

                        if (isParagraph) {
                            const from = $from.before(1);
                            const to = $from.after(1);
                            const tr = state.tr.replaceWith(from, to, quoteNode);
                            tr.setSelection(TextSelection.near(tr.doc.resolve(from + 2)));

                            if (dispatch) {
                                dispatch(tr.scrollIntoView());
                            }

                            return true;
                        }

                        const insertPos = $from.depth >= 1 ? $from.after(1) : state.doc.content.size;
                        const tr = state.tr.insert(insertPos, quoteNode);
                        tr.setSelection(TextSelection.near(tr.doc.resolve(insertPos + 2)));

                        if (dispatch) {
                            dispatch(tr.scrollIntoView());
                        }

                        return true;
                    },
            };
        },
    });

    const FootnoteBlock = Node.create({
        name: 'footnoteBlock',
        group: 'block',
        content: 'inline*',
        marks: 'bold italic',
        defining: true,

        addAttributes() {
            return {
                number: {
                    default: 1,
                    parseHTML: (element) => clampFootnoteNumber(element.getAttribute('data-number')),
                    renderHTML: (attributes) => ({
                        'data-number': String(clampFootnoteNumber(attributes.number)),
                    }),
                },
            };
        },

        parseHTML() {
            return [{ tag: 'div.at-ed-footnote' }];
        },

        renderHTML({ HTMLAttributes }) {
            return [
                'div',
                mergeAttributes(
                    {
                        class: 'at-ed-footnote',
                        'data-block-label': 'Dipnot',
                    },
                    HTMLAttributes,
                ),
                0,
            ];
        },

        addNodeView() {
            return ({ node, editor, getPos }) => {
                let currentNode = node;

                const dom = document.createElement('div');
                dom.className = 'at-ed-footnote';
                dom.setAttribute('data-block-label', 'Dipnot');
                dom.setAttribute('data-number', String(clampFootnoteNumber(node.attrs.number)));

                const badge = document.createElement('span');
                badge.className = 'at-ed-fn-badge';
                badge.contentEditable = 'false';

                const openBracket = document.createTextNode('[');
                const closeBracket = document.createTextNode(']');
                const input = document.createElement('input');
                input.type = 'number';
                input.min = '1';
                input.max = '999';
                input.value = String(clampFootnoteNumber(node.attrs.number));
                input.className = 'at-ed-fn-num';
                input.setAttribute('aria-label', 'Dipnot numarası');

                const commitNumber = () => {
                    const next = clampFootnoteNumber(input.value);
                    input.value = String(next);

                    if (next === currentNode.attrs.number || typeof getPos !== 'function') {
                        return;
                    }

                    const pos = getPos();

                    if (typeof pos !== 'number') {
                        return;
                    }

                    const tr = editor.view.state.tr.setNodeMarkup(pos, undefined, {
                        ...currentNode.attrs,
                        number: next,
                    });
                    editor.view.dispatch(tr);
                };

                input.addEventListener('change', commitNumber);
                input.addEventListener('blur', commitNumber);
                input.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        commitNumber();
                        editor.view.focus();
                    }
                });

                badge.append(openBracket, input, closeBracket);

                const contentDOM = document.createElement('div');
                contentDOM.className = 'at-ed-fn-body';
                contentDOM.setAttribute('data-placeholder', 'Dipnot metni…');

                dom.append(badge, contentDOM);

                return {
                    dom,
                    contentDOM,
                    update(updatedNode) {
                        if (updatedNode.type.name !== 'footnoteBlock') {
                            return false;
                        }

                        currentNode = updatedNode;
                        const num = String(clampFootnoteNumber(updatedNode.attrs.number));
                        dom.setAttribute('data-number', num);

                        if (document.activeElement !== input && input.value !== num) {
                            input.value = num;
                        }

                        return true;
                    },
                    stopEvent(event) {
                        return event.target === input || badge.contains(event.target);
                    },
                    ignoreMutation(mutation) {
                        return badge.contains(mutation.target) || mutation.target === dom;
                    },
                };
            };
        },

        addCommands() {
            return {
                insertFootnoteBlock:
                    () =>
                    ({ state, dispatch }) => {
                        const { $from } = state.selection;
                        const { schema } = state;
                        const { number, insertReference } = nextFootnoteNumber(state.doc);
                        const footnoteNode = schema.nodes.footnoteBlock.create({ number });

                        const topNode = $from.depth >= 1 ? $from.node(1) : null;
                        const isEmptyParagraph =
                            topNode?.type.name === 'paragraph' && topNode.textContent.trim() === '';

                        if (isEmptyParagraph) {
                            const from = $from.before(1);
                            const to = $from.after(1);
                            const tr = state.tr.replaceWith(from, to, footnoteNode);
                            tr.setSelection(TextSelection.near(tr.doc.resolve(from + 1)));

                            if (dispatch) {
                                dispatch(tr.scrollIntoView());
                            }

                            return true;
                        }

                        let tr = state.tr;
                        const canInsertRef =
                            insertReference && ['paragraph', 'heading', 'quoteBody'].includes($from.parent.type.name);

                        let insertPos = $from.depth >= 1 ? $from.after(1) : state.doc.content.size;

                        if (canInsertRef) {
                            const refText = `[${number}]`;
                            tr = tr.insertText(refText, $from.pos);
                            insertPos += refText.length;
                        }

                        tr = tr.insert(insertPos, footnoteNode);
                        tr.setSelection(TextSelection.near(tr.doc.resolve(insertPos + 1)));

                        if (dispatch) {
                            dispatch(tr.scrollIntoView());
                        }

                        return true;
                    },
            };
        },

        addKeyboardShortcuts() {
            return {
                Enter: ({ editor }) => {
                    const { state } = editor;
                    const { $from } = state.selection;

                    if ($from.parent.type.name !== this.name) {
                        return false;
                    }

                    return exitBlockAfter($from, state, editor.view.dispatch);
                },
            };
        },
    });

    const SignatureAuthor = Node.create({
        name: 'signatureAuthor',
        content: 'text*',
        marks: '',
        defining: true,

        parseHTML() {
            return [{ tag: 'div.at-ed-signature-author' }];
        },

        renderHTML({ HTMLAttributes }) {
            return [
                'div',
                mergeAttributes(
                    {
                        class: 'at-ed-signature-author',
                        'data-placeholder': 'Yazar adı',
                    },
                    HTMLAttributes,
                ),
                0,
            ];
        },

        addKeyboardShortcuts() {
            return {
                Enter: ({ editor }) => {
                    const { state } = editor;
                    const { $from } = state.selection;

                    if ($from.parent.type.name !== this.name || $from.depth < 2) {
                        return false;
                    }

                    const sigPos = $from.before($from.depth - 1);
                    const sigNode = $from.node($from.depth - 1);

                    if (sigNode.type.name !== 'signatureBlock' || sigNode.childCount < 2) {
                        return false;
                    }

                    const dateStart = sigPos + 1 + sigNode.child(0).nodeSize + 1;
                    const tr = state.tr.setSelection(TextSelection.near(state.doc.resolve(dateStart)));
                    editor.view.dispatch(tr.scrollIntoView());

                    return true;
                },
            };
        },
    });

    const SignatureDate = Node.create({
        name: 'signatureDate',
        content: 'text*',
        marks: '',
        defining: true,

        parseHTML() {
            return [{ tag: 'div.at-ed-signature-date' }];
        },

        renderHTML({ HTMLAttributes }) {
            return [
                'div',
                mergeAttributes(
                    {
                        class: 'at-ed-signature-date',
                        'data-placeholder': 'Tarih / yer (isteğe bağlı)',
                    },
                    HTMLAttributes,
                ),
                0,
            ];
        },

        addKeyboardShortcuts() {
            return {
                Enter: ({ editor }) => {
                    const { state } = editor;
                    const { $from } = state.selection;

                    if ($from.parent.type.name !== this.name) {
                        return false;
                    }

                    return exitBlockAfter($from, state, editor.view.dispatch);
                },
            };
        },
    });

    const SignatureBlock = Node.create({
        name: 'signatureBlock',
        group: 'block',
        content: 'signatureAuthor signatureDate',
        defining: true,

        parseHTML() {
            return [{ tag: 'div.at-ed-signature' }];
        },

        renderHTML({ HTMLAttributes }) {
            return [
                'div',
                mergeAttributes(
                    {
                        class: 'at-ed-signature',
                        'data-block-label': 'İmza',
                    },
                    HTMLAttributes,
                ),
                0,
            ];
        },

        addCommands() {
            return {
                toggleSignatureBlock:
                    () =>
                    ({ state, dispatch }) => {
                        const { $from } = state.selection;
                        const { schema } = state;

                        for (let depth = $from.depth; depth >= 1; depth--) {
                            if ($from.node(depth).type.name === this.name) {
                                const from = $from.before(depth);
                                const to = $from.after(depth);
                                const tr = state.tr.replaceWith(from, to, schema.nodes.paragraph.create());
                                tr.setSelection(TextSelection.near(tr.doc.resolve(from + 1)));

                                if (dispatch) {
                                    dispatch(tr.scrollIntoView());
                                }

                                return true;
                            }
                        }

                        const signatureNode = schema.nodes.signatureBlock.create(null, [
                            schema.nodes.signatureAuthor.create(null, schema.text('Aykut Tosun')),
                            schema.nodes.signatureDate.create(),
                        ]);

                        const topNode = $from.depth >= 1 ? $from.node(1) : null;
                        const isEmptyParagraph =
                            topNode?.type.name === 'paragraph' && topNode.textContent.trim() === '';

                        if (isEmptyParagraph) {
                            const from = $from.before(1);
                            const to = $from.after(1);
                            const tr = state.tr.replaceWith(from, to, signatureNode);
                            const datePos = from + 1 + signatureNode.child(0).nodeSize + 1;
                            tr.setSelection(TextSelection.near(tr.doc.resolve(datePos)));

                            if (dispatch) {
                                dispatch(tr.scrollIntoView());
                            }

                            return true;
                        }

                        const insertPos = $from.depth >= 1 ? $from.after(1) : state.doc.content.size;
                        const tr = state.tr.insert(insertPos, signatureNode);
                        const datePos = insertPos + 1 + signatureNode.child(0).nodeSize + 1;
                        tr.setSelection(TextSelection.near(tr.doc.resolve(datePos)));

                        if (dispatch) {
                            dispatch(tr.scrollIntoView());
                        }

                        return true;
                    },
            };
        },
    });

    return Extension.create({
        name: 'aykuttosunBlocks',
        onCreate() {
            this.editor.view.dom.setAttribute('data-test', 'editor-alani');
        },
        addExtensions() {
            return [
                ArabicBlock,
                CoupletBlock,
                QuoteBody,
                QuoteSource,
                QuoteBlock,
                FootnoteBlock,
                SignatureAuthor,
                SignatureDate,
                SignatureBlock,
            ];
        },
    });
};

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

function clampMediaId(value) {
    const parsed = Number.parseInt(String(value ?? ''), 10);

    return Number.isNaN(parsed) || parsed < 1 ? null : parsed;
}

function safeImageSrc(value) {
    if (typeof value !== 'string') {
        return '';
    }

    const trimmed = value.trim();

    if (trimmed.startsWith('/') && !trimmed.startsWith('//')) {
        return trimmed;
    }

    if (trimmed.startsWith('https://') || trimmed.startsWith('http://')) {
        return trimmed;
    }

    return '';
}

function mountImageToolAction(editor, args, triggerEl) {
    const host = editor.view.dom.closest('[data-rich-editor-key]');
    const alpine = host && window.Alpine ? window.Alpine.$data(host) : null;

    if (alpine && typeof alpine.mountToolAction === 'function') {
        alpine.mountToolAction('imageBlock', args, triggerEl);
    }
}

export default () => {
    const { Extension, Node, mergeAttributes } = window.FilamentRichEditor.tiptap.core;
    const { NodeSelection, TextSelection } = window.FilamentRichEditor.tiptap.pmState;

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

    const ImageBlock = Node.create({
        name: 'imageBlock',
        group: 'block',
        atom: true,
        selectable: true,
        draggable: true,

        addAttributes() {
            return {
                mediaId: {
                    default: null,
                    parseHTML: (element) => clampMediaId(element.getAttribute('data-media-id')),
                    renderHTML: (attributes) =>
                        attributes.mediaId ? { 'data-media-id': String(attributes.mediaId) } : {},
                },
                caption: {
                    default: '',
                    parseHTML: (element) => element.getAttribute('data-caption') ?? '',
                    renderHTML: (attributes) =>
                        attributes.caption ? { 'data-caption': String(attributes.caption) } : {},
                },
                alt: {
                    default: '',
                    parseHTML: (element) => element.getAttribute('data-alt') ?? '',
                    renderHTML: (attributes) => (attributes.alt ? { 'data-alt': String(attributes.alt) } : {}),
                },
                src: {
                    default: '',
                    parseHTML: (element) => safeImageSrc(element.getAttribute('data-src')),
                    renderHTML: () => ({}),
                },
                label: {
                    default: '',
                    parseHTML: (element) => element.getAttribute('data-label') ?? '',
                    renderHTML: () => ({}),
                },
                mediaAlt: {
                    default: '',
                    parseHTML: (element) => element.getAttribute('data-media-alt') ?? '',
                    renderHTML: () => ({}),
                },
            };
        },

        parseHTML() {
            return [{ tag: 'figure.at-ed-image' }];
        },

        renderHTML({ HTMLAttributes }) {
            return [
                'figure',
                mergeAttributes(
                    {
                        class: 'at-ed-image',
                        'data-block-label': 'Görsel',
                    },
                    HTMLAttributes,
                ),
            ];
        },

        addNodeView() {
            return ({ node, editor, getPos }) => {
                let currentNode = node;

                const dom = document.createElement('figure');
                dom.className = 'at-ed-image fi-not-prose';
                dom.setAttribute('data-block-label', 'Görsel');
                dom.setAttribute('data-test', 'editor-gorsel');
                dom.contentEditable = 'false';

                const bar = document.createElement('div');
                bar.className = 'at-ed-image-bar';

                const labelEl = document.createElement('span');
                labelEl.className = 'at-ed-image-label';

                const actions = document.createElement('div');
                actions.className = 'at-ed-image-actions';

                const editBtn = document.createElement('button');
                editBtn.type = 'button';
                editBtn.className = 'at-ed-image-btn';
                editBtn.textContent = 'Değiştir';
                editBtn.setAttribute('data-test', 'editor-gorsel-degistir');
                editBtn.addEventListener('click', (event) => {
                    event.preventDefault();
                    event.stopPropagation();

                    if (typeof getPos !== 'function') {
                        return;
                    }

                    const pos = getPos();

                    if (typeof pos !== 'number') {
                        return;
                    }

                    mountImageToolAction(
                        editor,
                        {
                            editorSelection: editor.state.selection.toJSON(),
                            mode: 'edit',
                            pos,
                            mediaId: currentNode.attrs.mediaId,
                            caption: currentNode.attrs.caption ?? '',
                            alt: currentNode.attrs.alt ?? '',
                        },
                        editBtn,
                    );
                });

                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.className = 'at-ed-image-btn at-ed-image-btn-danger';
                removeBtn.textContent = 'Kaldır';
                removeBtn.setAttribute('data-test', 'editor-gorsel-kaldir');
                removeBtn.addEventListener('click', (event) => {
                    event.preventDefault();
                    event.stopPropagation();

                    if (typeof getPos !== 'function') {
                        return;
                    }

                    const pos = getPos();

                    if (typeof pos !== 'number') {
                        return;
                    }

                    const tr = editor.view.state.tr.delete(pos, pos + currentNode.nodeSize);
                    editor.view.dispatch(tr.scrollIntoView());
                    editor.view.focus();
                });

                actions.append(editBtn, removeBtn);
                bar.append(labelEl, actions);

                const preview = document.createElement('div');
                preview.className = 'at-ed-image-preview';

                const img = document.createElement('img');
                img.className = 'at-ed-image-img';
                img.loading = 'lazy';
                img.decoding = 'async';
                img.setAttribute('data-test', 'editor-gorsel-onizleme');

                const empty = document.createElement('div');
                empty.className = 'at-ed-image-empty';
                empty.textContent = 'Görsel önizlemesi henüz hazır değil (işleniyor veya dosya bulunamadı).';

                preview.append(img, empty);

                const figcaption = document.createElement('figcaption');
                figcaption.className = 'at-ed-image-caption';

                const captionInput = document.createElement('input');
                captionInput.type = 'text';
                captionInput.className = 'at-ed-image-caption-input';
                captionInput.maxLength = 500;
                captionInput.placeholder = 'Altyazı (isteğe bağlı)…';
                captionInput.setAttribute('aria-label', 'Görsel altyazısı');
                captionInput.setAttribute('data-test', 'editor-gorsel-altyazi-giris');

                const commitCaption = () => {
                    const next = captionInput.value.trim();

                    if (next === (currentNode.attrs.caption ?? '') || typeof getPos !== 'function') {
                        return;
                    }

                    const pos = getPos();

                    if (typeof pos !== 'number') {
                        return;
                    }

                    const tr = editor.view.state.tr.setNodeMarkup(pos, undefined, {
                        ...currentNode.attrs,
                        caption: next,
                    });
                    editor.view.dispatch(tr);
                };

                captionInput.addEventListener('change', commitCaption);
                captionInput.addEventListener('blur', commitCaption);
                captionInput.addEventListener('keydown', (event) => {
                    if (event.key === 'Enter') {
                        event.preventDefault();
                        commitCaption();
                        editor.view.focus();
                    }
                });

                figcaption.append(captionInput);
                dom.append(bar, preview, figcaption);

                const renderNode = (targetNode) => {
                    const mediaId = clampMediaId(targetNode.attrs.mediaId);
                    const src = safeImageSrc(targetNode.attrs.src);
                    const label = String(targetNode.attrs.label ?? '').trim();
                    const alt =
                        String(targetNode.attrs.alt ?? '').trim() ||
                        String(targetNode.attrs.mediaAlt ?? '').trim() ||
                        label;
                    const caption = String(targetNode.attrs.caption ?? '');

                    if (mediaId) {
                        dom.setAttribute('data-media-id', String(mediaId));
                    } else {
                        dom.removeAttribute('data-media-id');
                    }

                    labelEl.textContent = label || (mediaId ? `Görsel #${mediaId}` : 'Görsel');

                    if (src !== '') {
                        img.src = src;
                        img.alt = alt;
                        img.hidden = false;
                        empty.hidden = true;
                    } else {
                        img.removeAttribute('src');
                        img.alt = '';
                        img.hidden = true;
                        empty.hidden = false;
                    }

                    if (document.activeElement !== captionInput && captionInput.value !== caption) {
                        captionInput.value = caption;
                    }
                };

                renderNode(node);

                return {
                    dom,
                    update(updatedNode) {
                        if (updatedNode.type.name !== 'imageBlock') {
                            return false;
                        }

                        currentNode = updatedNode;
                        renderNode(updatedNode);

                        return true;
                    },
                    stopEvent(event) {
                        return (
                            event.target === captionInput ||
                            event.target === editBtn ||
                            event.target === removeBtn ||
                            actions.contains(event.target)
                        );
                    },
                    ignoreMutation() {
                        return true;
                    },
                };
            };
        },

        addCommands() {
            return {
                insertImageBlock:
                    (attrs) =>
                    ({ state, dispatch }) => {
                        const mediaId = clampMediaId(attrs?.mediaId);

                        if (!mediaId) {
                            return false;
                        }

                        const { $from } = state.selection;
                        const { schema } = state;
                        const imageNode = schema.nodes.imageBlock.create({
                            mediaId,
                            caption: String(attrs?.caption ?? '').trim(),
                            alt: String(attrs?.alt ?? '').trim(),
                            src: safeImageSrc(attrs?.src),
                            label: String(attrs?.label ?? '').trim(),
                            mediaAlt: String(attrs?.mediaAlt ?? '').trim(),
                        });

                        const topNode = $from.depth >= 1 ? $from.node(1) : null;
                        const isEmptyParagraph =
                            topNode?.type.name === 'paragraph' && topNode.textContent.trim() === '';

                        if (isEmptyParagraph) {
                            const from = $from.before(1);
                            const to = $from.after(1);
                            const trailing = schema.nodes.paragraph.create();
                            const tr = state.tr.replaceWith(from, to, [imageNode, trailing]);
                            tr.setSelection(TextSelection.near(tr.doc.resolve(from + imageNode.nodeSize + 1)));

                            if (dispatch) {
                                dispatch(tr.scrollIntoView());
                            }

                            return true;
                        }

                        const insertPos = $from.depth >= 1 ? $from.after(1) : state.doc.content.size;
                        const hasFollowingNode = insertPos < state.doc.content.size;
                        const nodesToInsert = hasFollowingNode
                            ? [imageNode]
                            : [imageNode, schema.nodes.paragraph.create()];
                        const tr = state.tr.insert(insertPos, nodesToInsert);
                        const cursorPos = Math.min(insertPos + imageNode.nodeSize + 1, tr.doc.content.size);
                        tr.setSelection(TextSelection.near(tr.doc.resolve(cursorPos)));

                        if (dispatch) {
                            dispatch(tr.scrollIntoView());
                        }

                        return true;
                    },

                updateImageBlock:
                    (pos, attrs) =>
                    ({ state, dispatch }) => {
                        const mediaId = clampMediaId(attrs?.mediaId);

                        if (typeof pos !== 'number' || !mediaId) {
                            return false;
                        }

                        const existing = state.doc.nodeAt(pos);

                        if (!existing || existing.type.name !== this.name) {
                            return false;
                        }

                        const tr = state.tr.setNodeMarkup(pos, undefined, {
                            ...existing.attrs,
                            mediaId,
                            caption: String(attrs?.caption ?? '').trim(),
                            alt: String(attrs?.alt ?? '').trim(),
                            src: safeImageSrc(attrs?.src),
                            label: String(attrs?.label ?? '').trim(),
                            mediaAlt: String(attrs?.mediaAlt ?? '').trim(),
                        });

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

                    if (!(state.selection instanceof NodeSelection) || state.selection.node.type.name !== this.name) {
                        return false;
                    }

                    const afterPos = state.selection.to;
                    const tr = state.tr.insert(afterPos, state.schema.nodes.paragraph.create());
                    tr.setSelection(TextSelection.near(tr.doc.resolve(afterPos + 1)));
                    editor.view.dispatch(tr.scrollIntoView());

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
                ImageBlock,
            ];
        },
    });
};

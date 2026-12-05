import { Controller } from '@hotwired/stimulus';
import { Editor, Extension } from '@tiptap/core';
import StarterKit from '@tiptap/starter-kit';
import TextAlign from '@tiptap/extension-text-align';
import { Color, FontSize, TextStyle } from '@tiptap/extension-text-style';
import { Table, TableCell, TableHeader, TableRow } from '@tiptap/extension-table';
import { Plugin, PluginKey } from '@tiptap/pm/state';
import { Decoration, DecorationSet } from '@tiptap/pm/view';
import { icon } from '../utils/rich_text_editor.js';
import 'prosemirror-view/style/prosemirror.min.css';
import 'prosemirror-tables/style/tables.min.css';

const BORDER = '1px solid #555555';

// Lo que cada celda necesita en el PDF: su borde (una tabla puede no tener líneas), su fondo y su alineación vertical. Se escriben como
// estilo en línea, que es lo que lee el PDF (ver LayoutHtml y DocLayoutStyleAttributeSanitizer).
const cellAttributes = (parent) => ({
    ...parent,
    background: {
        default: null,
        parseHTML: (el) => el.style.backgroundColor || null,
        renderHTML: (attrs) => (attrs.background ? { style: `background-color: ${attrs.background}` } : {}),
    },
    border: {
        default: BORDER,
        parseHTML: (el) => (/^none\b/.test(el.style.border) || el.style.borderStyle === 'none' ? 'none' : BORDER),
        renderHTML: (attrs) => ({ style: `border: ${attrs.border === 'none' ? 'none' : BORDER}; padding: 4px` }),
    },
    verticalAlign: {
        default: null,
        parseHTML: (el) => el.style.verticalAlign || null,
        renderHTML: (attrs) => (attrs.verticalAlign ? { style: `vertical-align: ${attrs.verticalAlign}` } : {}),
    },
});

const Cell = TableCell.extend({ addAttributes() { return cellAttributes(this.parent?.()); } });
const HeaderCell = TableHeader.extend({ addAttributes() { return cellAttributes(this.parent?.()); } });

// Marca los {marcadores} (centro, número de página, logotipo…), para que se vea qué palabras rellena la aplicación.
const TokenMarks = Extension.create({
    name: 'tokenMarks',
    addProseMirrorPlugins() {
        return [new Plugin({
            key: new PluginKey('tokenMarks'),
            props: {
                decorations(state) {
                    const decorations = [];
                    state.doc.descendants((node, pos) => {
                        if (!node.isText) {
                            return;
                        }
                        for (const match of node.text.matchAll(/\{[a-z0-9_]+\}/g)) {
                            decorations.push(Decoration.inline(pos + match.index, pos + match.index + match[0].length, { class: 'doc-token' }));
                        }
                    });

                    return DecorationSet.create(state.doc, decorations);
                },
            },
        })];
    },
});

const BTN = 'rich-btn disabled:cursor-not-allowed disabled:opacity-30';
const SELECT = 'h-7 rounded-md border border-forest-200 bg-white pl-2 pr-7 text-xs text-forest-800';

/**
 * El editor del encabezado y el pie de los documentos: texto con formato y tablas (celdas combinadas, bordes, fondos) y un desplegable
 * para insertar los marcadores que rellena la aplicación ({centre_name}, {page}…). Guarda el HTML en un textarea oculto y dispara
 * `change` en él, así que funciona dentro de una fila de ajustes (setting-save). Debajo, una vista previa con datos de ejemplo.
 *
 * Targets: `editor` (donde se dibuja), `input` (el textarea con el HTML), `preview`.
 * Values: `labels` (textos de los botones), `tokens` ({clave: etiqueta}), `defaultHtml` (lo que recupera «Restaurar»), `sample`
 * ({marcador: valor de ejemplo}; `logo`/`logo2` son direcciones de imagen o '').
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['editor', 'input', 'preview'];
    static values = { labels: Object, tokens: Object, defaultHtml: String, sample: Object };

    connect() {
        const L = this.labelsValue;
        this.timer = null;

        this.toolbar = document.createElement('div');
        this.toolbar.className = 'rich-toolbar';
        this.toolbar.setAttribute('role', 'toolbar');
        this.editorTarget.before(this.toolbar);
        this.buttons = [];

        this.editor = new Editor({
            element: this.editorTarget,
            extensions: [
                StarterKit.configure({
                    heading: false, blockquote: false, bulletList: false, orderedList: false, listItem: false, listKeymap: false,
                    code: false, codeBlock: false, horizontalRule: false, strike: false, link: false, trailingNode: false,
                }),
                TextStyle, Color, FontSize,
                TextAlign.configure({ types: ['paragraph'] }),
                Table.configure({ resizable: true }),
                TableRow, Cell, HeaderCell,
                TokenMarks,
            ],
            content: this.inputTarget.value || '',
            editorProps: { attributes: { class: 'doc-layout-prose doc-layout-editing min-h-24 px-3 py-2 text-xs focus:outline-none', 'aria-label': L.editor || '' } },
            onUpdate: () => {
                this.restored = undefined;
                this.queueSave();
                this.renderPreview();
            },
            onBlur: () => this.save(),
            onTransaction: () => this.refresh(),
        });

        // El editor normaliza el HTML que recibe (atributos, anchos de columna…): esa versión es el punto de partida, sin avisar a nadie.
        // Si no, entrar y salir sin cambiar nada guardaría una copia del encabezado (o del de fábrica) como valor propio.
        this.inputTarget.value = this.editor.isEmpty ? '' : this.editor.getHTML();

        this.build(L);
        this.refresh();
        this.renderPreview();
    }

    // El encabezado como lo dibujará la página, con datos de ejemplo: los marcadores rellenos y los logotipos del centro (un hueco
    // marcado si no tiene). Lo que se dibuja es el HTML del propio editor (su esquema solo deja pasar lo que admite el documento).
    renderPreview() {
        if (!this.hasPreviewTarget) {
            return;
        }
        const sample = this.sampleValue;
        const escape = (text) => text.replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
        const html = this.editor.getHTML().replace(/\{([a-z0-9_]+)\}/g, (match, key) => {
            if (key === 'logo' || key === 'logo2') {
                return sample[key]
                    ? `<img data-logo src="${escape(sample[key])}" alt="" style="height:1.6cm;width:auto;max-width:100%;object-fit:contain;display:inline-block;vertical-align:middle">`
                    : `<span data-logo-missing class="doc-logo-missing">${escape(this.labelsValue.logoMissing || 'Logotipo')}</span>`;
            }

            return key in sample ? escape(String(sample[key])) : match;
        });
        // Una miniatura del ancho de texto de una página A4 (18 cm) con la letra del PDF (9 pt), reducida al sitio que hay: así se ve lo
        // que cabe en cada celda y lo que no, igual que en el documento.
        this.previewTarget.innerHTML = `<div class="doc-page">${html}</div>`;
        this.previewTarget.querySelectorAll('table').forEach((table) => {
            // Los anchos que recuerda el editor van en píxeles de su propia pantalla: aquí, como parte del ancho de la página.
            const cols = [...table.querySelectorAll('col')];
            const widths = cols.map((col) => parseFloat(col.style.width || col.style.minWidth || '0'));
            const total = widths.reduce((a, b) => a + b, 0);
            cols.forEach((col, i) => {
                col.style.minWidth = '';
                col.style.width = total > 0 && widths.every((w) => w > 0) ? `${(widths[i] / total) * 100}%` : '';
            });
            table.style.minWidth = '';
            table.style.width = '100%';
        });
        this.scalePreview();
        this.previewTarget.querySelectorAll('img[data-logo]').forEach((img) => img.addEventListener('error', () => {
            const placeholder = document.createElement('span');
            placeholder.className = 'doc-logo-missing';
            placeholder.textContent = this.labelsValue.logoMissing || 'Logotipo';
            img.replaceWith(placeholder);
        }, { once: true }));
    }

    // La miniatura ocupa el ancho que haya (zoom), y se vuelve a ajustar si cambia (otra orientación del móvil, otra ventana).
    scalePreview() {
        const fit = () => {
            const page = this.previewTarget.querySelector('.doc-page');
            if (!page) {
                return;
            }
            const style = getComputedStyle(this.previewTarget);
            const room = this.previewTarget.clientWidth - parseFloat(style.paddingLeft) - parseFloat(style.paddingRight);
            page.style.zoom = room > 0 ? String(Math.min(1, room / 680)) : '1';
        };
        fit();
        if (!this.resizeObserver) {
            this.resizeObserver = new ResizeObserver(fit);
            this.resizeObserver.observe(this.previewTarget);
        }
    }

    disconnect() {
        clearTimeout(this.timer);
        this.resizeObserver?.disconnect();
        this.editor?.destroy();
        this.toolbar?.remove();
    }

    // ── Barra de herramientas ──────────────────────────────────────────────────

    build(L) {
        const chain = () => this.editor.chain().focus();
        // Grupos separados por una raya fina, como en el editor de texto: se parten de línea juntos en pantallas estrechas.
        const group = () => {
            if (this.toolbar.childElementCount > 0) {
                const s = document.createElement('span');
                s.className = 'rich-sep';
                s.setAttribute('aria-hidden', 'true');
                this.toolbar.appendChild(s);
            }
            const g = document.createElement('div');
            g.className = 'flex flex-wrap items-center gap-1';
            this.toolbar.appendChild(g);

            return g;
        };
        const button = (g, text, title, run, active, needsTable = false) => {
            const b = document.createElement('button');
            b.type = 'button';
            b.className = BTN;
            b.innerHTML = text;
            b.title = title;
            b.setAttribute('aria-label', title);
            b.addEventListener('mousedown', (e) => e.preventDefault());
            b.addEventListener('click', () => run());
            g.appendChild(b);
            this.buttons.push({ b, active, needsTable });

            return b;
        };

        const text = group();
        button(text, icon('bold'), L.bold, () => chain().toggleBold().run(), () => this.editor.isActive('bold'));
        button(text, icon('italic'), L.italic, () => chain().toggleItalic().run(), () => this.editor.isActive('italic'));
        button(text, icon('underline'), L.underline, () => chain().toggleUnderline().run(), () => this.editor.isActive('underline'));
        const align = group();
        for (const [value, name, label] of [['left', 'bars-3-bottom-left', L.left], ['center', 'bars-3', L.center], ['right', 'bars-3-bottom-right', L.right]]) {
            button(align, icon(name), label, () => chain().setTextAlign(value).run(), () => this.editor.isActive({ textAlign: value }));
        }

        const color = document.createElement('input');
        color.type = 'color';
        color.value = '#000000';
        color.title = L.color;
        color.setAttribute('aria-label', L.color);
        color.className = 'h-7 w-7 cursor-pointer rounded-md border border-forest-200 bg-white p-0.5';
        color.addEventListener('input', () => chain().setColor(color.value).run());
        text.appendChild(color);

        const size = document.createElement('select');
        size.className = SELECT;
        size.title = L.size;
        size.setAttribute('aria-label', L.size);
        size.innerHTML = `<option value="">${L.sizeAuto}</option>` + [7, 8, 9, 10, 11, 12, 14, 16, 18].map((n) => `<option value="${n}pt">${n} pt</option>`).join('');
        size.addEventListener('change', () => (size.value ? chain().setFontSize(size.value).run() : chain().unsetFontSize().run()));
        text.appendChild(size);
        this.sizeSelect = size;

        const field = group();
        const tokens = document.createElement('select');
        tokens.className = `${SELECT} max-w-44`;
        tokens.title = L.field;
        tokens.setAttribute('aria-label', L.field);
        tokens.innerHTML = `<option value="">${L.fieldPlaceholder}</option>` + Object.entries(this.tokensValue).map(([key, label]) => `<option value="${key}">${label}</option>`).join('');
        tokens.addEventListener('change', () => {
            if (tokens.value) {
                chain().insertContent(`{${tokens.value}}`).run();
            }
            tokens.value = '';
        });
        field.appendChild(tokens);

        const table = group();
        button(table, '▦', L.insertTable, () => chain().insertTable({ rows: 2, cols: 3, withHeaderRow: false }).run(), () => false);
        button(table, '+▤', L.addRow, () => chain().addRowAfter().run(), () => false, true);
        button(table, '+▥', L.addCol, () => chain().addColumnAfter().run(), () => false, true);
        button(table, '−▤', L.delRow, () => chain().deleteRow().run(), () => false, true);
        button(table, '−▥', L.delCol, () => chain().deleteColumn().run(), () => false, true);
        button(table, '⊞', L.merge, () => chain().mergeCells().run(), () => false, true);
        button(table, '⊟', L.split, () => chain().splitCell().run(), () => false, true);
        button(table, '▢', L.bordersToggle, () => this.toggleBorders(), () => false, true);
        button(table, '✕', L.delTable, () => chain().deleteTable().run(), () => false, true);

        const bg = document.createElement('input');
        bg.type = 'color';
        bg.value = '#e8ebf4';
        bg.title = L.cellBackground;
        bg.setAttribute('aria-label', L.cellBackground);
        bg.className = 'h-7 w-7 cursor-pointer rounded-md border border-forest-200 bg-white p-0.5 disabled:cursor-not-allowed disabled:opacity-30';
        bg.addEventListener('input', () => chain().setCellAttribute('background', bg.value).run());
        table.appendChild(bg);
        this.buttons.push({ b: bg, active: () => false, needsTable: true });

        const noBg = button(table, '∅', L.noBackground, () => chain().setCellAttribute('background', null).run(), () => false, true);
        noBg.classList.add('text-gray-500');

        if (this.defaultHtmlValue) {
            // «Restaurar» al final de la barra, a la derecha, como icono: es lo que menos se usa.
            const rest = document.createElement('div');
            rest.className = 'ml-auto flex items-center';
            this.toolbar.appendChild(rest);
            button(rest, icon('arrow-uturn-left'), L.restore, () => {
                // Volver al de fábrica es quitar el valor propio (un valor vacío lo borra), no guardar una copia de él: así sigue
                // los cambios del de fábrica y sus textos traducidos.
                this.editor.commands.setContent(this.defaultHtmlValue, { emitUpdate: false });
                clearTimeout(this.timer);
                this.restored = this.editor.getHTML();
                this.inputTarget.value = '';
                this.inputTarget.dispatchEvent(new Event('change', { bubbles: true }));
                this.renderPreview();
            }, () => false);
        }
    }

    refresh() {
        const inTable = this.editor.isActive('table');
        for (const { b, active, needsTable } of this.buttons) {
            if (needsTable) {
                b.disabled = !inTable;
            }
            const on = Boolean(active());
            b.classList.toggle('is-active', on);
            if (b.tagName === 'BUTTON') {
                b.setAttribute('aria-pressed', on ? 'true' : 'false');
            }
        }
        if (this.sizeSelect) {
            this.sizeSelect.value = this.editor.getAttributes('textStyle').fontSize || '';
        }
    }

    // Líneas en todas las celdas de la tabla donde está el cursor, o ninguna (la tabla queda solo como cuadrícula de colocación).
    toggleBorders() {
        const { state, view } = this.editor;
        const { $from } = state.selection;
        for (let depth = $from.depth; depth > 0; depth -= 1) {
            if ($from.node(depth).type.name !== 'table') {
                continue;
            }
            const table = $from.node(depth);
            const start = $from.start(depth);
            const none = table.firstChild?.firstChild?.attrs.border !== 'none';
            const tr = state.tr;
            table.descendants((node, pos) => {
                if (node.type.name === 'tableCell' || node.type.name === 'tableHeader') {
                    tr.setNodeMarkup(start + pos, undefined, { ...node.attrs, border: none ? 'none' : BORDER });
                }
            });
            view.dispatch(tr);
            this.save();

            return;
        }
    }

    // ── Valor ──────────────────────────────────────────────────────────────────

    queueSave() {
        clearTimeout(this.timer);
        this.timer = setTimeout(() => this.save(), 500);
    }

    save() {
        clearTimeout(this.timer);
        const html = this.editor.isEmpty ? '' : this.editor.getHTML();
        // Lo mismo que el de fábrica recién restaurado: no hay nada propio que guardar.
        if (html === this.inputTarget.value || (this.restored !== undefined && html === this.restored)) {
            return;
        }
        this.inputTarget.value = html;
        this.inputTarget.dispatchEvent(new Event('change', { bubbles: true }));
    }
}

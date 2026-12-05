import { Controller } from '@hotwired/stimulus';
import { mountRichText } from '../utils/rich_text_editor.js';

/**
 * Un campo de texto con formato: el editor Tiptap (assets/utils/rich_text_editor.js) sobre un textarea oculto que guarda el HTML, de
 * modo que el formulario (o una fila de ajustes con setting-save) lo envía como cualquier otro campo.
 *
 * Targets: `editor` (donde se dibuja), `input` (el textarea oculto). Values: `placeholder`.
 */
/* stimulusFetch: 'lazy' */
export default class extends Controller {
    static targets = ['editor', 'input'];
    static values  = { placeholder: String };

    connect() {
        this.lastDispatched = this.inputTarget.value;

        this.rich = mountRichText(this.editorTarget, {
            html: this.inputTarget.value.trim(),
            placeholder: this.placeholderValue,
            onChange: (html) => {
                this.inputTarget.value = html;
            },
            // Al perder el foco, el textarea oculto se comporta como un campo nativo: emite 'change' si el contenido ha cambiado.
            onBlur: () => {
                if (this.inputTarget.value !== this.lastDispatched) {
                    this.lastDispatched = this.inputTarget.value;
                    this.inputTarget.dispatchEvent(new Event('change', { bubbles: true }));
                }
            },
        });
    }

    /** Pone el HTML de un borrador recuperado (draft_controller), que pasa al textarea como si se hubiera escrito. */
    setHtml(html) {
        this.rich?.setHtml(html);
    }

    disconnect() {
        this.rich?.destroy();
        this.rich = null;
    }
}

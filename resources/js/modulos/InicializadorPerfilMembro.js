import {
    inicializarEditorLigacoes,
} from './EditorLigacoes';

import inicializarEditorPreferenciasMusicais
    from './EditorPreferenciasMusicais';

/**
 * Ajusta a altura de um campo de texto ao conteúdo.
 *
 * @param {HTMLTextAreaElement} campo Campo de texto.
 *
 * @returns {void}
 */
function inicializarAlturaAutomatica(campo) {
    const ajustarAltura = () => {
        campo.style.height = 'auto';

        if (campo.scrollHeight > 0) {
            const bordas = campo.offsetHeight - campo.clientHeight;

            campo.style.height = `${campo.scrollHeight + bordas}px`;
        }
    };

    campo.style.overflowY = 'hidden';

    campo.addEventListener('input', ajustarAltura);
    window.addEventListener('resize', ajustarAltura);

    ajustarAltura();
}

/**
 * Inicializa os componentes interativos do perfil de membro.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
export default function inicializarPerfilMembro() {
    const formulario = document.querySelector(
        '[data-formulario-perfil-membro]',
    );

    if (!(formulario instanceof HTMLFormElement)) {
        return;
    }

    const limiteLigacoes = Number(
        formulario.dataset.maximoLigacoes,
    );

    if (
        !Number.isSafeInteger(limiteLigacoes)
        || limiteLigacoes < 1
    ) {
        throw new TypeError(
            'O limite de ligações do perfil de membro não é válido.',
        );
    }

    const editores = Array.from(
        formulario.querySelectorAll('[data-editor-preferencias]'),
        inicializarEditorPreferenciasMusicais,
    );

    formulario.addEventListener('submit', (evento) => {
        for (const editor of editores) {
            if (!editor.confirmar()) {
                evento.preventDefault();

                break;
            }
        }
    });

    formulario.querySelectorAll('textarea[data-altura-automatica]')
        .forEach(inicializarAlturaAutomatica);

    inicializarEditorLigacoes(
        formulario,
        limiteLigacoes,
        false,
    );
}

import inicializarValidacaoEmailRecuperacao
    from '../modulos/ValidacaoEmailRecuperacao.js';

/**
 * Configura os comportamentos da página de recuperação da palavra-passe.
 *
 * @since 1.0.0
 */

/**
 * Seletores utilizados na página.
 *
 * @type {Readonly<Record<string, string>>}
 *
 * @since 2.0.0
 */
const SELETORES = Object.freeze({
    formulario:
        '#formulario-recuperar-palavra-passe',
});

/**
 * Inicia a validação do formulário de recuperação da palavra-passe.
 *
 * @returns {void}
 */
function iniciarValidacaoFormulario() {
    inicializarValidacaoEmailRecuperacao(
        document.querySelector(SELETORES.formulario),
    );
}

/**
 * Inicia os comportamentos da página de recuperação da palavra-passe.
 *
 * @returns {void}
 *
 * @since 1.0.0
 */
function iniciarPaginaRecuperacaoPalavraPasse() {
    iniciarValidacaoFormulario();
}

if (document.readyState === 'loading') {
    document.addEventListener(
        'DOMContentLoaded',
        iniciarPaginaRecuperacaoPalavraPasse,
        {
            once: true,
        },
    );
} else {
    iniciarPaginaRecuperacaoPalavraPasse();
}

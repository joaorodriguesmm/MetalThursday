import ValidadorFormulario from './ValidadorFormulario.js';

/**
 * Obtém obrigatoriamente o comprimento máximo declarado no campo de e-mail.
 *
 * @param {HTMLFormElement} formulario Formulário pesquisado.
 *
 * @returns {number} Comprimento máximo positivo.
 *
 * @throws {TypeError} Quando o campo ou o limite não são válidos.
 *
 * @since 2.0.0
 */
function obterComprimentoMaximoEmail(
    formulario,
) {
    const campo =
        formulario.elements.namedItem(
            'email',
        );

    if (
        !(campo instanceof HTMLInputElement)
        || !Number.isInteger(
            campo.maxLength,
        )
        || campo.maxLength <= 0
    ) {
        throw new TypeError(
            'O campo "email" deve possuir um comprimento máximo válido.',
        );
    }

    return campo.maxLength;
}

/**
 * Inicializa a validação comum dos formulários de recuperação por e-mail.
 *
 * @param {HTMLFormElement} formulario Formulário a validar.
 * @returns {ValidadorFormulario|null} Validador criado, quando existe formulário.
 */
export default function inicializarValidacaoEmailRecuperacao(formulario) {
    if (!(formulario instanceof HTMLFormElement)) {
        return null;
    }

    const comprimentoMaximoEmail =
        obterComprimentoMaximoEmail(
            formulario,
        );

    return new ValidadorFormulario(
        formulario,
        {
            regras: {
                email: [
                    'obrigatorio',
                    'email',
                    `maximo:${comprimentoMaximoEmail}`,
                ],
            },

            mensagens: {
                email: {
                    obrigatorio:
                        'Por favor, insere o teu endereço de e-mail.',

                    email:
                        'Por favor, insere um endereço de e-mail válido.',

                    maximo:
                        `O endereço de e-mail não pode ter mais de ${comprimentoMaximoEmail} caracteres.`,
                },
            },
        },
    );
}

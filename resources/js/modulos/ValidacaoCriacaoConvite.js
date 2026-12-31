import ValidadorFormulario from './ValidadorFormulario.js';

/**
 * Obtém o limite definido na vista a partir das constantes do servidor.
 */
function obterComprimentoMaximo(formulario, nome) {
    const campo = formulario.elements.namedItem(nome);

    if (!(campo instanceof HTMLInputElement) || campo.maxLength <= 0) {
        throw new TypeError(`O campo "${nome}" deve possuir um comprimento máximo válido.`);
    }

    return campo.maxLength;
}

/**
 * Valida a criação administrativa de convites.
 *
 * A expiração é comparada com o mínimo enviado pelo servidor, no fuso
 * horário da aplicação. O servidor continua a validar o momento real do pedido.
 */
export default function inicializarValidacaoCriacaoConvite(formulario) {
    if (!(formulario instanceof HTMLFormElement)) {
        return null;
    }

    const maximoNome = obterComprimentoMaximo(formulario, 'nome_convidado');
    const maximoEmail = obterComprimentoMaximo(formulario, 'email_destino');
    const expiracao = formulario.elements.namedItem('expira_em');

    if (!(expiracao instanceof HTMLInputElement)
        || expiracao.type !== 'datetime-local' || expiracao.min === '') {
        throw new TypeError('O campo de expiração do convite não está corretamente configurado.');
    }

    const formatoInvalido = 'Indica uma data e hora de expiração válidas.';

    return new ValidadorFormulario(formulario, {
        regras: {
            nome_convidado: ['obrigatorio', `maximo:${maximoNome}`],
            email_destino: ['email', `maximo:${maximoEmail}`],
            expira_em: [({ valor }) => {
                if (!/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/u.test(valor)
                    || expiracao.validity.badInput || expiracao.validity.stepMismatch) {
                    return formatoInvalido;
                }

                return valor >= expiracao.min
                    || 'A expiração do convite deve estar no futuro.';
            }],
        },
        mensagens: {
            nome_convidado: {
                obrigatorio: 'Indica o nome da pessoa convidada.',
                maximo: `O nome da pessoa convidada não pode ter mais de ${maximoNome} caracteres.`,
            },
            email_destino: {
                email: 'Indica um endereço de e-mail válido.',
                maximo: `O endereço de destino não pode ter mais de ${maximoEmail} caracteres.`,
            },
        },
        validadorPersonalizado: (validador) => {
            if (!expiracao.validity.badInput) {
                return true;
            }

            validador.definirErro('expira_em', formatoInvalido);
            return false;
        },
    });
}

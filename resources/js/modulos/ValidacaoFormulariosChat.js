import ValidadorFormulario from './ValidadorFormulario.js';

/**
 * Uniformiza a validação dos formulários do chat sem alterar os pedidos
 * assíncronos, que continuam a ser geridos pela interface do chat.
 */
export default function inicializarValidacaoFormulariosChat(campos, acoes) {
    const pesquisa = new ValidadorFormulario(campos['formulario-pesquisa'], {
        regras: { pesquisa: ['maximo:100'] },
        mensagens: {
            pesquisa: { maximo: 'A pesquisa não pode exceder 100 caracteres.' },
        },
        aoSucesso: acoes.pesquisar,
    });

    const mensagem = new ValidadorFormulario(campos['formulario-mensagem'], {
        regras: { conteudo: ['obrigatorio', 'maximo:2000'] },
        mensagens: {
            conteudo: {
                obrigatorio: 'Introduz uma mensagem.',
                maximo: 'A mensagem não pode exceder 2000 caracteres.',
            },
        },
        eventosTempoReal: ['input', 'change'],
        aoSucesso: acoes.enviar,
    });

    const configuracaoDenuncia = (obrigatorio) => ({
        regras: {
            motivo: ['obrigatorio'],
            detalhes: obrigatorio ? ['obrigatorio', 'maximo:1000'] : ['maximo:1000'],
        },
        mensagens: {
            motivo: { obrigatorio: 'Seleciona o motivo da denúncia.' },
            detalhes: {
                obrigatorio: 'Indica os detalhes da denúncia quando o motivo é Outro.',
                maximo: 'Os detalhes não podem exceder 1000 caracteres.',
            },
        },
    });

    const denuncia = new ValidadorFormulario(campos['formulario-denuncia'], {
        ...configuracaoDenuncia(false),
        eventosTempoReal: ['input', 'change'],
        aoSucesso: acoes.denunciar,
    });

    const atualizarObrigatoriedade = (obrigatorio) => {
        campos['detalhes-denuncia'].required = obrigatorio;
        campos['detalhes-obrigatorios'].hidden = !obrigatorio;
        denuncia.atualizarConfiguracao(configuracaoDenuncia(obrigatorio));
    };

    campos['motivo-denuncia'].addEventListener('change', () => {
        atualizarObrigatoriedade(campos['motivo-denuncia'].value === 'outro');
    });

    campos['formulario-denuncia'].addEventListener('reset', () => {
        atualizarObrigatoriedade(false);
    });

    return { pesquisa, mensagem, denuncia };
}

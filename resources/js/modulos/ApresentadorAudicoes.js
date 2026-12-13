/**
 * Apresenta os estados de audição confirmados pelo servidor.
 *
 * Partilhado pelas audições manuais e pelas avaliações.
 *
 * @since 2.0.0
 */

/**
 * Verifica se o valor recebido é um objeto simples.
 *
 * @param {unknown} valor Valor recebido.
 * @returns {boolean}
 */
function eObjeto(valor) {
    return typeof valor === 'object'
        && valor !== null
        && !Array.isArray(valor);
}

/**
 * Atualiza a apresentação de uma audição.
 *
 * @param {HTMLButtonElement} botao Botão da interação.
 * @param {Record<string, unknown>} dados Dados devolvidos.
 * @param {Function} atualizarTooltip Atualização do tooltip.
 * @param {Function} recalcularProgresso Atualização do progresso.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
export function atualizarAudicao(
    botao,
    dados,
    atualizarTooltip,
    recalcularProgresso = atualizarProgressoAudicao,
) {
    const cartao = botao.closest('.cartao-metal-thursday');

    if (
        !Object.hasOwn(dados, 'audicoes_sincronizadas')
        || !(cartao instanceof HTMLElement)
        || !botao.dataset.identificadorAudivel
    ) {
        aplicarEstadoAudicao(botao, dados, atualizarTooltip);

        if (botao.hasAttribute('data-conta-progresso-audicao')) {
            recalcularProgresso(botao);
        }

        return;
    }

    const atualizacoes = prepararAtualizacaoAudicao(botao, dados);

    aplicarAudicoesSincronizadas(
        botao,
        dados,
        atualizacoes,
        atualizarTooltip,
        recalcularProgresso,
    );
}

/**
 * Valida os estados de audição sem alterar a interface.
 *
 * @param {object} dados Resposta do servidor.
 * @returns {Map} Estados validados por identidade.
 */
export function validarEstadosAudicao(dados) {
    const estados = dados.audicoes_sincronizadas;
    const estadosPorEntidade = new Map();

    if (!Array.isArray(estados) || estados.length === 0) {
        throw new Error('Resposta de audições sincronizadas inválida.');
    }

    for (const estado of estados) {
        if (
            !eObjeto(estado)
            || !['metal-thursday', 'seccao-metal-thursday'].includes(estado.tipo_audivel)
            || !Number.isSafeInteger(estado.identificador_audivel)
            || estado.identificador_audivel < 1
            || typeof estado.marcado_como_ouvido !== 'boolean'
            || !Number.isSafeInteger(estado.numero_audicoes)
            || estado.numero_audicoes < 0
            || typeof estado.conteudo_indicador_html !== 'string'
            || estado.conteudo_indicador_html.trim() === ''
        ) {
            throw new Error('Estado de audição sincronizado inválido.');
        }

        const chave = `${estado.tipo_audivel}:${estado.identificador_audivel}`;

        if (estadosPorEntidade.has(chave)) {
            throw new Error('Estado de audição sincronizado duplicado.');
        }

        estadosPorEntidade.set(chave, estado);
    }

    return estadosPorEntidade;
}

/**
 * Prepara todas as atualizações antes de modificar o DOM.
 *
 * @param {HTMLButtonElement} botao Botão da entidade.
 * @param {object} dados Resposta do servidor.
 * @param {Map} estadosPorEntidade Estados previamente validados.
 * @returns {Map} Atualizações preparadas.
 */
export function prepararAtualizacaoAudicao(
    botao,
    dados,
    estadosPorEntidade = validarEstadosAudicao(dados),
) {
    const cartao = botao.closest('.cartao-metal-thursday');

    if (!(cartao instanceof HTMLElement)) {
        throw new Error('Publicação da audição indisponível.');
    }

    const atualizacoes = new Map();

    // Validar todos os estados necessários antes de modificar a interface.
    for (const elemento of obterBotoesAudicao(cartao)) {
        const chave = `${elemento.dataset.tipoAudivel}:${elemento.dataset.identificadorAudivel}`;
        const estado = estadosPorEntidade.get(chave);

        if (!estado) {
            if (
                elemento === botao
                || elemento.dataset.tipoAudivel === 'metal-thursday'
                || elemento.hasAttribute('data-conta-progresso-audicao')
            ) {
                throw new Error('Resposta de audições incompleta. Atualiza a página.');
            }

            continue;
        }

        atualizacoes.set(elemento, estado);
    }

    const estadoAcionado = atualizacoes.get(botao);

    if (
        !estadoAcionado
        || estadoAcionado.marcado_como_ouvido !== dados.marcado_como_ouvido
        || estadoAcionado.numero_audicoes !== dados.numero_audicoes
        || estadoAcionado.conteudo_indicador_html !== dados.conteudo_indicador_html
    ) {
        throw new Error('Resposta de audições inconsistente.');
    }

    return atualizacoes;
}

/**
 * Aplica estados de audição previamente validados.
 *
 * @param {HTMLButtonElement} botao Botão da entidade.
 * @param {object} dados Resposta do servidor.
 * @param {Map} atualizacoes Atualizações preparadas.
 * @param {Function} atualizarTooltip Atualização do tooltip.
 * @param {Function} recalcularProgresso Atualização do progresso.
 * @returns {void}
 */
export function aplicarAudicoesSincronizadas(
    botao,
    dados,
    atualizacoes,
    atualizarTooltip,
    recalcularProgresso = atualizarProgressoAudicao,
) {
    const cartao = botao.closest('.cartao-metal-thursday');

    if (!(cartao instanceof HTMLElement) || !cartao.isConnected) {
        return;
    }

    for (const [elemento, estado] of atualizacoes) {
        aplicarEstadoAudicao(elemento, estado, atualizarTooltip);
    }

    recalcularProgresso(botao);

    const estadoPublicacao = dados.estado_audicao_publicacao;

    if (
        cartao.isConnected
        && ['por_ouvir', 'parcial', 'ouvidas'].includes(estadoPublicacao)
    ) {
        cartao.dispatchEvent(new CustomEvent(
            'metalthursday:audicao-atualizada',
            {
                bubbles: true,
                detail: {
                    estadoPublicacao,
                },
            },
        ));
    }
}

/**
 * Obtém exclusivamente os botões de audição da publicação indicada.
 *
 * @param {HTMLElement} cartao Cartão da publicação.
 * @returns {Array<HTMLButtonElement>} Botões de audição.
 */
export function obterBotoesAudicao(cartao) {
    return Array.from(cartao.querySelectorAll(
        'button[data-tipo-interacao="alternar-audicao"]',
    )).filter((botao) => botao.closest('.cartao-metal-thursday') === cartao);
}

/**
 * Aplica o estado e os indicadores de uma única entidade audível.
 *
 * @param {HTMLButtonElement} botao Botão da entidade.
 * @param {Record<string, unknown>} dados Estado confirmado pelo servidor.
 * @param {Function} atualizarTooltip Atualização do tooltip.
 * @returns {void}
 */
export function aplicarEstadoAudicao(botao, dados, atualizarTooltip) {
    if (typeof dados.marcado_como_ouvido !== 'boolean') {
        return;
    }

    const tipoAudivel = botao.dataset.tipoAudivel;

    if (
        tipoAudivel !== 'seccao-metal-thursday'
        && tipoAudivel !== 'metal-thursday'
    ) {
        return;
    }

    const marcadoComoOuvido =
        dados.marcado_como_ouvido;

    botao.dataset.estadoAudicao =
        String(marcadoComoOuvido);

    const numeroAudicoes = Number.parseInt(
        String(dados.numero_audicoes ?? ''),
        10,
    );

    const texto =
        tipoAudivel === 'seccao-metal-thursday'
            ? marcadoComoOuvido
                ? 'Ouvido'
                : 'Marcar como ouvido'
            : marcadoComoOuvido
                ? 'Ouvida'
                : 'Marcar como ouvida';

    const descricaoAcao =
        tipoAudivel === 'seccao-metal-thursday'
            ? marcadoComoOuvido
                ? 'Marcar como não ouvido'
                : 'Marcar como ouvido'
            : marcadoComoOuvido
                ? 'Marcar MetalThursday como não ouvida'
                : 'Marcar MetalThursday como ouvida';

    const textoBotao = botao.querySelector(
        '[data-texto-interacao]',
    );

    if (textoBotao instanceof HTMLElement) {
        textoBotao.textContent = texto;
    }

    botao.removeAttribute('aria-pressed');

    botao.setAttribute(
        'aria-label',
        descricaoAcao,
    );

    const contentorInteracoes = botao.closest(
        '[data-contentor-interacoes]',
    );

    const apresentacaoAudicoes =
        contentorInteracoes?.querySelector(
            '.apresentacao-audicoes',
        );

    if (!(apresentacaoAudicoes instanceof HTMLElement)) {
        return;
    }

    const quantidade = apresentacaoAudicoes.querySelector(
        '.quantidade-audicoes',
    );

    if (
        quantidade instanceof HTMLElement
        && Number.isInteger(numeroAudicoes)
        && numeroAudicoes >= 0
    ) {
        quantidade.textContent =
            String(numeroAudicoes);
    }

    if (
        Number.isInteger(numeroAudicoes)
        && numeroAudicoes >= 0
    ) {
        apresentacaoAudicoes.setAttribute(
            'aria-label',
            `Consultar detalhes das audições. Total: ${numeroAudicoes}.`,
        );
    }

    const conteudo =
        dados.conteudo_indicador_html;

    if (
        typeof conteudo === 'string'
        && conteudo.trim() !== ''
    ) {
        atualizarTooltip(
            apresentacaoAudicoes,
            conteudo,
        );
    }
}

/**
 * Recalcula o progresso a partir dos estados confirmados das secções.
 *
 * @param {HTMLButtonElement} botao Botão da audição atualizada.
 * @returns {void}
 */
export function atualizarProgressoAudicao(botao) {
    const cartao = botao.closest('.cartao-metal-thursday');

    if (!(cartao instanceof HTMLElement) || !cartao.isConnected) {
        return;
    }

    const progresso = cartao.querySelector(
        '[data-progresso-audicao]',
    );

    if (!(progresso instanceof HTMLElement)) {
        return;
    }

    const texto = progresso.querySelector(
        '[data-progresso-audicao-texto]',
    );

    const percentagemTexto = progresso.querySelector(
        '[data-progresso-audicao-percentagem]',
    );

    const barra = progresso.querySelector(
        '[data-progresso-audicao-barra]',
    );

    if (
        !(texto instanceof HTMLElement)
        || !(percentagemTexto instanceof HTMLElement)
        || !(barra instanceof HTMLProgressElement)
    ) {
        return;
    }

    const seccoes = Array.from(cartao.querySelectorAll(
        'button[data-conta-progresso-audicao]'
        + '[data-tipo-interacao="alternar-audicao"]'
        + '[data-tipo-audivel="seccao-metal-thursday"]',
    ));

    const total = seccoes.length;

    if (
        total === 0
        || seccoes.some(
            (seccao) => !['true', 'false'].includes(
                seccao.dataset.estadoAudicao,
            ),
        )
    ) {
        return;
    }

    const ouvidas = seccoes.filter(
        (seccao) => seccao.dataset.estadoAudicao === 'true',
    ).length;

    const percentagem = ouvidas === 0
        ? 0
        : ouvidas === total
            ? 100
            : Math.max(1, Math.min(
                99,
                Math.round(ouvidas * 100 / total),
            ));

    const unidade = total === 1
        ? 'secção ouvida'
        : 'secções ouvidas';

    texto.textContent = `${ouvidas} de ${total} ${unidade}`;
    percentagemTexto.textContent = `${percentagem}%`;
    barra.value = percentagem;
}

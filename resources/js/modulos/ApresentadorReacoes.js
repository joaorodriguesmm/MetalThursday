/**
 * Obtém o grupo de reações associado ao controlo.
 *
 * @param {HTMLButtonElement} botao
 * @returns {HTMLElement|null}
 */
export function obterGrupoReacoes(botao) {
    return botao.closest('[data-reacoes], [data-reacoes-comentario]');
}

/**
 * Obtém os controlos de reação do conteúdo.
 *
 * @param {HTMLButtonElement} botao
 * @returns {HTMLButtonElement[]}
 */
export function obterBotoesReacao(botao) {
    return Array.from(
        obterGrupoReacoes(botao)
            ?.querySelectorAll('button[data-tipo-interacao="definir-reacao"]')
            ?? [],
    );
}

/**
 * Determina a reação pretendida.
 *
 * @param {HTMLButtonElement} botao
 * @returns {{reacao_desejada: string}}
 */
export function obterDadosReacao(botao) {
    const grupo = obterGrupoReacoes(botao);
    const botoes = obterBotoesReacao(botao);
    const tipos = botoes.map((elemento) => elemento.dataset.reacao);
    const tipo = botao.dataset.reacao;
    const atual = grupo?.dataset.tipoReacaoAtual;

    if (
        !grupo
        || !tipo
        || !botoes.includes(botao)
        || (atual !== '' && !tipos.includes(atual))
    ) {
        throw new TypeError('Estado de reação inválido.');
    }

    return {
        reacao_desejada: atual === tipo ? 'nenhuma' : tipo,
    };
}

/**
 * Aplica o estado confirmado pelo servidor.
 *
 * @param {HTMLButtonElement} botao
 * @param {Record<string, unknown>} dados
 * @returns {void}
 */
export function aplicarReacao(botao, dados) {
    const grupo = obterGrupoReacoes(botao);
    const botoes = obterBotoesReacao(botao);
    const tipos = botoes.map((elemento) => elemento.dataset.reacao);

    const tipo = dados.tipo_reacao;
    const contagens = dados.contagens_reacoes;

    if (
        !grupo
        || tipos.length === 0
        || new Set(tipos).size !== tipos.length
        || (tipo !== null && !tipos.includes(tipo))
        || dados.adicionado !== (tipo !== null)
        || !contagens
        || typeof contagens !== 'object'
        || Array.isArray(contagens)
        || Object.keys(contagens).length !== tipos.length
        || tipos.some((chave) =>
            !Object.hasOwn(contagens, chave)
            || !Number.isSafeInteger(contagens[chave])
            || contagens[chave] < 0
        )
    ) {
        throw new TypeError('Resposta de reação inválida.');
    }

    const total = tipos.reduce(
        (soma, chave) => soma + contagens[chave],
        0,
    );

    if (
        !Number.isSafeInteger(total)
        || dados.numero_reacoes !== total
        || dados.numero_reacoes_positivas !== total - contagens.nao_gosto
        || (tipo !== null && contagens[tipo] === 0)
    ) {
        throw new TypeError('Contagens de reações inválidas.');
    }

    const alternador = grupo.querySelector('[data-alternador-reacoes]');
    const emoji = grupo.querySelector('[data-emoji-reacao-atual]');
    const designacao = grupo.querySelector('[data-designacao-reacao-atual]');
    const resumo = grupo.querySelector('[data-abrir-utilizadores-reacoes]');

    const indicadores = new Map(
        Array.from(grupo.querySelectorAll('[data-contagem-reacao]'))
            .map((elemento) => [
                elemento.dataset.contagemReacao,
                elemento,
            ]),
    );

    if (
        !alternador
        || !emoji
        || !designacao
        || !resumo
        || tipos.some((chave) =>
            !indicadores.get(chave)
                ?.querySelector('[data-valor-contagem-reacao]')
        )
    ) {
        throw new TypeError('Interface de reações inválida.');
    }

    const selecionado = botoes.find(
        (elemento) => elemento.dataset.reacao === tipo,
    );

    grupo.dataset.tipoReacaoAtual = tipo ?? '';

    for (const elemento of botoes) {
        const ativo = elemento === selecionado;

        elemento.setAttribute('aria-pressed', String(ativo));
        elemento.classList.toggle('active', ativo);
    }

    emoji.textContent = selecionado?.dataset.emojiReacao ?? '';
    emoji.hidden = !selecionado;

    designacao.textContent =
        selecionado?.dataset.designacaoReacao ?? 'Reagir';

    alternador.classList.toggle('btn-primary', Boolean(selecionado));
    alternador.classList.toggle('btn-secondary', !selecionado);

    alternador.setAttribute(
        'aria-label',
        selecionado
            ? `Alterar reação: ${designacao.textContent}`
            : (grupo.dataset.labelReagir || 'Reagir ao comentário'),
    );

    for (const chave of tipos) {
        const indicador = indicadores.get(chave);

        indicador.hidden = contagens[chave] === 0;
        indicador.querySelector('[data-valor-contagem-reacao]')
            .textContent = String(contagens[chave]);
    }

    resumo.hidden = total === 0;
}

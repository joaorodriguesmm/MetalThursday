/**
 * Reindexa os nomes enviados pelas linhas de ligações.
 *
 * @param {HTMLFormElement} formulario Formulário.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
export function reindexarLigacoes(
    formulario,
) {
    const lista =
        formulario.querySelector(
            '[data-lista-ligacoes]',
        );

    if (!(lista instanceof HTMLElement)) {
        return;
    }

    lista
        .querySelectorAll(
            '[data-ligacao]',
        )
        .forEach(
            (
                linha,
                indice,
            ) => {
                if (!(linha instanceof HTMLElement)) {
                    return;
                }

                [
                    'titulo',
                    'url',
                ].forEach(
                    (campo) => {
                        const elemento =
                            linha.querySelector(
                                `[data-campo-ligacao="${campo}"]`,
                            );

                        if (
                            elemento instanceof HTMLInputElement
                        ) {
                            elemento.name =
                                `ligacoes[${indice}][${campo}]`;
                        }
                    },
                );
            },
        );
}

/**
 * Limpa a única linha restante de ligações.
 *
 * @param {HTMLElement} linha Linha da ligação.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function limparLinhaLigacao(
    linha,
) {
    linha
        .querySelectorAll(
            '[data-campo-ligacao]',
        )
        .forEach(
            (campo) => {
                if (
                    campo instanceof HTMLInputElement
                ) {
                    campo.value = '';
                }
            },
        );
}

/**
 * Cria uma linha de ligação através do modelo do formulário.
 *
 * @param {HTMLFormElement} formulario Formulário.
 * @param {number} indice Índice da ligação.
 * @param {{titulo: string, url: string}} dados Dados iniciais.
 *
 * @returns {HTMLElement|null} Linha criada.
 *
 * @since 2.0.0
 */
export function criarLinhaLigacao(
    formulario,
    indice,
    dados,
) {
    const modelo =
        formulario.querySelector(
            'template[data-modelo-ligacao]',
        );

    if (!(modelo instanceof HTMLTemplateElement)) {
        return null;
    }

    const fragmento =
        modelo.content.cloneNode(
            true,
        );

    const linha =
        fragmento.querySelector(
            '[data-ligacao]',
        );

    if (!(linha instanceof HTMLElement)) {
        return null;
    }

    const campoTitulo =
        linha.querySelector(
            '[data-campo-ligacao="titulo"]',
        );

    const campoUrl =
        linha.querySelector(
            '[data-campo-ligacao="url"]',
        );

    if (
        !(campoTitulo instanceof HTMLInputElement)
        || !(campoUrl instanceof HTMLInputElement)
    ) {
        return null;
    }

    campoTitulo.name =
        `ligacoes[${indice}][titulo]`;

    campoUrl.name =
        `ligacoes[${indice}][url]`;

    campoTitulo.value =
        dados.titulo;

    campoUrl.value =
        dados.url;

    return linha;
}

/**
 * Acrescenta uma nova linha de ligação ao formulário.
 *
 * @param {HTMLFormElement} formulario Formulário.
 * @param {number} limiteLigacoes Limite de ligações.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function adicionarLigacao(
    formulario,
    limiteLigacoes,
) {
    const lista =
        formulario.querySelector(
            '[data-lista-ligacoes]',
        );

    if (!(lista instanceof HTMLElement)) {
        return;
    }

    const quantidade =
        lista.querySelectorAll(
            '[data-ligacao]',
        ).length;

    if (quantidade >= limiteLigacoes) {
        return;
    }

    const novaLinha =
        criarLinhaLigacao(
            formulario,
            quantidade,
            {
                titulo: '',
                url: '',
            },
        );

    if (!(novaLinha instanceof HTMLElement)) {
        return;
    }

    lista.append(
        novaLinha,
    );

    reindexarLigacoes(
        formulario,
    );

    const primeiroCampo =
        novaLinha.querySelector(
            '[data-campo-ligacao="titulo"]',
        );

    if (
        primeiroCampo instanceof HTMLInputElement
    ) {
        primeiroCampo.focus();
    }
}

/**
 * Remove uma linha de ligação do formulário.
 *
 * @param {HTMLFormElement} formulario Formulário.
 * @param {HTMLButtonElement} botao Botão utilizado.
 * @param {boolean} manterLinhaVazia Preserva a última linha.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function removerLigacao(
    formulario,
    botao,
    manterLinhaVazia,
) {
    const linha =
        botao.closest(
            '[data-ligacao]',
        );

    const lista =
        formulario.querySelector(
            '[data-lista-ligacoes]',
        );

    if (
        !(linha instanceof HTMLElement)
        || !(lista instanceof HTMLElement)
    ) {
        return;
    }

    const linhas =
        lista.querySelectorAll(
            '[data-ligacao]',
        );

    if (manterLinhaVazia && linhas.length <= 1) {
        limparLinhaLigacao(
            linha,
        );

        return;
    }

    linha.remove();

    reindexarLigacoes(
        formulario,
    );
}

/**
 * Inicializa o editor de N ligações.
 *
 * @param {HTMLFormElement} formulario Formulário.
 * @param {number} limiteLigacoes Limite de ligações.
 * @param {boolean} manterLinhaVazia Preserva a última linha.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
export function inicializarEditorLigacoes(
    formulario,
    limiteLigacoes,
    manterLinhaVazia,
) {
    const botaoAdicionar =
        formulario.querySelector(
            '[data-adicionar-ligacao]',
        );

    if (
        botaoAdicionar instanceof HTMLButtonElement
    ) {
        botaoAdicionar.addEventListener(
            'click',
            () => {
                adicionarLigacao(
                    formulario,
                    limiteLigacoes,
                );
            },
        );
    }

    formulario.addEventListener(
        'click',
        (evento) => {
            const alvo =
                evento.target;

            if (!(alvo instanceof Element)) {
                return;
            }

            const botao =
                alvo.closest(
                    '[data-remover-ligacao]',
                );

            if (
                botao instanceof HTMLButtonElement
            ) {
                removerLigacao(
                    formulario,
                    botao,
                    manterLinhaVazia,
                );
            }
        },
    );

    reindexarLigacoes(
        formulario,
    );
}

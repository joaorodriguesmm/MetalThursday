import Modal from 'bootstrap/js/dist/modal';
import {
    adicionarOpcaoTomSelect,
    obterOpcaoResposta,
} from './OpcoesTomSelect';
import GestorAlteracoesMetalThursday from './GestorAlteracoesMetalThursday';
import GestorEdicaoMetalThursday from './GestorEdicaoMetalThursday';
import GestorFormulariosModais from './GestorFormulariosModais';
import GestorImportacaoLancamentoDiscogs
    from './GestorImportacaoLancamentoDiscogs';
import GestorIdentidadeMusical from './GestorIdentidadeMusical';
import GestorLigacoesSecao from './GestorLigacoesSecao';
import GestorResumoValidacaoMetalThursday from './GestorResumoValidacaoMetalThursday';
import GestorSeccoes from './GestorSeccoes';
import IntegracaoMencoesSeccoes from './IntegracaoMencoesSeccoes.js';
import InicializadorTomSelect from './InicializadorTomSelect';
import InicializadorTooltips from './InicializadorTooltips';
import SeletorNomeados from './SeletorNomeados';
import ValidadorFormulario from './ValidadorFormulario';

/**
 * Inicializa os comportamentos partilhados pelos formulários de criação e
 * edição de MetalThursdays.
 *
 * @since 2.0.0
 */

/**
 * Endereços obrigatórios da configuração preparada pelo servidor.
 *
 * @type {ReadonlyArray<string>}
 *
 * @since 2.0.0
 */
const CHAVES_ENDERECOS = Object.freeze([
    'guardarEdicao',
    'guardarArtista',
    'guardarGenero',
    'pesquisarLancamentos',
    'importarLancamento',
    'obterUtilizadorHaMaisTempoSemNomeacao',
]);

/**
 * Identificador do bloco JSON preparado pelo servidor.
 *
 * @since 2.0.0
 */
const IDENTIFICADOR_CONFIGURACAO_FORMULARIO =
    'configuracao-formulario-metal-thursday';

/**
 * Regista o estado de inicializacao de cada formulario HTML.
 * Formularios substituidos possuem estados independentes.
 *
 * @type {WeakMap<HTMLFormElement, 'em_curso'|'concluida'|'falhada'>}
 *
 * @since 2.0.0
 */
const estadosInicializacao = new WeakMap();

/**
 * Determina se um valor é um objeto não nulo.
 *
 * @param {unknown} valor Valor recebido.
 *
 * @returns {boolean} Verdadeiro quando o valor é um objeto simples.
 *
 * @since 2.0.0
 */
function eObjeto(valor) {
    return typeof valor === 'object'
        && valor !== null
        && !Array.isArray(valor);
}

/**
 * Normaliza um endereço da configuração do formulário.
 *
 * Apenas são aceites endereços HTTP ou HTTPS da origem atual.
 *
 * @param {unknown} endereco Endereço recebido.
 * @param {string} chave Chave utilizada na mensagem de erro.
 *
 * @returns {string} Endereço normalizado.
 *
 * @throws {TypeError} Quando o endereço é inválido.
 *
 * @since 2.0.0
 */
function normalizarEndereco(endereco, chave) {
    if (
        typeof endereco !== 'string'
        || endereco.trim() === ''
    ) {
        throw new TypeError(
            `O endereço "${chave}" do formulário de MetalThursday é inválido.`,
        );
    }

    try {
        const url = new URL(
            endereco.trim(),
            window.location.origin,
        );

        if (
            !['http:', 'https:'].includes(url.protocol)
            || url.origin !== window.location.origin
        ) {
            throw new TypeError();
        }

        return url.href;
    } catch {
        throw new TypeError(
            `O endereço "${chave}" do formulário de MetalThursday é inválido.`,
        );
    }
}

/**
 * Obtém e valida a configuração do formulário preparada pelo servidor.
 *
 * @returns {{
 *     enderecos: Readonly<Record<string, string>>
 * }} Configuração validada.
 *
 * @throws {Error} Quando o bloco de configuração não existe, está vazio ou
 *     contém JSON inválido.
 * @throws {TypeError} Quando a configuração é inválida.
 *
 * @since 2.0.0
 */
export function obterConfiguracaoFormulario() {
    const elemento =
        document.getElementById(
            IDENTIFICADOR_CONFIGURACAO_FORMULARIO,
        );

    if (!(elemento instanceof HTMLScriptElement)) {
        throw new Error(
            'Não foi encontrada a configuração do formulário de MetalThursday.',
        );
    }

    const conteudo =
        elemento.textContent?.trim()
        ?? '';

    if (conteudo === '') {
        throw new Error(
            'A configuração do formulário de MetalThursday está vazia.',
        );
    }

    let configuracao;

    try {
        configuracao =
            JSON.parse(
                conteudo,
            );
    } catch (erro) {
        throw new Error(
            'A configuração do formulário de MetalThursday contém JSON inválido.',
            {
                cause: erro,
            },
        );
    }

    if (
        !eObjeto(configuracao)
        || !eObjeto(configuracao.enderecos)
    ) {
        throw new TypeError(
            'A configuração do formulário de MetalThursday é inválida.',
        );
    }

    const enderecos = Object.fromEntries(
        CHAVES_ENDERECOS.map((chave) => [
            chave,
            normalizarEndereco(
                configuracao.enderecos[chave],
                chave,
            ),
        ]),
    );

    return {
        enderecos: Object.freeze(
            enderecos,
        ),
    };
}

/**
 * Obtém um formulário obrigatório através do identificador HTML.
 *
 * @param {string} identificador Identificador do formulário.
 *
 * @returns {HTMLFormElement} Formulário encontrado.
 *
 * @throws {TypeError} Quando o identificador ou o formulário são inválidos.
 *
 * @since 2.0.0
 */
function obterFormulario(identificador) {
    if (
        typeof identificador !== 'string'
        || identificador.trim() === ''
    ) {
        throw new TypeError(
            'O identificador do formulário de MetalThursday é obrigatório.',
        );
    }

    const identificadorNormalizado =
        identificador.trim();

    const formulario = document.getElementById(
        identificadorNormalizado,
    );

    if (!(formulario instanceof HTMLFormElement)) {
        throw new TypeError(
            `Não foi encontrado o formulário "${identificadorNormalizado}".`,
        );
    }

    return formulario;
}

/**
 * Obtém obrigatoriamente um elemento através do identificador HTML.
 *
 * @param {string} identificador Identificador do elemento.
 * @param {Function} tipoElemento Tipo esperado.
 * @param {string} descricao Descrição utilizada na mensagem de erro.
 *
 * @returns {Element} Elemento encontrado.
 *
 * @throws {TypeError} Quando o elemento não existe ou possui tipo inválido.
 *
 * @since 2.0.0
 */
function obterElementoObrigatorio(
    identificador,
    tipoElemento,
    descricao,
) {
    const elemento = document.getElementById(
        identificador,
    );

    if (!(elemento instanceof tipoElemento)) {
        throw new TypeError(
            `Não foi encontrado ${descricao} válido.`,
        );
    }

    return elemento;
}

/**
 * Obtém o limite máximo definido num campo textual.
 *
 * @param {string} identificador Identificador HTML do campo.
 * @param {number} valorPredefinido Valor utilizado quando o campo não existe.
 *
 * @returns {number} Limite máximo positivo.
 *
 * @since 2.0.0
 */
function obterComprimentoMaximo(
    identificador,
    valorPredefinido,
) {
    return obterComprimentoMaximoCampo(
        document.getElementById(
            identificador,
        ),
        valorPredefinido,
    );
}

/**
 * Obtém o limite máximo de um campo textual já encontrado.
 *
 * @param {Element|null} campo Campo recebido.
 * @param {number} valorPredefinido Valor utilizado quando não existe limite.
 *
 * @returns {number} Limite máximo positivo.
 *
 * @since 2.0.0
 */
function obterComprimentoMaximoCampo(
    campo,
    valorPredefinido,
) {
    if (
        (
            campo instanceof HTMLInputElement
            || campo instanceof HTMLTextAreaElement
        )
        && Number.isInteger(campo.maxLength)
        && campo.maxLength > 0
    ) {
        return campo.maxLength;
    }

    return valorPredefinido;
}

/**
 * Valida se todos os valores de uma seleção são identificadores positivos.
 *
 * @param {object} contexto Contexto fornecido pelo validador.
 * @param {unknown} contexto.valor Valor do campo.
 *
 * @returns {true|string} Verdadeiro ou mensagem de erro.
 *
 * @since 2.0.0
 */
function validarListaIdentificadores({
    valor,
}) {
    if (
        Array.isArray(valor)
        && valor.length > 0
        && valor.every(
            (identificador) => (
                typeof identificador === 'string'
                && /^[1-9]\d*$/u.test(
                    identificador,
                )
            ),
        )
    ) {
        return true;
    }

    return 'A seleção contém um identificador inválido.';
}

/**
 * Cria uma regra que valida o intervalo numérico definido num campo.
 *
 * @param {HTMLInputElement} campo Campo numérico.
 * @param {string} mensagem Mensagem apresentada quando o valor está fora do
 *     intervalo.
 *
 * @returns {Function} Regra de validação.
 *
 * @since 2.0.0
 */
function criarRegraIntervaloNumerico(
    campo,
    mensagem,
) {
    const minimoRecebido = campo.min === ''
        ? null
        : Number(campo.min);

    const maximoRecebido = campo.max === ''
        ? null
        : Number(campo.max);

    const minimo = Number.isFinite(
        minimoRecebido,
    )
        ? minimoRecebido
        : null;

    const maximo = Number.isFinite(
        maximoRecebido,
    )
        ? maximoRecebido
        : null;

    return ({ valor }) => {
        const numero = typeof valor === 'string'
            ? Number(valor)
            : Number.NaN;

        if (!Number.isInteger(numero)) {
            return true;
        }

        if (
            (minimo !== null && numero < minimo)
            || (maximo !== null && numero > maximo)
        ) {
            return mensagem;
        }

        return true;
    };
}

/**
 * Apresenta ou remove o erro geral das secções.
 *
 * @param {HTMLElement} elemento Elemento de feedback.
 * @param {string} mensagem Mensagem apresentada.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function atualizarErroSeccoes(
    elemento,
    mensagem,
) {
    const possuiErro = mensagem !== '';

    elemento.textContent = mensagem;

    elemento.classList.toggle(
        'd-block',
        possuiErro,
    );

    elemento.hidden = !possuiErro;
}

/**
 * Valida um campo pertencente a uma secção.
 *
 * @param {ValidadorFormulario} validador Validador principal.
 * @param {Element|null} campo Campo validado.
 * @param {Array<string|Function>} regras Regras aplicáveis.
 * @param {Record<string, string>} mensagens Mensagens das regras.
 *
 * @returns {boolean} Verdadeiro quando o campo existe e é válido.
 *
 * @since 2.0.0
 */
function validarCampoSeccao(
    validador,
    campo,
    regras,
    mensagens,
) {
    if (
        !(campo instanceof HTMLInputElement)
        && !(campo instanceof HTMLSelectElement)
        && !(campo instanceof HTMLTextAreaElement)
    ) {
        return false;
    }

    return validador.validarCampoComRegras(
        campo,
        regras,
        mensagens,
    );
}

/**
 * Valida se um valor representa um URL absoluto HTTP ou HTTPS.
 *
 * @param {object} contexto Contexto fornecido pelo validador.
 * @param {unknown} contexto.valor Valor recebido.
 *
 * @returns {true|string} Verdadeiro ou mensagem de erro.
 *
 * @since 2.0.0
 */
function validarUrlLigacao({
    valor,
}) {
    if (typeof valor !== 'string') {
        return 'A ligação deve ser um URL HTTP ou HTTPS válido.';
    }

    try {
        const url = new URL(
            valor.trim(),
        );

        return ['http:', 'https:'].includes(
            url.protocol,
        )
            ? true
            : 'A ligação deve ser um URL HTTP ou HTTPS válido.';
    } catch {
        return 'A ligação deve ser um URL HTTP ou HTTPS válido.';
    }
}

/**
 * Valida todas as ligações atualmente presentes numa secção.
 *
 * A ausência de ligações é válida. Cada linha existente exige um URL válido e
 * apenas as ligações da plataforma "Outro" exigem uma etiqueta.
 *
 * @param {ValidadorFormulario} validador Validador principal.
 * @param {HTMLElement} seccao Secção validada.
 *
 * @returns {boolean} Verdadeiro quando todas as ligações são válidas.
 *
 * @since 2.0.0
 */
function validarLigacoesSecao(
    validador,
    seccao,
) {
    let ligacoesValidas = true;

    seccao.querySelectorAll(
        '[data-ligacao-seccao]',
    ).forEach((linha) => {
        if (!(linha instanceof HTMLElement)) {
            return;
        }

        const campoUrl = linha.querySelector(
            '[data-campo-url-ligacao]',
        );

        const campoEtiqueta = linha.querySelector(
            '[data-campo-etiqueta-ligacao]',
        );

        const urlValido = validarCampoSeccao(
            validador,
            campoUrl,
            [
                'obrigatorio',

                `maximo:${obterComprimentoMaximoCampo(
                    campoUrl,
                    2048,
                )}`,

                validarUrlLigacao,
            ],
            {
                obrigatorio:
                    'Por favor, insere a ligação.',

                maximo:
                    'A ligação excede o comprimento máximo permitido.',
            },
        );

        if (!urlValido) {
            ligacoesValidas = false;
            return;
        }

        const plataforma =
            campoUrl instanceof HTMLInputElement
                ? GestorLigacoesSecao
                    .detetarPlataforma(
                        campoUrl.value,
                    )
                : null;

        const eOutro =
            plataforma?.valor
            === GestorLigacoesSecao
                .PLATAFORMAS
                .outro
                .valor;

        if (eOutro) {
            const etiquetaValida =
                validarCampoSeccao(
                    validador,
                    campoEtiqueta,
                    [
                        'obrigatorio',

                        `maximo:${obterComprimentoMaximoCampo(
                            campoEtiqueta,
                            255,
                        )}`,
                    ],
                    {
                        obrigatorio:
                            'Indica uma etiqueta para a ligação personalizada.',

                        maximo:
                            'A etiqueta excede o comprimento máximo permitido.',
                    },
                );

            if (!etiquetaValida) {
                ligacoesValidas = false;
            }

            return;
        }

        if (
            campoEtiqueta instanceof HTMLInputElement
            && campoEtiqueta.name !== ''
        ) {
            validador.limparErroCampo(
                campoEtiqueta.name,
            );
        }
    });

    return ligacoesValidas;
}

/**
 * Determina se o tipo selecionado exige os campos de detalhe.
 *
 * @param {HTMLSelectElement} selecaoTipo Seleção do tipo de secção.
 *
 * @returns {boolean} Verdadeiro quando os detalhes são obrigatórios.
 *
 * @since 2.0.0
 */
function seccaoExigeDetalhes(
    selecaoTipo,
) {
    return selecaoTipo.selectedOptions
        .item(0)
        ?.dataset
        .exigeDetalhes === 'true';
}

/**
 * Valida uma secção do formulário.
 *
 * @param {ValidadorFormulario} validador Validador principal.
 * @param {HTMLElement} seccao Secção validada.
 *
 * @returns {boolean} Verdadeiro quando a secção é válida.
 *
 * @since 2.0.0
 */
function validarSeccao(
    validador,
    seccao,
) {
    const selecaoTipo = seccao.querySelector(
        '.seletor-tipo-seccao',
    );

    const descricao = seccao.querySelector(
        '[name$="[descricao]"]',
    );

    const tipoValido = validarCampoSeccao(
        validador,
        selecaoTipo,
        [
            'obrigatorio',
            'inteiro',
        ],
        {
            obrigatorio:
                'Por favor, seleciona o tipo de secção.',

            inteiro:
                'O tipo de secção selecionado não é válido.',
        },
    );

    const descricaoValida = validarCampoSeccao(
        validador,
        descricao,
        [
            'obrigatorio',
            `maximo:${obterComprimentoMaximoCampo(
                descricao,
                65535,
            )}`,
        ],
        {
            obrigatorio:
                'Por favor, insere a descrição.',

            maximo:
                'A descrição excede o comprimento máximo permitido.',
        },
    );

    let seccaoValida = tipoValido
        && descricaoValida;

    if (
        !(selecaoTipo instanceof HTMLSelectElement)
        || !seccaoExigeDetalhes(
            selecaoTipo,
        )
    ) {
        return seccaoValida;
    }

    const artista = seccao.querySelector(
        '[name$="[artista_id]"]',
    );

    const titulo = seccao.querySelector(
        '[name$="[titulo]"]',
    );

    const ano = seccao.querySelector(
        '[name$="[ano]"]',
    );

    const eLancamento =
        selecaoTipo.selectedOptions
            .item(0)
            ?.dataset
            .identificadorTipoSeccao === 'lancamento';

    const validacoes = [
        validarCampoSeccao(
            validador,
            artista,
            [
                'obrigatorio',
                'inteiro',
            ],
            {
                obrigatorio:
                    'Por favor, seleciona o artista.',

                inteiro:
                    'O artista selecionado não é válido.',
            },
        ),

        validarLigacoesSecao(
            validador,
            seccao,
        ),

        eLancamento
            ? true
            : validarCampoSeccao(
                validador,
                titulo,
                [
                    'obrigatorio',
                    `maximo:${obterComprimentoMaximoCampo(
                        titulo,
                        255,
                    )}`,
                ],
                {
                    obrigatorio:
                        'Por favor, insere o título.',

                    maximo:
                        'O título excede o comprimento máximo permitido.',
                },
            ),

        eLancamento
            ? true
            : validarCampoSeccao(
                validador,
                ano,
                ano instanceof HTMLInputElement
                    ? [
                        'obrigatorio',
                        'inteiro',

                        criarRegraIntervaloNumerico(
                            ano,
                            'O ano indicado não pertence ao intervalo permitido.',
                        ),
                    ]
                    : [
                        'obrigatorio',
                        'inteiro',
                    ],
                {
                    obrigatorio:
                        'Por favor, insere o ano.',

                    inteiro:
                        'O ano deve ser um número inteiro.',
                },
            ),
    ];

    if (
        validacoes.some(
            (resultado) => !resultado,
        )
    ) {
        seccaoValida = false;
    }

    return seccaoValida;
}

/**
 * Valida todas as secções do formulário.
 *
 * @param {ValidadorFormulario} validador Validador principal.
 * @param {HTMLElement} contentorSeccoes Contentor das secções.
 * @param {HTMLElement} elementoFeedback Elemento do erro geral.
 *
 * @returns {boolean} Verdadeiro quando todas as secções são válidas.
 *
 * @since 2.0.0
 */
function validarSeccoes(
    validador,
    contentorSeccoes,
    elementoFeedback,
) {
    const seccoes = Array.from(
        contentorSeccoes.querySelectorAll(
            '.item-seccao',
        ),
    ).filter(
        (seccao) =>
            seccao instanceof HTMLElement,
    );

    if (seccoes.length === 0) {
        atualizarErroSeccoes(
            elementoFeedback,
            'É necessário adicionar, pelo menos, uma secção.',
        );

        return false;
    }

    atualizarErroSeccoes(
        elementoFeedback,
        '',
    );

    let todasSeccoesValidas = true;

    seccoes.forEach((seccao) => {
        if (
            !validarSeccao(
                validador,
                seccao,
            )
        ) {
            todasSeccoesValidas = false;
        }
    });

    return todasSeccoesValidas;
}

/**
 * Revalida uma secção depois de a validação personalizada ter sido ativada.
 *
 * @param {HTMLFormElement} formulario Formulário principal.
 * @param {ValidadorFormulario} validador Validador principal.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function configurarValidacaoTempoRealSeccoes(
    formulario,
    validador,
) {
    let validacaoAtiva = false;
    let seccoesValidadas = new WeakSet();

    const revalidarSeccao = (evento) => {
        if (
            !validacaoAtiva
            || !(evento.target instanceof Element)
        ) {
            return;
        }

        const seccao = evento.target.closest(
            '.item-seccao',
        );

        if (
            !(seccao instanceof HTMLElement)
            || !formulario.contains(
                seccao,
            )
            || !seccoesValidadas.has(seccao)
        ) {
            return;
        }

        validarSeccao(
            validador,
            seccao,
        );
    };

    formulario.addEventListener(
        'submit',
        (evento) => {
            if (
                evento instanceof SubmitEvent
                && evento.submitter instanceof HTMLElement
                && evento.submitter.hasAttribute('formnovalidate')
            ) {
                return;
            }

            validacaoAtiva = true;

            formulario.querySelectorAll(
                '.item-seccao',
            ).forEach((seccao) => {
                if (seccao instanceof HTMLElement) {
                    seccoesValidadas.add(seccao);
                }
            });
        },
    );

    formulario.addEventListener(
        'reset',
        () => {
            validacaoAtiva = false;
            seccoesValidadas = new WeakSet();
        },
    );

    formulario.addEventListener(
        'input',
        revalidarSeccao,
    );

    formulario.addEventListener(
        'change',
        revalidarSeccao,
    );
}

/**
 * Inicializa os tooltips pertencentes a uma secção criada dinamicamente.
 *
 * @param {HTMLElement} seccao Secção criada.
 * @param {InicializadorTooltips} inicializadorTooltips Inicializador dos
 *     tooltips.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function inicializarTooltipsSeccao(
    seccao,
    inicializadorTooltips,
) {
    seccao.querySelectorAll(
        '[data-bs-toggle="tooltip"]',
    ).forEach((elemento) => {
        if (elemento instanceof HTMLElement) {
            inicializadorTooltips.inicializarElemento(
                elemento,
            );
        }
    });
}

/**
 * Inicializa os componentes de uma secção criada dinamicamente.
 *
 * @param {HTMLElement} seccao Secção criada.
 * @param {InicializadorTomSelect} inicializadorTomSelect Inicializador dos
 *     campos Tom Select.
 * @param {InicializadorTooltips} inicializadorTooltips Inicializador dos
 *     tooltips.
 * @param {Map<number, string>} artistasCriados Artistas criados na página.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function inicializarNovaSeccao(
    seccao,
    inicializadorTomSelect,
    inicializadorTooltips,
    artistasCriados,
) {
    new GestorLigacoesSecao(
        seccao,
    );

    inicializadorTomSelect.iniciarTodos(
        seccao,
    );

    const selecaoArtista = seccao.querySelector(
        '.tom-select-artistas',
    );

    if (
        selecaoArtista
        instanceof HTMLSelectElement
    ) {
        artistasCriados.forEach(
            (
                rotulo,
                identificador,
            ) => {
                adicionarOpcaoTomSelect(
                    selecaoArtista.tomselect
                    ?? null,
                    identificador,
                    rotulo,
                );
            },
        );
    }

    inicializarTooltipsSeccao(
        seccao,
        inicializadorTooltips,
    );
}

/**
 * Obtém e valida os dados de uma confirmação de nome de artista repetido.
 *
 * A origem geográfica e o ano de início são opcionais.
 *
 * @param {unknown} erro Erro recebido durante a submissão.
 *
 * @returns {{
 *     mensagem: string,
 *     artistasHomonimos: Array<{
 *         identificador: number,
 *         nome: string,
 *         origemGeografica: {
 *             identificador: number,
 *             nome: string
 *         }|null,
 *         anoInicioAtividade: number|null
 *     }>
 * }|null} Dados normalizados ou nulo quando o erro não corresponde ao
 *     contrato esperado.
 *
 * @since 2.0.0
 */
function obterDadosConfirmacaoNomeRepetidoArtista(
    erro,
) {
    if (
        !eObjeto(erro)
        || !eObjeto(
            erro.response,
        )
        || erro.response.status !== 409
        || !eObjeto(
            erro.response.data,
        )
    ) {
        return null;
    }

    const dados =
        erro.response.data;

    if (
        dados.codigo
            !== 'confirmacao_nome_repetido_necessaria'
        || typeof dados.mensagem !== 'string'
        || dados.mensagem.trim() === ''
        || !Array.isArray(
            dados.artistas_homonimos,
        )
        || dados.artistas_homonimos.length === 0
    ) {
        return null;
    }

    const artistasHomonimos = [];

    for (
        const artista
        of dados.artistas_homonimos
    ) {
        if (
            !eObjeto(artista)
            || !Number.isInteger(
                artista.id,
            )
            || artista.id <= 0
            || typeof artista.nome !== 'string'
            || artista.nome.trim() === ''
        ) {
            return null;
        }

        const origemRecebida =
            artista.origem_geografica
            ?? null;

        if (
            origemRecebida !== null
            && (
                !eObjeto(
                    origemRecebida,
                )
                || !Number.isInteger(
                    origemRecebida.id,
                )
                || origemRecebida.id <= 0
                || typeof origemRecebida.nome
                    !== 'string'
                || origemRecebida.nome.trim()
                    === ''
            )
        ) {
            return null;
        }

        const anoInicioRecebido =
            artista.ano_inicio_atividade
            ?? null;

        if (
            anoInicioRecebido !== null
            && (
                !Number.isInteger(
                    anoInicioRecebido,
                )
                || anoInicioRecebido < 1000
                || anoInicioRecebido
                    > new Date().getFullYear()
            )
        ) {
            return null;
        }

        artistasHomonimos.push(
            {
                identificador:
                    artista.id,

                nome:
                    artista.nome.trim(),

                origemGeografica:
                    origemRecebida === null
                        ? null
                        : {
                            identificador:
                                origemRecebida.id,

                            nome:
                                origemRecebida.nome
                                    .trim(),
                        },

                anoInicioAtividade:
                    anoInicioRecebido,
            },
        );
    }

    return {
        mensagem:
            dados.mensagem.trim(),

        artistasHomonimos,
    };
}

/**
 * Cria a apresentação de um artista homónimo dentro do aviso do modal.
 *
 * Os valores recebidos são inseridos através de `textContent` para não
 * interpretar conteúdo proveniente da resposta como HTML.
 *
 * @param {object} artista Artista homónimo normalizado.
 *
 * @returns {HTMLElement} Elemento criado.
 *
 * @since 2.0.0
 */
function criarElementoArtistaHomonimo(
    artista,
) {
    const contentor =
        document.createElement(
            'div',
        );

    contentor.className =
        'artista-homonimo';

    const nome =
        document.createElement(
            'strong',
        );

    nome.className =
        'artista-homonimo__nome';

    nome.textContent =
        artista.nome;

    const detalhes =
        document.createElement(
            'div',
        );

    detalhes.className =
        'artista-homonimo__detalhes';

    const origem =
        document.createElement(
            'span',
        );

    origem.textContent =
        artista.origemGeografica?.nome
        ?? 'Origem não indicada';

    const separador =
        document.createElement(
            'span',
        );

    separador.textContent =
        '·';

    separador.setAttribute(
        'aria-hidden',
        'true',
    );

    const ano =
        document.createElement(
            'span',
        );

    ano.textContent =
        Number.isInteger(
            artista.anoInicioAtividade,
        )
            ? `Início em ${artista.anoInicioAtividade}`
            : 'Ano de início desconhecido';

    detalhes.append(
        origem,
        separador,
        ano,
    );

    contentor.append(
        nome,
        detalhes,
    );

    return contentor;
}

/**
 * Define se a próxima submissão confirma explicitamente um nome repetido.
 *
 * O campo permanece desativado até o servidor indicar que existem artistas
 * homónimos. Desta forma, uma criação normal nunca envia a confirmação.
 *
 * @param {HTMLFormElement} formulario Formulário de criação do artista.
 * @param {boolean} confirmar Indica se a confirmação deve ser enviada.
 *
 * @returns {boolean}
 *     Verdadeiro quando o campo de confirmação existe e foi atualizado.
 *
 * @since 2.0.0
 */
function definirConfirmacaoNomeRepetidoArtista(
    formulario,
    confirmar,
) {
    const campoConfirmacao =
        formulario.elements.namedItem(
            'confirmar_nome_repetido',
        );

    if (
        !(campoConfirmacao
            instanceof HTMLInputElement)
    ) {
        return false;
    }

    campoConfirmacao.disabled =
        !confirmar;

    return true;
}

/**
 * Associa a mensagem de homonimos ao campo Nome sem alterar
 * as restantes descricoes acessiveis.
 *
 * @param {HTMLFormElement} formulario Formulario do artista.
 * @param {HTMLElement} mensagem Mensagem do conflito.
 * @param {boolean} ativa Indica se a mensagem esta visivel.
 *
 * @returns {void}
 */
function atualizarDescricaoHomonimosArtista(
    formulario,
    mensagem,
    ativa,
) {
    const campoNome = formulario.elements.namedItem(
        'nome',
    );

    if (
        !(campoNome instanceof HTMLInputElement)
        || !mensagem.id
    ) {
        return;
    }

    const descricoes = (
        campoNome.getAttribute('aria-describedby')
        ?? ''
    )
        .split(/\s+/)
        .filter(Boolean)
        .filter(
            (identificador) =>
                identificador !== mensagem.id,
        );

    if (ativa) {
        descricoes.push(mensagem.id);
    }

    if (descricoes.length > 0) {
        campoNome.setAttribute(
            'aria-describedby',
            descricoes.join(' '),
        );

        return;
    }

    campoNome.removeAttribute('aria-describedby');
}

/**
 * Apresenta no modal os artistas com o mesmo nome devolvidos pelo servidor.
 *
 * Depois de apresentar o conflito, ativa a confirmação que será enviada
 * apenas se o utilizador submeter novamente o mesmo formulário.
 *
 * @param {object} dados Dados de confirmação normalizados.
 *
 * @returns {boolean}
 *     Verdadeiro quando a interface foi atualizada com sucesso.
 *
 * @since 2.0.0
 */
function apresentarConfirmacaoNomeRepetidoArtista(
    dados,
) {
    const formulario =
        document.getElementById(
            'formulario-criar-artista',
        );

    if (
        !(formulario
            instanceof HTMLFormElement)
    ) {
        return false;
    }

    const contentorConfirmacao =
        formulario.querySelector(
            '[data-confirmacao-nome-repetido]',
        );

    const elementoMensagem =
        formulario.querySelector(
            '[data-mensagem-confirmacao-nome-repetido]',
        );

    const listaArtistas =
        formulario.querySelector(
            '[data-lista-artistas-homonimos]',
        );

    if (
        !(contentorConfirmacao
            instanceof HTMLElement)
        || !(elementoMensagem
            instanceof HTMLElement)
        || !(listaArtistas
            instanceof HTMLElement)
        || !definirConfirmacaoNomeRepetidoArtista(
            formulario,
            true,
        )
    ) {
        return false;
    }

    elementoMensagem.textContent =
        dados.mensagem;

    const elementosArtistas =
        dados.artistasHomonimos.map(
            (artista) =>
                criarElementoArtistaHomonimo(
                    artista,
                ),
        );

    listaArtistas.replaceChildren(
        ...elementosArtistas,
    );

    contentorConfirmacao.hidden =
        false;

    atualizarDescricaoHomonimosArtista(
        formulario,
        elementoMensagem,
        true,
    );

    return true;
}

/**
 * Remove qualquer confirmação pendente de criação de artista homónimo.
 *
 * O aviso é também limpo para garantir que os candidatos apresentados nunca
 * ficam associados visualmente a um nome diferente.
 *
 * @param {HTMLFormElement} formulario Formulário de criação do artista.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function reporConfirmacaoNomeRepetidoArtista(
    formulario,
) {
    definirConfirmacaoNomeRepetidoArtista(
        formulario,
        false,
    );

    const contentorConfirmacao =
        formulario.querySelector(
            '[data-confirmacao-nome-repetido]',
        );

    const elementoMensagem =
        formulario.querySelector(
            '[data-mensagem-confirmacao-nome-repetido]',
        );

    const listaArtistas =
        formulario.querySelector(
            '[data-lista-artistas-homonimos]',
        );

    if (
        contentorConfirmacao
        instanceof HTMLElement
    ) {
        contentorConfirmacao.hidden =
            true;
    }

    if (
        elementoMensagem
        instanceof HTMLElement
    ) {
        atualizarDescricaoHomonimosArtista(
            formulario,
            elementoMensagem,
            false,
        );

        elementoMensagem.textContent =
            '';
    }

    if (
        listaArtistas
        instanceof HTMLElement
    ) {
        listaArtistas.replaceChildren();
    }
}

/**
 * Trata especificamente o conflito de nome repetido na criação de artistas.
 *
 * @param {unknown} erro Erro recebido durante a submissão AJAX.
 *
 * @returns {boolean}
 *     Verdadeiro apenas quando o conflito foi reconhecido e apresentado.
 *
 * @since 2.0.0
 */
function tratarErroCriacaoArtista(
    erro,
) {
    const dados =
        obterDadosConfirmacaoNomeRepetidoArtista(
            erro,
        );

    if (dados === null) {
        return false;
    }

    return apresentarConfirmacaoNomeRepetidoArtista(
        dados,
    );
}

/**
 * Gere o ciclo de vida da confirmação de nomes repetidos no modal de artista.
 *
 * Uma confirmação só é válida enquanto o nome que originou o conflito não for
 * alterado e enquanto o utilizador mantiver aberto o modal atual.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function configurarConfirmacaoNomeRepetidoArtista(
    contextoCriacaoRapida,
    sinalEventos,
) {
    const formulario =
        document.getElementById(
            'formulario-criar-artista',
        );

    const modal =
        document.getElementById(
            'modal-criar-artista',
        );

    if (
        !(formulario
            instanceof HTMLFormElement)
        || !(modal
            instanceof HTMLElement)
    ) {
        return;
    }

    const campoNome =
        formulario.elements.namedItem(
            'nome',
        );

    if (
        !(campoNome
            instanceof HTMLInputElement)
    ) {
        return;
    }

    reporConfirmacaoNomeRepetidoArtista(
        formulario,
    );

    campoNome.addEventListener(
        'input',
        () => {
            reporConfirmacaoNomeRepetidoArtista(
                formulario,
            );
        },
        { signal: sinalEventos },
    );

    modal.addEventListener(
        'hidden.bs.modal',
        () => {
            contextoCriacaoRapida.versaoArtista += 1;

            reporConfirmacaoNomeRepetidoArtista(
                formulario,
            );

            if (contextoCriacaoRapida.reabrirArtistaAposFecho) {
                contextoCriacaoRapida.reabrirArtistaAposFecho =
                    false;

                Modal.getOrCreateInstance(modal).show();
            }
        },
        { signal: sinalEventos },
    );
}

/**
 * Cria as configurações dos formulários apresentados em modais.
 *
 * @param {InicializadorTomSelect} inicializadorTomSelect Inicializador dos
 *     campos Tom Select.
 * @param {Readonly<Record<string, string>>} enderecos Endereços validados.
 * @param {Map<number, string>} artistasCriados Artistas criados na página.
 * @param {GestorEdicaoMetalThursday} gestorEdicao Gestor da edição por data.
 * @param {object} contextoCriacaoRapida Contexto dos campos que originaram
 *     as criações rápidas.
 *
 * @returns {Array<object>} Configurações dos formulários.
 *
 * @since 2.0.0
 */
function criarConfiguracoesModais(
    inicializadorTomSelect,
    enderecos,
    artistasCriados,
    gestorEdicao,
    contextoCriacaoRapida,
) {
    const maximoNomeEdicao = obterComprimentoMaximo(
        'nome-nova-edicao',
        255,
    );

    const maximoNomeArtista = obterComprimentoMaximo(
        'nome-novo-artista',
        255,
    );

    const maximoNomeGenero = obterComprimentoMaximo(
        'nome-novo-genero',
        100,
    );

    return [
        {
            idFormulario:
                'formulario-criar-edicao',

            url:
                enderecos.guardarEdicao,

            regrasValidacao: {
                nome: [
                    'obrigatorio',
                    `maximo:${maximoNomeEdicao}`,
                ],

                data_inicio: [
                    'obrigatorio',
                    'data',
                ],

                data_fim: [
                    'data',
                    'posterior_ou_igual:data_inicio',
                ],
            },

            mensagensValidacao: {
                nome: {
                    obrigatorio:
                        'Por favor, insere o nome da edição.',

                    maximo:
                        `O nome da edição não pode ter mais de ${maximoNomeEdicao} caracteres.`,
                },

                data_inicio: {
                    obrigatorio:
                        'Por favor, insere a data de início.',

                    data:
                        'A data de início deve ser válida.',
                },

                data_fim: {
                    data:
                        'A data de fim deve ser válida.',

                    posterior_ou_igual:
                        'A data de fim não pode ser anterior à data de início.',
                },
            },

            aoSucesso: (
                dadosResposta,
            ) => {
                if (
                    !eObjeto(dadosResposta)
                    || !eObjeto(
                        dadosResposta.edicao,
                    )
                ) {
                    throw new TypeError(
                        'A resposta de criação da edição não contém dados válidos.',
                    );
                }

                gestorEdicao.adicionarEdicao(
                    dadosResposta.edicao,
                );
            },
        },
        {
            idFormulario:
                'formulario-criar-artista',

            url:
                enderecos.guardarArtista,

            obterContextoSubmissao: () => ({
                selecaoArtistaDestino:
                    contextoCriacaoRapida.selecaoArtistaDestino,
                versaoArtista:
                    contextoCriacaoRapida.versaoArtista,
            }),

            regrasValidacao: {
                nome: [
                    'obrigatorio',
                    `maximo:${maximoNomeArtista}`,
                ],

                origem_geografica_id: [
                    'inteiro',
                ],

                'generos[]': [
                    validarListaIdentificadores,
                ],
            },

            mensagensValidacao: {
                nome: {
                    obrigatorio:
                        'Por favor, insere o nome do artista.',

                    maximo:
                        `O nome do artista não pode ter mais de ${maximoNomeArtista} caracteres.`,
                },

                origem_geografica_id: {
                    inteiro:
                        'A origem geográfica selecionada não é válida.',
                },
            },

            aoErro:
                tratarErroCriacaoArtista,

            aoSucesso: (
                dadosResposta,
                contextoSubmissao = null,
            ) => {
                const opcao = obterOpcaoResposta(
                    dadosResposta,
                    'artista',
                    'rotulo_selecao',
                );

                if (opcao === null) {
                    throw new TypeError(
                        'A resposta de criação do artista não contém dados válidos.',
                    );
                }

                artistasCriados.set(
                    opcao.identificador,
                    opcao.nome,
                );

                document
                    .querySelectorAll(
                        '.tom-select-artistas',
                    )
                    .forEach(
                        (selecao) => {
                            if (
                                selecao
                                instanceof HTMLSelectElement
                            ) {
                                const instancia =
                                    inicializadorTomSelect.iniciar(
                                        selecao,
                                    );

                                if (
                                    !adicionarOpcaoTomSelect(
                                        instancia,
                                        opcao.identificador,
                                        opcao.nome,
                                        selecao
                                        === contextoSubmissao
                                            ?.selecaoArtistaDestino
                                        && contextoSubmissao
                                            ?.versaoArtista
                                            === contextoCriacaoRapida
                                                .versaoArtista,
                                    )
                                ) {
                                    throw new Error(
                                        'Não foi possível atualizar o seletor de artistas.',
                                    );
                                }
                            }
                        },
                    );

                contextoCriacaoRapida
                    .selecaoArtistaDestino =
                    null;
            },
        },
        {
            idFormulario:
                'formulario-criar-genero',

            url:
                enderecos.guardarGenero,

            obterContextoSubmissao: () => ({
                generoParaArtista:
                    contextoCriacaoRapida.generoParaArtista,
                versaoGenero:
                    contextoCriacaoRapida.versaoGenero,
            }),

            regrasValidacao: {
                nome: [
                    'obrigatorio',
                    `maximo:${maximoNomeGenero}`,
                ],
            },

            mensagensValidacao: {
                nome: {
                    obrigatorio:
                        'Por favor, insere o nome do género.',

                    maximo:
                        `O nome do género não pode ter mais de ${maximoNomeGenero} caracteres.`,
                },
            },

            aoSucesso: (
                dadosResposta,
                contextoSubmissao = null,
            ) => {
                const opcao = obterOpcaoResposta(
                    dadosResposta,
                    'genero',
                    'nome',
                );

                if (opcao === null) {
                    throw new TypeError(
                        'A resposta de criação do género não contém dados válidos.',
                    );
                }

                [
                    'generos-novo-artista',
                    'generos-pai-novo-genero',
                ].forEach(
                    (
                        identificadorCampo,
                    ) => {
                        const campo =
                            document.getElementById(
                                identificadorCampo,
                            );

                        if (campo === null) {
                            return;
                        }

                        if (
                            !(campo instanceof HTMLSelectElement)
                            || !adicionarOpcaoTomSelect(
                                inicializadorTomSelect
                                    .obterInstancia(
                                        identificadorCampo,
                                    ),
                                opcao.identificador,
                                opcao.nome,
                                identificadorCampo
                                    === 'generos-novo-artista'
                                && contextoSubmissao?.generoParaArtista
                                    === true
                                && contextoSubmissao?.versaoGenero
                                    === contextoCriacaoRapida.versaoGenero,
                            )
                        ) {
                            throw new Error(
                                'Não foi possível atualizar o seletor de géneros.',
                            );
                        }
                    },
                );
            },
        },
    ];
}

/**
 * Guarda o campo de artista que originou a abertura do modal de criação.
 *
 * A referência é preservada quando o modal do artista é reaberto
 * programaticamente depois da criação de um género.
 *
 * @param {object} contextoCriacaoRapida Contexto partilhado das criações.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function configurarDestinoCriacaoArtista(
    contextoCriacaoRapida,
    sinalEventos,
) {
    const modalArtista =
        document.getElementById(
            'modal-criar-artista',
        );

    if (!(modalArtista instanceof HTMLElement)) {
        return;
    }


    const aberturasPendentes = [];
    let destinoAntesAberturas = null;

    modalArtista.addEventListener(
        'show.bs.modal',
        (evento) => {
            if (aberturasPendentes.length === 0) {
                destinoAntesAberturas =
                    contextoCriacaoRapida.selecaoArtistaDestino;
            }

            contextoCriacaoRapida.versaoArtista += 1;

            const acionador = evento.relatedTarget;
            let destinoPretendido = null;

            if (acionador instanceof Element) {
                const seccao = acionador.closest(
                    '.item-seccao',
                );

                if (seccao instanceof HTMLElement) {
                    const selecao = seccao.querySelector(
                        '.tom-select-artistas',
                    );

                    if (selecao instanceof HTMLSelectElement) {
                        destinoPretendido = selecao;
                    }
                }

                contextoCriacaoRapida.selecaoArtistaDestino =
                    destinoPretendido;
            }

            aberturasPendentes.push({
                evento,
                alterarDestino: acionador instanceof Element,
                destino: destinoPretendido,
            });

            queueMicrotask(() => {
                if (sinalEventos.aborted) {
                    return;
                }
                const ultima =
                    aberturasPendentes[
                        aberturasPendentes.length - 1
                    ];

                if (ultima?.evento !== evento) {
                    return;
                }

                let canceladas = 0;
                let destinoConfirmado = destinoAntesAberturas;

                aberturasPendentes.forEach((abertura) => {
                    if (abertura.evento.defaultPrevented) {
                        canceladas += 1;
                        return;
                    }

                    if (abertura.alterarDestino) {
                        destinoConfirmado = abertura.destino;
                    }
                });

                aberturasPendentes.length = 0;

                contextoCriacaoRapida.versaoArtista -=
                    canceladas;

                if (canceladas > 0) {
                    contextoCriacaoRapida.selecaoArtistaDestino =
                        destinoConfirmado;
                }
            });
        },
        { signal: sinalEventos },
    );

}

const preparadoresAberturaGenero = new WeakMap();

const controladoresEventosModais = new WeakMap();

const estadosRetornoGeneroArtista = new WeakMap();

let capturaAberturaGeneroInstalada = false;

function capturarAberturaDeclarativaGenero(evento) {
    const acionador = evento.target instanceof Element
        ? evento.target.closest(
            '[data-bs-toggle="modal"][data-bs-target="#modal-criar-genero"]',
        )
        : null;

    if (!(acionador instanceof HTMLElement)) {
        return;
    }

    const modalArtista = acionador.closest(
        '#modal-criar-artista',
    );

    if (
        !(modalArtista instanceof HTMLElement)
        || !modalArtista.classList.contains('show')
    ) {
        return;
    }

    preparadoresAberturaGenero
        .get(modalArtista)?.(acionador);
}

/**
 * Mantém o formulário do artista ao criar um género a partir do respetivo
 * modal e reabre o modal do artista quando o modal do género é fechado.
 *
 * @param {object} contextoCriacaoRapida Contexto partilhado das criações.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function configurarRetornoCriacaoGeneroParaArtista(
    contextoCriacaoRapida,
    sinalEventos,
) {
    const modalArtista =
        document.getElementById(
            'modal-criar-artista',
        );

    const modalGenero =
        document.getElementById(
            'modal-criar-genero',
        );

    if (
        !(modalArtista instanceof HTMLElement)
        || !(modalGenero instanceof HTMLElement)
    ) {
        return;
    }

    const estadoAnterior =
        estadosRetornoGeneroArtista.get(modalGenero);

    let regressarAoModalArtista =
        estadoAnterior?.modalArtista === modalArtista
        && estadoAnterior.obterRetorno() === true;

    contextoCriacaoRapida.generoParaArtista =
        regressarAoModalArtista;

    let ultimoEventoAbertura = null;
    let acionadorDeclarativo = null;

    estadosRetornoGeneroArtista.set(
        modalGenero,
        {
            modalArtista,
            obterRetorno: () => (
                regressarAoModalArtista
                && (
                    ultimoEventoAbertura === null
                    || !ultimoEventoAbertura.defaultPrevented
                )
            ),
        },
    );

    // Ao substituir a inicializacao, limpar apenas
    // preservacoes provisórias de operacoes interrompidas.
    // Nao interferir com uma abertura aceite ou com
    // um fecho do artista que ainda esteja em curso.
    sinalEventos.addEventListener(
        'abort',
        () => {
            const aberturaCancelada =
                regressarAoModalArtista
                && ultimoEventoAbertura?.defaultPrevented === true;

            const cliqueInterrompido =
                acionadorDeclarativo !== null
                && modalArtista.classList.contains('show');

            if (
                !aberturaCancelada
                && !cliqueInterrompido
            ) {
                return;
            }

            acionadorDeclarativo = null;
            regressarAoModalArtista = false;

            contextoCriacaoRapida.generoParaArtista =
                false;

            modalArtista.removeAttribute(
                'data-preservar-formularios-ao-fechar',
            );
        },
        { once: true },
    );

    preparadoresAberturaGenero.set(
        modalArtista,
        (acionador) => {
            acionadorDeclarativo = acionador;

            modalArtista.setAttribute(
                'data-preservar-formularios-ao-fechar',
                '',
            );

            queueMicrotask(() => {
                if (sinalEventos.aborted) {
                    return;
                }
                if (acionadorDeclarativo !== acionador) {
                    return;
                }

                acionadorDeclarativo = null;

                if (modalArtista.classList.contains('show')) {
                    modalArtista.removeAttribute(
                        'data-preservar-formularios-ao-fechar',
                    );
                }
            });
        },
    );

    if (!capturaAberturaGeneroInstalada) {
        window.addEventListener(
            'click',
            capturarAberturaDeclarativaGenero,
            true,
        );

        capturaAberturaGeneroInstalada = true;
    }

    modalGenero.addEventListener(
        'show.bs.modal',
        (evento) => {
            contextoCriacaoRapida.versaoGenero += 1;

            ultimoEventoAbertura = evento;

            queueMicrotask(() => {
                if (sinalEventos.aborted) {
                    return;
                }
                if (evento.defaultPrevented) {
                    contextoCriacaoRapida.versaoGenero -= 1;
                }
            });

            const acionador =
                evento.relatedTarget;

            const aberturaDeclarativa =
                acionadorDeclarativo === acionador;

            if (aberturaDeclarativa) {
                acionadorDeclarativo = null;
            }

            regressarAoModalArtista =
                acionador instanceof Element
                && acionador.closest(
                    '#modal-criar-artista',
                ) === modalArtista;

            contextoCriacaoRapida
                .generoParaArtista =
                regressarAoModalArtista;

            if (!regressarAoModalArtista) {
                modalArtista.removeAttribute(
                    'data-preservar-formularios-ao-fechar',
                );

                return;
            }

            if (!aberturaDeclarativa) {
                modalArtista.setAttribute(
                    'data-preservar-formularios-ao-fechar',
                    '',
                );
            }

            queueMicrotask(() => {
                if (sinalEventos.aborted) {
                    return;
                }
                if (
                    ultimoEventoAbertura !== evento
                    || !evento.defaultPrevented
                ) {
                    return;
                }

                const recuperarArtista =
                    aberturaDeclarativa
                    && regressarAoModalArtista;

                regressarAoModalArtista = false;

                contextoCriacaoRapida
                    .generoParaArtista =
                    false;

                if (
                    recuperarArtista
                    && !modalArtista.classList.contains('show')
                    && modalArtista.style.display !== 'none'
                ) {
                    contextoCriacaoRapida.reabrirArtistaAposFecho =
                        true;

                    return;
                }

                modalArtista.removeAttribute(
                    'data-preservar-formularios-ao-fechar',
                );

                if (
                    recuperarArtista
                    && !modalArtista.classList.contains('show')
                ) {
                    Modal.getOrCreateInstance(
                        modalArtista,
                    ).show();
                }
            });
        },
        { signal: sinalEventos },
    );

    modalGenero.addEventListener(
        'hidden.bs.modal',
        () => {
            contextoCriacaoRapida.versaoGenero += 1;

            if (!regressarAoModalArtista) {
                return;
            }

            regressarAoModalArtista =
                false;

            contextoCriacaoRapida
                .generoParaArtista =
                false;

            Modal
                .getOrCreateInstance(
                    modalArtista,
                )
                .show();
        },
        { signal: sinalEventos },
    );
}

/**
 * Executa a inicializacao dos componentes de um formulario validado.
 *
 * @param {HTMLFormElement} formulario Formulario principal.
 * @param {{enderecos: Readonly<Record<string, string>>}} configuracao
 *     Configuracao validada.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function executarInicializacaoFormularioMetalThursday(
    formulario,
    configuracao,
) {
    const gestorEdicao = new GestorEdicaoMetalThursday({
        campoData: obterElementoObrigatorio(
            'data-metal-thursday',
            HTMLInputElement,
            'o campo da data da MetalThursday',
        ),

        campoEdicao: obterElementoObrigatorio(
            'edicao-metal-thursday',
            HTMLInputElement,
            'o campo informativo da edição',
        ),

        elementoEstado: obterElementoObrigatorio(
            'estado-edicao-metal-thursday',
            HTMLElement,
            'o elemento de estado da edição',
        ),

        contentorDados: obterElementoObrigatorio(
            'dados-edicoes-metal-thursday',
            HTMLElement,
            'o contentor dos dados das edições',
        ),
    });

    const contentorSeccoes = obterElementoObrigatorio(
        'contentor-seccoes',
        HTMLElement,
        'o contentor das secções',
    );

    const elementoErroSeccoes = obterElementoObrigatorio(
        'erro-seccoes',
        HTMLElement,
        'o elemento de erro das secções',
    );

    const artistasCriados = new Map();

    const contextoCriacaoRapida = {
        selecaoArtistaDestino: null,
        generoParaArtista: false,
        reabrirArtistaAposFecho: false,
        versaoArtista: 0,
        versaoGenero: 0,
    };

    /*
     * Ambos os inicializadores fazem um único passe global no respetivo
     * construtor. As secções já existentes não devem voltar a ser pesquisadas
     * individualmente por estes componentes.
     */
    const inicializadorTomSelect =
        new InicializadorTomSelect();

    const inicializadorTooltips =
        new InicializadorTooltips();

    const campoProximoNomeado =
        formulario.querySelector(
            '[name="proximo_nomeado_id"]',
        );

    const possuiSelecaoProximoNomeado =
        campoProximoNomeado
        instanceof HTMLSelectElement;

    new GestorImportacaoLancamentoDiscogs(
        formulario,
        {
            urlImportacao:
                configuracao
                    .enderecos
                    .importarLancamento,
        },
    );

    contentorSeccoes
        .querySelectorAll(
            '.item-seccao',
        )
        .forEach(
            (seccao) => {
                if (
                    seccao
                    instanceof HTMLElement
                ) {
                    new GestorLigacoesSecao(
                        seccao,
                    );
                }
            },
        );

    const integracaoMencoes = new IntegracaoMencoesSeccoes(formulario);
    const gestorIdentidadeMusical = new GestorIdentidadeMusical(formulario);

    new GestorSeccoes(
        '#contentor-seccoes',
        '#botao-adicionar-seccao',
        '#modelo-item-seccao',
        (novaSeccao) => {
            inicializarNovaSeccao(
                novaSeccao,
                inicializadorTomSelect,
                inicializadorTooltips,
                artistasCriados,
            );

            integracaoMencoes.inicializar(novaSeccao);
            gestorIdentidadeMusical.inicializar(novaSeccao);

            atualizarErroSeccoes(
                elementoErroSeccoes,
                '',
            );
        },
    );

    if (possuiSelecaoProximoNomeado) {
        new SeletorNomeados({
            seletorBotaoAleatorio:
                '#botao-selecionar-nomeado-aleatorio',

            seletorBotaoMaisAntigo:
                '#botao-selecionar-nomeado-mais-antigo',

            instanciaTomSelect:
                inicializadorTomSelect
                    .obterInstancia(
                        'proximo-nomeado-metal-thursday',
                    ),

            urlNomeadoMaisAntigo:
                configuracao
                    .enderecos
                    .obterUtilizadorHaMaisTempoSemNomeacao,

            campoAutor: formulario.querySelector(
                '[name="autor_id"]',
            ),

            obterValorExcluido: () => {
                const campoAutor =
                    formulario.querySelector(
                        '[name="autor_id"]',
                    );

                if (
                    campoAutor instanceof HTMLInputElement
                    || campoAutor instanceof HTMLSelectElement
                ) {
                    return campoAutor.value;
                }

                return null;
            },
        });
    }

    const maximoNomeMetalThursday = obterComprimentoMaximo(
        'nome-metal-thursday',
        255,
    );

    const validadorFormulario =
        new ValidadorFormulario(
            formulario,
            {
                regras: {
                    data: [
                        'obrigatorio',
                        'data',

                        ({ valor }) =>
                            gestorEdicao.validarData(
                                valor,
                            ),
                    ],

                    nome: [
                        `maximo:${maximoNomeMetalThursday}`,
                    ],

                    autor_id: [
                        'obrigatorio',
                        'inteiro',
                    ],

                    ...(possuiSelecaoProximoNomeado
                        ? {
                            proximo_nomeado_id: [
                                'obrigatorio',
                                'inteiro',
                                'diferente:autor_id',
                            ],
                        }
                        : {}),
                },

                mensagens: {
                    data: {
                        obrigatorio:
                            'Por favor, seleciona a data.',

                        data:
                            'A data deve ser válida.',
                    },

                    nome: {
                        maximo:
                            `O nome não pode ter mais de ${maximoNomeMetalThursday} caracteres.`,
                    },

                    autor_id: {
                        obrigatorio:
                            'Por favor, seleciona o autor.',

                        inteiro:
                            'O autor selecionado não é válido.',
                    },

                    ...(possuiSelecaoProximoNomeado
                        ? {
                            proximo_nomeado_id: {
                                obrigatorio:
                                    'Por favor, seleciona o próximo nomeado.',

                                inteiro:
                                    'O próximo nomeado selecionado não é válido.',

                                diferente:
                                    'O próximo nomeado deve ser diferente do autor.',
                            },
                        }
                        : {}),
                },

                validadorPersonalizado: (
                    validador,
                ) => validarSeccoes(
                    validador,
                    contentorSeccoes,
                    elementoErroSeccoes,
                ),
            },
        );

    configurarValidacaoTempoRealSeccoes(
        formulario,
        validadorFormulario,
    );

    const controladorEventos =
        new AbortController();

    try {
        [
            'modal-criar-artista',
            'modal-criar-genero',
        ].forEach((identificador) => {
            const modal =
                document.getElementById(identificador);

            if (!(modal instanceof HTMLElement)) {
                return;
            }

            controladoresEventosModais
                .get(modal)?.abort();

            controladoresEventosModais.set(
                modal,
                controladorEventos,
            );
        });

        configurarDestinoCriacaoArtista(
            contextoCriacaoRapida,
            controladorEventos.signal,
        );

        configurarRetornoCriacaoGeneroParaArtista(
            contextoCriacaoRapida,
            controladorEventos.signal,
        );

        configurarConfirmacaoNomeRepetidoArtista(
            contextoCriacaoRapida,
            controladorEventos.signal,
        );

        new GestorFormulariosModais(
            criarConfiguracoesModais(
                inicializadorTomSelect,
                configuracao.enderecos,
                artistasCriados,
                gestorEdicao,
                contextoCriacaoRapida,
            ),
        );
    } catch (erro) {
        // Desativar todos os listeners da tentativa
        // que nao conseguiu concluir a inicializacao.
        controladorEventos.abort();

        // Retirar apenas as referencias pertencentes
        // ao controlador que acabou de falhar.
        for (const identificador of [
            'modal-criar-artista',
            'modal-criar-genero',
        ]) {
            const modal =
                document.getElementById(
                    identificador,
                );

            if (
                !(modal instanceof HTMLElement)
                || controladoresEventosModais.get(modal)
                    !== controladorEventos
            ) {
                continue;
            }

            controladoresEventosModais.delete(modal);

            if (identificador === 'modal-criar-artista') {
                preparadoresAberturaGenero.delete(modal);
            } else {
                estadosRetornoGeneroArtista.delete(modal);
            }
        }

        // Manter a excecao original e a politica
        // existente de inicializacao incompleta.
        throw erro;
    }

    // O estado inicial só é capturado depois de os componentes dinâmicos
    // terminarem a sua inicialização e normalização de campos.
    new GestorAlteracoesMetalThursday(formulario);
    new GestorResumoValidacaoMetalThursday(formulario);
}

/**
 * Inicializa um formulario de criacao ou edicao de MetalThursday.
 *
 * @param {string} identificadorFormulario Identificador HTML do formulario
 *     principal.
 *
 * @returns {void}
 *
 * @since 2.0.0
 */
function inicializarFormularioMetalThursday(
    identificadorFormulario,
) {
    const formulario = obterFormulario(
        identificadorFormulario,
    );

    const estado = estadosInicializacao.get(
        formulario,
    );

    if (
        estado === 'em_curso'
        || estado === 'concluida'
    ) {
        return;
    }

    if (estado === 'falhada') {
        throw new Error(
            'A inicialização anterior do formulário falhou e ficou incompleta. É necessário substituir o formulário antes de tentar novamente.',
        );
    }

    const configuracao = obterConfiguracaoFormulario();

    estadosInicializacao.set(
        formulario,
        'em_curso',
    );

    try {
        executarInicializacaoFormularioMetalThursday(
            formulario,
            configuracao,
        );

        estadosInicializacao.set(
            formulario,
            'concluida',
        );
    } catch (erro) {
        estadosInicializacao.set(
            formulario,
            'falhada',
        );

        throw erro;
    }
}

export { configurarValidacaoTempoRealSeccoes };
export default inicializarFormularioMetalThursday;

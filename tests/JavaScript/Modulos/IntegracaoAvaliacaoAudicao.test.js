import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import Modal from 'bootstrap/js/dist/modal';
import axios from '../../../resources/js/modulos/ClienteHttp.js';
import GestorAlertas from '../../../resources/js/modulos/GestorAlertas.js';
import GestorModalAvaliacao from '../../../resources/js/modulos/GestorModalAvaliacao.js';
import GestorOuvirMaisTarde from '../../../resources/js/modulos/GestorOuvirMaisTarde.js';
import GestorInteracoes from '../../../resources/js/modulos/GestorInteracoes.js';
import iniciarAtualizacaoListagemAudicoes
    from '../../../resources/js/modulos/AtualizacaoListagemAudicoes.js';
import {
    existemOperacoesAudicaoPendentes,
} from '../../../resources/js/modulos/CoordenadorOperacoesAudicao.js';

function criarGuardado(origem, tipo, identificador) {
    const tipoOrigem = tipo === 'metal_thursday'
        ? 'metal-thursday'
        : 'seccao-metal-thursday';

    return `
        <button id="guardado-${origem}"
            type="button"
            class="btn btn-primary"
            data-botao-ouvir-mais-tarde
            data-tipo-origem="${tipoOrigem}"
            data-identificador-origem="${origem}"
            data-tipo-conteudo="${tipo}"
            data-identificador-conteudo="${identificador}"
            data-estado-ouvir-mais-tarde="true"
            data-endereco-ouvir-mais-tarde="/ouvir-mais-tarde/${tipoOrigem}/${origem}"
            aria-pressed="true"
            disabled>
            <i data-icone-ouvir-mais-tarde
                class="bi bi-bookmark-fill"></i>
            <span data-texto-ouvir-mais-tarde>Guardado para ouvir mais tarde</span>
        </button>
    `;
}

function criarInteracoes(tipo, identificador, musical = false) {
    return `
        <div data-contentor-interacoes>
            <button id="avaliar-${identificador}"
                type="button"
                data-tipo-avaliavel="${tipo}"
                data-identificador-avaliavel="${identificador}"
                data-nome-avaliavel="Conteúdo ${identificador}"
                data-endereco-avaliacao="/avaliacoes/${tipo}/${identificador}"
                data-pontuacao-utilizador="0"
                data-texto-sem-avaliacao="Avaliar">
                <span data-texto-avaliacao>Avaliar</span>
            </button>
            <button type="button"
                class="apresentacao-avaliacoes">
                <span class="media-avaliacoes">0,0</span>
                <span class="quantidade-avaliacoes">0</span>
            </button>
            <button id="audicao-${identificador}"
                type="button"
                data-tipo-interacao="alternar-audicao"
                data-tipo-audivel="${tipo}"
                data-identificador-audivel="${identificador}"
                data-estado-audicao="false"
                data-endereco="/audicoes/${tipo}/${identificador}"
                ${musical ? 'data-conta-progresso-audicao' : ''}>
                <span data-texto-interacao>Marcar como ouvido</span>
            </button>
            <span class="apresentacao-audicoes">
                <span class="quantidade-audicoes">0</span>
            </span>
        </div>
    `;
}

function criarEstrutura() {
    return `
        <main id="interacoes">
            <article id="metal-thursday-42"
                class="cartao-metal-thursday"
                data-identificador-metal-thursday="42">
                ${criarInteracoes('metal-thursday', 42)}
                ${criarGuardado(42, 'metal_thursday', 42)}

                <div data-progresso-audicao>
                    <span data-progresso-audicao-texto>
                        0 de 2 secções ouvidas
                    </span>
                    <span data-progresso-audicao-percentagem>0%</span>
                    <progress data-progresso-audicao-barra
                        max="100" value="0"></progress>
                </div>

                ${criarInteracoes('seccao-metal-thursday', 15, true)}
                ${criarGuardado(15, 'musica', 50)}

                ${criarInteracoes('seccao-metal-thursday', 16, true)}
                ${criarGuardado(16, 'lancamento', 60)}

                <div id="seccao-texto-17">
                    <p>Conteúdo exclusivamente textual.</p>
                </div>
            </article>
            <article id="metal-thursday-43"
                class="cartao-metal-thursday"
                data-identificador-metal-thursday="43">
                ${criarInteracoes('metal-thursday', 43)}
                ${criarGuardado(25, 'musica', 50)}
                ${criarGuardado(26, 'musica', 99)}
            </article>
        </main>

        <div id="modal-avaliacao" class="modal">
            <form id="formulario-avaliacao"
                data-formulario-avaliacao>
                <span data-nome-avaliavel></span>

                <div data-estrelas-avaliacao>
                    ${Array.from({length: 10}, (_, indice) => `
                        <button type="button"
                            class="bi bi-star"
                            data-valor="${indice + 1}"
                            aria-label="${indice + 1} de 10">
                        </button>
                    `).join('')}
                </div>

                <input type="hidden" name="pontuacao" value="0">
                <p data-feedback-avaliacao></p>
                <p id="erro-pontuacao-avaliacao"></p>

                <button type="submit">Guardar</button>
                <button type="button"
                    data-limpar-avaliacao hidden>Limpar</button>
            </form>
        </div>
    `;
}

function estadoAudicao(tipo, identificador, ouvido) {
    return {
        tipo_audivel: tipo,
        identificador_audivel: identificador,
        marcado_como_ouvido: ouvido,
        numero_audicoes: ouvido ? 1 : 0,
        conteudo_indicador_html: ouvido ? 'Ana' : 'Sem audições.',
    };
}

function removido(tipo, identificador) {
    return {
        tipo_conteudo: tipo,
        identificador_conteudo: identificador,
        guardado_para_ouvir_mais_tarde: false,
    };
}

function resposta(
    alvo,
    estados,
    guardados = [],
    adicionada = true,
    alterada = true,
    mensagem = 'Avaliação guardada e conteúdo marcado como ouvido.',
) {
    const dados = {
        pontuacao_utilizador: 8.5,
        media_avaliacoes: 8,
        numero_avaliacoes: 2,
        conteudo_indicador_html: 'Ana: 8,5<br>Bruno: 7,5',
        avaliacao_alterada: alterada,
        mensagem,
        audicao: null,
    };

    if (estados !== null) {
        const audicoes = [
            estadoAudicao('metal-thursday', 42, estados[0]),
            estadoAudicao('seccao-metal-thursday', 15, estados[1]),
            estadoAudicao('seccao-metal-thursday', 16, estados[2]),
        ];

        dados.audicao = {
            ...audicoes.find(
                (estado) => estado.identificador_audivel === alvo,
            ),
            audicao_adicionada: adicionada,
            audicoes_sincronizadas: audicoes,
            guardados_sincronizados: guardados,
            estado_audicao_publicacao: estados[0] ? 'ouvidas' : 'parcial',
        };
    }

    return {data: dados};
}

function obterAvaliacao(identificador) {
    return document.getElementById(`avaliar-${identificador}`);
}

function obterAudicao(identificador) {
    return document.getElementById(`audicao-${identificador}`);
}

function verificarAudicao(identificador, ouvido) {
    const botao = obterAudicao(identificador);

    expect(botao.dataset.estadoAudicao).toBe(String(ouvido));

    if (ouvido) {
        const indicador = botao.closest('[data-contentor-interacoes]')
            .querySelector('.apresentacao-audicoes');

        expect(indicador.querySelector('.quantidade-audicoes').textContent)
            .toBe('1');
        expect(indicador.getAttribute('data-bs-title')).toBe('Ana');
    }
}

function verificarGuardado(origem, guardado) {
    const botao = document.getElementById(`guardado-${origem}`);

    expect(botao.dataset.estadoOuvirMaisTarde).toBe(String(guardado));
    expect(botao.getAttribute('aria-pressed')).toBe(String(guardado));
    expect(botao.classList.contains('btn-primary')).toBe(true);
    expect(botao.classList.contains('btn-secondary')).toBe(false);
    expect(botao.querySelector('[data-texto-ouvir-mais-tarde]').textContent.trim())
        .toBe(guardado ? 'Guardado para ouvir mais tarde' : 'Ouvir mais tarde');
    expect(botao.disabled).toBe(false);
}

function verificarProgresso(ouvidas) {
    const percentagem = ouvidas * 50;

    expect(document.querySelector('[data-progresso-audicao-texto]').textContent)
        .toBe(`${ouvidas} de 2 secções ouvidas`);

    expect(document.querySelector('[data-progresso-audicao-percentagem]').textContent)
        .toBe(`${percentagem}%`);

    expect(document.querySelector('[data-progresso-audicao-barra]').value)
        .toBe(percentagem);
}

describe('Avaliação e audição — integração visual', () => {
    let gestor;
    let gestorGuardados;
    let pedido;
    let sucesso;
    let eventosAudicao;
    let eventosGuardados;
    let eventosAvaliacao;

    beforeEach(() => {
        document.body.innerHTML = criarEstrutura();

        gestor = new GestorModalAvaliacao();
        gestorGuardados = new GestorOuvirMaisTarde(
            document.getElementById('interacoes'),
        );

        pedido = vi.spyOn(axios, 'post');
        sucesso = vi.spyOn(GestorAlertas, 'mostrarSucesso')
            .mockResolvedValue(undefined);

        vi.spyOn(GestorAlertas, 'mostrarErro')
            .mockResolvedValue(undefined);

        vi.spyOn(GestorAlertas, 'mostrarAviso')
            .mockResolvedValue(undefined);

        vi.spyOn(Modal, 'getOrCreateInstance')
            .mockReturnValue({hide: vi.fn()});

        vi.spyOn(gestor, 'atualizarTooltip')
            .mockImplementation((elemento, conteudo) => {
                elemento.setAttribute('data-bs-title', conteudo);
            });

        eventosAudicao = vi.fn();
        eventosGuardados = vi.fn();
        eventosAvaliacao = vi.fn();

        document.addEventListener(
            'metalthursday:audicao-atualizada',
            eventosAudicao,
        );
        document.addEventListener(
            'metalthursday:guardados-atualizados',
            eventosGuardados,
        );
        document.addEventListener(
            'formulario-ajax:sucesso',
            eventosAvaliacao,
        );
    });

    afterEach(() => {
        gestorGuardados?.destruir();

        document.removeEventListener(
            'metalthursday:audicao-atualizada',
            eventosAudicao,
        );
        document.removeEventListener(
            'metalthursday:guardados-atualizados',
            eventosGuardados,
        );
        document.removeEventListener(
            'formulario-ajax:sucesso',
            eventosAvaliacao,
        );

        vi.restoreAllMocks();
        document.body.replaceChildren();
    });

    async function avaliar(identificador, dados) {
        gestor.configurarModal({
            relatedTarget: obterAvaliacao(identificador),
        });

        gestor.selecionarPontuacao(8.5);

        pedido.mockResolvedValueOnce(dados);

        await gestor.submeterFormulario({
            preventDefault() {},
        });
    }

    it('sincroniza avaliação global, audições, progresso e guardados', async () => {
        await avaliar(42, resposta(42, [true, true, true], [
            removido('metal_thursday', 42),
            removido('musica', 50),
            removido('lancamento', 60),
        ]));

        expect(pedido).toHaveBeenCalledTimes(1);

        expect(obterAvaliacao(42).dataset.pontuacaoUtilizador).toBe('8.5');
        expect(obterAvaliacao(15).dataset.pontuacaoUtilizador).toBe('0');
        expect(obterAvaliacao(16).dataset.pontuacaoUtilizador).toBe('0');

        const resumo = obterAvaliacao(42)
            .closest('[data-contentor-interacoes]')
            .querySelector('.apresentacao-avaliacoes');

        expect(resumo.querySelector('.media-avaliacoes').textContent)
            .toBe('8,0');
        expect(resumo.querySelector('.quantidade-avaliacoes').textContent)
            .toBe('2');
        expect(resumo.getAttribute('data-bs-title'))
            .toBe('Ana: 8,5<br>Bruno: 7,5');

        for (const identificador of [42, 15, 16]) {
            verificarAudicao(identificador, true);
        }

        expect(obterAvaliacao(17)).toBeNull();
        expect(obterAudicao(17)).toBeNull();
        verificarAudicao(43, false);
        verificarProgresso(2);

        for (const origem of [42, 15, 16, 25]) {
            verificarGuardado(origem, false);
        }

        verificarGuardado(26, true);

        expect(eventosAudicao).toHaveBeenCalledTimes(1);
        expect(eventosAudicao.mock.calls[0][0].detail.estadoPublicacao)
            .toBe('ouvidas');

        expect(eventosGuardados).toHaveBeenCalledTimes(1);
        expect(eventosAvaliacao).toHaveBeenCalledTimes(1);

        expect(sucesso).toHaveBeenCalledWith(
            'Avaliação guardada e conteúdo marcado como ouvido.',
        );
    });

    it('marca apenas a secção musical avaliada', async () => {
        await avaliar(15, resposta(15, [false, true, false], [
            removido('musica', 50),
        ]));

        verificarAudicao(42, false);
        verificarAudicao(15, true);
        verificarAudicao(16, false);
        verificarProgresso(1);

        verificarGuardado(15, false);
        verificarGuardado(25, false);
        verificarGuardado(42, true);
        verificarGuardado(16, true);

        expect(eventosAudicao.mock.calls[0][0].detail.estadoPublicacao)
            .toBe('parcial');

        expect(obterAvaliacao(42).dataset.pontuacaoUtilizador).toBe('0');
        expect(pedido).toHaveBeenCalledTimes(1);
    });

    it('conclui a audição global ao avaliar a última secção', async () => {
        await avaliar(15, resposta(15, [false, true, false]));

        await avaliar(16, resposta(16, [true, true, true], [
            removido('metal_thursday', 42),
            removido('lancamento', 60),
        ]));

        verificarAudicao(42, true);
        verificarProgresso(2);

        verificarGuardado(42, false);
        verificarGuardado(16, false);

        expect(obterAvaliacao(42).dataset.pontuacaoUtilizador).toBe('0');
        expect(eventosAudicao).toHaveBeenCalledTimes(2);
        expect(pedido).toHaveBeenCalledTimes(2);
    });

    it('avalia globalmente uma publicação exclusivamente textual', async () => {
        for (const identificador of [15, 16]) {
            obterAudicao(identificador)
                .closest('[data-contentor-interacoes]')
                .remove();

            document.getElementById(`guardado-${identificador}`)
                .remove();
        }

        document.querySelector('[data-progresso-audicao]').remove();

        const dados = resposta(42, [true, true, true], [
            removido('metal_thursday', 42),
        ]);

        dados.data.audicao.audicoes_sincronizadas =
            dados.data.audicao.audicoes_sincronizadas.filter(
                (estado) => estado.tipo_audivel === 'metal-thursday',
            );

        await avaliar(42, dados);

        expect(obterAvaliacao(42).dataset.pontuacaoUtilizador)
            .toBe('8.5');

        verificarAudicao(42, true);
        verificarAudicao(43, false);

        expect(obterAvaliacao(17)).toBeNull();
        expect(obterAudicao(17)).toBeNull();

        expect(document.getElementById('seccao-texto-17').textContent)
            .toContain('Conteúdo exclusivamente textual.');

        expect(document.querySelector('[data-progresso-audicao]'))
            .toBeNull();

        verificarGuardado(42, false);
        verificarGuardado(25, true);
        verificarGuardado(26, true);

        expect(eventosAudicao).toHaveBeenCalledTimes(1);

        expect(eventosAudicao.mock.calls[0][0].detail.estadoPublicacao)
            .toBe('ouvidas');

        expect(eventosGuardados).toHaveBeenCalledTimes(1);
        expect(eventosAvaliacao).toHaveBeenCalledTimes(1);
        expect(pedido).toHaveBeenCalledTimes(1);

        expect(sucesso).toHaveBeenCalledWith(
            'Avaliação guardada e conteúdo marcado como ouvido.',
        );
    });

    it('preserva guardados quando o conteúdo já estava ouvido', async () => {
        await avaliar(42, resposta(42, [true, true, true]));

        eventosGuardados.mockClear();

        await avaliar(42, resposta(
            42,
            [true, true, true],
            [],
            false,
            false,
            'Avaliação guardada com sucesso.',
        ));

        verificarProgresso(2);

        for (const origem of [42, 15, 16, 25, 26]) {
            verificarGuardado(origem, true);
        }

        expect(eventosGuardados).not.toHaveBeenCalled();
        expect(pedido).toHaveBeenCalledTimes(2);
    });

    it('elimina a avaliação sem desmarcar audições', async () => {
        await avaliar(42, resposta(42, [true, true, true]));

        eventosAudicao.mockClear();
        eventosGuardados.mockClear();

        vi.spyOn(GestorAlertas, 'confirmar').mockResolvedValue(true);

        const eliminar = vi.spyOn(axios, 'delete').mockResolvedValue({
            data: {
                pontuacao_utilizador: 0,
                media_avaliacoes: 7.5,
                numero_avaliacoes: 1,
                conteudo_indicador_html: 'Bruno: 7,5',
                mensagem: 'Avaliação limpa com sucesso.',
            },
        });

        await gestor.limparAvaliacao();

        expect(eliminar).toHaveBeenCalledTimes(1);
        expect(obterAvaliacao(42).dataset.pontuacaoUtilizador).toBe('0');

        for (const identificador of [42, 15, 16]) {
            verificarAudicao(identificador, true);
        }

        verificarProgresso(2);
        verificarGuardado(42, true);

        expect(eventosAudicao).not.toHaveBeenCalled();
        expect(eventosGuardados).not.toHaveBeenCalled();
    });

    it.each([
        ['pontuação nula', (dados) => {
            dados.pontuacao_utilizador = null;
        }],
        ['pontuação booleana', (dados) => {
            dados.pontuacao_utilizador = false;
        }],
        ['pontuação textual', (dados) => {
            dados.pontuacao_utilizador = '0';
        }],
        ['pontuação vazia', (dados) => {
            dados.pontuacao_utilizador = '';
        }],
        ['média positiva sem avaliações', (dados) => {
            dados.numero_avaliacoes = 0;
        }],
        ['média nula com avaliações', (dados) => {
            dados.media_avaliacoes = 0;
        }],
        ['indicador em falta', (dados) => {
            delete dados.conteudo_indicador_html;
        }],
        ['mensagem em falta', (dados) => {
            delete dados.mensagem;
        }],
    ])('rejeita uma eliminação com %s', async (_nome, alterar) => {
        await avaliar(42, resposta(42, [true, true, true]));

        eventosAudicao.mockClear();
        eventosGuardados.mockClear();
        eventosAvaliacao.mockClear();
        sucesso.mockClear();

        vi.spyOn(GestorAlertas, 'confirmar').mockResolvedValue(true);

        const dados = {
            pontuacao_utilizador: 0,
            media_avaliacoes: 7.5,
            numero_avaliacoes: 1,
            conteudo_indicador_html: 'Bruno: 7,5',
            mensagem: 'Avaliação limpa com sucesso.',
        };

        alterar(dados);

        const eliminar = vi.spyOn(axios, 'delete').mockResolvedValue({
            data: dados,
        });

        await gestor.limparAvaliacao();

        const cartao = document.getElementById('metal-thursday-42');
        const botao = obterAvaliacao(42);

        expect(botao.dataset.pontuacaoUtilizador).toBe('8.5');

        const resumo = botao.closest('[data-contentor-interacoes]')
            .querySelector('.apresentacao-avaliacoes');

        expect(resumo.querySelector('.media-avaliacoes').textContent)
            .toBe('8,0');

        expect(resumo.querySelector('.quantidade-avaliacoes').textContent)
            .toBe('2');

        expect(resumo.getAttribute('data-bs-title'))
            .toBe('Ana: 8,5<br>Bruno: 7,5');

        expect(cartao.dataset.estadoAvaliacaoIncerto).toBe('true');

        expect(cartao.querySelectorAll('[data-aviso-avaliacao-incerta]'))
            .toHaveLength(1);

        for (const identificador of [42, 15, 16]) {
            verificarAudicao(identificador, true);
        }

        verificarProgresso(2);

        for (const origem of [42, 15, 16, 25, 26]) {
            verificarGuardado(origem, true);
        }

        expect(eventosAudicao).not.toHaveBeenCalled();
        expect(eventosGuardados).not.toHaveBeenCalled();
        expect(eventosAvaliacao).not.toHaveBeenCalled();
        expect(sucesso).not.toHaveBeenCalled();
        expect(GestorAlertas.mostrarErro).toHaveBeenCalledTimes(1);

        expect(existemOperacoesAudicaoPendentes()).toBe(false);
        expect(gestor.emSubmissao).toBe(false);

        await gestor.limparAvaliacao();

        expect(eliminar).toHaveBeenCalledTimes(1);
    });

    function verificarAusenciaDeAtualizacoes() {
        expect(obterAvaliacao(42).dataset.pontuacaoUtilizador).toBe('0');

        const resumo = obterAvaliacao(42)
            .closest('[data-contentor-interacoes]')
            .querySelector('.apresentacao-avaliacoes');

        expect(resumo.querySelector('.media-avaliacoes').textContent)
            .toBe('0,0');
        expect(resumo.querySelector('.quantidade-avaliacoes').textContent)
            .toBe('0');

        for (const identificador of [42, 15, 16, 43]) {
            verificarAudicao(identificador, false);
        }

        expect(document.querySelector('[data-progresso-audicao-barra]').value)
            .toBe(0);

        expect(eventosAudicao).not.toHaveBeenCalled();
        expect(eventosGuardados).not.toHaveBeenCalled();
        expect(eventosAvaliacao).not.toHaveBeenCalled();
        expect(sucesso).not.toHaveBeenCalled();
        expect(gestor.emSubmissao).toBe(false);
    }

    function verificarGuardadosIncertos() {
        for (const origem of [42, 15, 16, 25, 26]) {
            const botao = document.getElementById(`guardado-${origem}`);

            expect(botao.dataset.estadoOuvirMaisTarde).toBe('desconhecido');
            expect(botao.disabled).toBe(true);
            expect(botao.hasAttribute('aria-pressed')).toBe(false);
        }
    }

    function verificarPublicacaoIncerta() {
        const cartao = document.getElementById('metal-thursday-42');

        expect(cartao.dataset.estadoAvaliacaoIncerto).toBe('true');
        expect(cartao.querySelectorAll('[data-aviso-avaliacao-incerta]'))
            .toHaveLength(1);

        expect(document.getElementById('metal-thursday-43')
            .dataset.estadoAvaliacaoIncerto).toBeUndefined();

        expect(gestor.elementoErro.textContent).toContain(
            'Atualiza a página',
        );
    }

    it.each([
        ['pontuação inválida', (dados) => {
            dados.pontuacao_utilizador = null;
        }],
        ['média inválida', (dados) => {
            dados.media_avaliacoes = 11;
        }],
        ['quantidade inválida', (dados) => {
            dados.numero_avaliacoes = 0;
        }],
        ['contrato antigo sem sincronização', (dados) => {
            delete dados.audicao;
            delete dados.avaliacao_alterada;
        }],
        ['audição em falta', (dados) => {
            delete dados.audicao;
        }],
        ['audição global nula', (dados) => {
            dados.audicao = null;
        }],
        ['identidade incorreta', (dados) => {
            dados.audicao.identificador_audivel = 999;
        }],
        ['audições incompletas', (dados) => {
            dados.audicao.audicoes_sincronizadas.pop();
        }],
        ['audições duplicadas', (dados) => {
            dados.audicao.audicoes_sincronizadas.push(
                dados.audicao.audicoes_sincronizadas[1],
            );
        }],
        ['progresso inconsistente', (dados) => {
            dados.audicao.estado_audicao_publicacao = 'parcial';
        }],
        ['guardado inválido', (dados) => {
            dados.audicao.guardados_sincronizados.push(
                removido('desconhecido', 99),
            );
        }],
        ['guardados duplicados', (dados) => {
            dados.audicao.guardados_sincronizados.push(
                dados.audicao.guardados_sincronizados[0],
            );
        }],
        ['remoção sem nova audição', (dados) => {
            dados.audicao.audicao_adicionada = false;
        }],
    ])('rejeita integralmente uma resposta com %s', async (_nome, alterar) => {
        const dados = resposta(42, [true, true, true], [
            removido('metal_thursday', 42),
            removido('musica', 50),
        ]);

        alterar(dados.data);

        await avaliar(42, dados);

        verificarAusenciaDeAtualizacoes();
        verificarPublicacaoIncerta();
        verificarGuardadosIncertos();

        expect(pedido).toHaveBeenCalledTimes(1);

        // Uma resposta inválida não permite repetir a operação
        // sem confirmar primeiro o estado persistido.
        await gestor.submeterFormulario({
            preventDefault() {},
        });

        expect(pedido).toHaveBeenCalledTimes(1);
    });

    function prepararSubmissao(identificador = 42) {
        gestor.configurarModal({
            relatedTarget: obterAvaliacao(identificador),
        });

        gestor.selecionarPontuacao(8.5);
    }

    function erroHttp(status, dados = {}) {
        return new axios.AxiosError(
            `Erro HTTP ${status}.`,
            'ERR_BAD_RESPONSE',
            {},
            {},
            {
                data: dados,
                status,
                statusText: 'Erro HTTP',
                headers: {},
                config: {},
            },
        );
    }

    function erroComunicacao() {
        return new axios.AxiosError(
            'A ligação foi interrompida.',
            'ERR_NETWORK',
            {},
            {readyState: 4},
        );
    }

    it('rejeita uma avaliação musical sem estados de audição', async () => {
        const dados = resposta(15, [false, true, false]);

        dados.data.audicao = null;

        await avaliar(15, dados);

        verificarAusenciaDeAtualizacoes();
        verificarPublicacaoIncerta();
        verificarGuardadosIncertos();

        expect(obterAvaliacao(15).dataset.pontuacaoUtilizador)
            .toBe('0');

        expect(pedido).toHaveBeenCalledTimes(1);
    });

    it('permite corrigir e repetir uma avaliação rejeitada com HTTP 422', async () => {
        prepararSubmissao();

        pedido.mockRejectedValueOnce(erroHttp(422, {
            errors: {
                pontuacao: ['A pontuação selecionada é inválida.'],
            },
        }));

        await gestor.submeterFormulario({
            preventDefault() {},
        });

        verificarAusenciaDeAtualizacoes();

        expect(gestor.elementoErro.textContent).toBe(
            'A pontuação selecionada é inválida.',
        );

        expect(document.getElementById('metal-thursday-42')
            .dataset.estadoAvaliacaoIncerto).toBeUndefined();

        for (const origem of [42, 15, 16, 25, 26]) {
            verificarGuardado(origem, true);
        }

        await avaliar(42, resposta(42, [true, true, true]));

        expect(pedido).toHaveBeenCalledTimes(2);
        expect(obterAvaliacao(42).dataset.pontuacaoUtilizador).toBe('8.5');
        verificarProgresso(2);
        expect(sucesso).toHaveBeenCalledTimes(1);
    });

    it('assinala estados incertos quando a resposta HTTP se perde', async () => {
        prepararSubmissao();

        pedido.mockRejectedValueOnce(erroComunicacao());

        await gestor.submeterFormulario({
            preventDefault() {},
        });

        verificarAusenciaDeAtualizacoes();
        verificarPublicacaoIncerta();
        verificarGuardadosIncertos();

        await gestor.submeterFormulario({
            preventDefault() {},
        });

        expect(pedido).toHaveBeenCalledTimes(1);
    });

    it('assinala estados incertos perante um erro HTTP 500', async () => {
        prepararSubmissao();

        pedido.mockRejectedValueOnce(erroHttp(500));

        await gestor.submeterFormulario({
            preventDefault() {},
        });

        verificarAusenciaDeAtualizacoes();
        verificarPublicacaoIncerta();
        verificarGuardadosIncertos();

        expect(pedido).toHaveBeenCalledTimes(1);
    });

    it('sincroniza guardados de outras publicações após remover o cartão', async () => {
        prepararSubmissao();

        let resolver;

        pedido.mockReturnValueOnce(new Promise((resolve) => {
            resolver = resolve;
        }));

        const cartao = document.getElementById('metal-thursday-42');

        const operacao = gestor.submeterFormulario({
            preventDefault() {},
        });

        expect(pedido).toHaveBeenCalledTimes(1);

        cartao.remove();

        resolver(resposta(42, [true, true, true], [
            removido('metal_thursday', 42),
            removido('musica', 50),
            removido('lancamento', 60),
        ]));

        await operacao;

        expect(cartao.querySelector('#avaliar-42')
            .dataset.pontuacaoUtilizador).toBe('0');

        expect(cartao.querySelector('#audicao-42')
            .dataset.estadoAudicao).toBe('false');

        verificarGuardado(25, false);
        verificarGuardado(26, true);
        verificarAudicao(43, false);

        expect(eventosAudicao).not.toHaveBeenCalled();
        expect(eventosGuardados).toHaveBeenCalledTimes(1);
        expect(eventosAvaliacao).toHaveBeenCalledTimes(1);
        expect(sucesso).not.toHaveBeenCalled();
        expect(gestor.emSubmissao).toBe(false);
    });

    it('assinala guardados incertos após falha num cartão removido', async () => {
        prepararSubmissao();

        let rejeitar;

        pedido.mockReturnValueOnce(new Promise((_resolve, reject) => {
            rejeitar = reject;
        }));

        const operacao = gestor.submeterFormulario({
            preventDefault() {},
        });

        document.getElementById('metal-thursday-42').remove();

        rejeitar(erroComunicacao());

        await operacao;

        for (const origem of [25, 26]) {
            const botao = document.getElementById(`guardado-${origem}`);

            expect(botao.dataset.estadoOuvirMaisTarde)
                .toBe('desconhecido');
            expect(botao.disabled).toBe(true);
        }

        expect(eventosAudicao).not.toHaveBeenCalled();
        expect(eventosGuardados).not.toHaveBeenCalled();
        expect(eventosAvaliacao).not.toHaveBeenCalled();
        expect(sucesso).not.toHaveBeenCalled();
        expect(gestor.emSubmissao).toBe(false);
    });

    function criarPedidoPendente() {
        let resolver;
        let rejeitar;

        const promessa = new Promise((resolve, reject) => {
            resolver = resolve;
            rejeitar = reject;
        });

        return {promessa, resolver, rejeitar};
    }

    function prepararInteracoes() {
        const interacoes = new GestorInteracoes('#interacoes');

        vi.spyOn(interacoes, 'mostrarErroPedido')
            .mockResolvedValue(undefined);

        vi.spyOn(interacoes, 'mostrarMensagemSucesso')
            .mockResolvedValue(undefined);

        vi.spyOn(interacoes, 'atualizarTooltip')
            .mockImplementation((elemento, conteudo) => {
                elemento.setAttribute('data-bs-title', conteudo);
            });

        return interacoes;
    }

    function criarBotaoEliminar() {
        const cartao = document.getElementById('metal-thursday-42');

        cartao.insertAdjacentHTML('beforeend', `
            <button id="eliminar-42"
                type="button"
                data-tipo-interacao="eliminar"
                data-endereco="/metal-thursday/42"
                data-seletor-elemento-removivel="#metal-thursday-42">
                Eliminar MetalThursday
            </button>
        `);

        return document.getElementById('eliminar-42');
    }

    function respostaAudicaoManual() {
        return {
            data: {
                marcado_como_ouvido: true,
                numero_audicoes: 1,
                guardados_sincronizados: [],
            },
        };
    }

    it('bloqueia audições, eliminação e guardados durante uma avaliação', async () => {
        const interacoes = prepararInteracoes();
        const botaoEliminar = criarBotaoEliminar();
        const pendente = criarPedidoPendente();

        const confirmar = vi.spyOn(interacoes, 'confirmarEliminacao')
            .mockResolvedValue(false);

        const eliminar = vi.spyOn(axios, 'delete')
            .mockResolvedValue({data: null});

        prepararSubmissao();

        pedido.mockReturnValueOnce(pendente.promessa)
            .mockResolvedValue(respostaAudicaoManual());

        const operacao = gestor.submeterFormulario({
            preventDefault() {},
        });

        const estavaPendente = existemOperacoesAudicaoPendentes();

        await interacoes.tratarInteracao(
            obterAudicao(15),
            'alternar-audicao',
        );

        await interacoes.tratarInteracao(
            botaoEliminar,
            'eliminar',
        );

        await gestorGuardados.alternar(
            document.getElementById('guardado-26'),
        );

        const pedidosDuranteAvaliacao = pedido.mock.calls.length;

        pendente.resolver(resposta(42, [true, true, true]));

        await operacao;

        expect(estavaPendente).toBe(true);
        expect(pedidosDuranteAvaliacao).toBe(1);
        expect(confirmar).not.toHaveBeenCalled();
        expect(eliminar).not.toHaveBeenCalled();
        expect(existemOperacoesAudicaoPendentes()).toBe(false);

        expect(obterAvaliacao(42).dataset.pontuacaoUtilizador)
            .toBe('8.5');

        verificarProgresso(2);

        await interacoes.tratarInteracao(
            obterAudicao(15),
            'alternar-audicao',
        );

        expect(pedido).toHaveBeenCalledTimes(2);
    });

    it('permite uma audição noutra publicação durante uma avaliação', async () => {
        const interacoes = prepararInteracoes();
        const pendente = criarPedidoPendente();

        prepararSubmissao();

        pedido.mockReturnValueOnce(pendente.promessa)
            .mockResolvedValueOnce(respostaAudicaoManual());

        const operacao = gestor.submeterFormulario({
            preventDefault() {},
        });

        await interacoes.tratarInteracao(
            obterAudicao(43),
            'alternar-audicao',
        );

        const pedidosDuranteAvaliacao = pedido.mock.calls.length;
        const outraOuvida = obterAudicao(43).dataset.estadoAudicao;
        const continuavaPendente = existemOperacoesAudicaoPendentes();

        pendente.resolver(resposta(42, [true, true, true]));

        await operacao;

        expect(pedidosDuranteAvaliacao).toBe(2);
        expect(outraOuvida).toBe('true');
        expect(continuavaPendente).toBe(true);

        verificarProgresso(2);
        expect(existemOperacoesAudicaoPendentes()).toBe(false);
    });

    it('bloqueia uma avaliação durante uma audição da mesma publicação', async () => {
        const interacoes = prepararInteracoes();
        const pendente = criarPedidoPendente();

        pedido.mockReturnValueOnce(pendente.promessa)
            .mockResolvedValue(resposta(42, [true, true, true]));

        const audicao = interacoes.tratarInteracao(
            obterAudicao(15),
            'alternar-audicao',
        );

        prepararSubmissao();

        await gestor.submeterFormulario({
            preventDefault() {},
        });

        const pedidosDuranteAudicao = pedido.mock.calls.length;
        const mensagem = gestor.elementoErro.textContent;

        pendente.resolver(respostaAudicaoManual());

        await audicao;

        expect(pedidosDuranteAudicao).toBe(1);
        expect(mensagem).toContain('Conclui as operações em curso');
        expect(gestor.emSubmissao).toBe(false);
        expect(existemOperacoesAudicaoPendentes()).toBe(false);

        await avaliar(42, resposta(42, [true, true, true]));

        expect(pedido).toHaveBeenCalledTimes(2);
        verificarProgresso(2);
    });

    it('bloqueia uma avaliação durante alterações aos guardados', async () => {
        const pendente = criarPedidoPendente();

        pedido.mockReturnValueOnce(pendente.promessa)
            .mockResolvedValue(resposta(42, [true, true, true]));

        const guardado = gestorGuardados.alternar(
            document.getElementById('guardado-26'),
        );

        prepararSubmissao();

        await gestor.submeterFormulario({
            preventDefault() {},
        });

        const pedidosDuranteGuardado = pedido.mock.calls.length;
        const mensagem = gestor.elementoErro.textContent;

        pendente.resolver({
            data: removido('musica', 99),
        });

        await guardado;

        expect(pedidosDuranteGuardado).toBe(1);
        expect(mensagem).toContain('conteúdos guardados');

        verificarGuardado(26, false);
        expect(existemOperacoesAudicaoPendentes()).toBe(false);

        await avaliar(42, resposta(42, [true, true, true]));

        expect(pedido).toHaveBeenCalledTimes(2);
        verificarProgresso(2);
    });

    it('bloqueia avaliações durante a confirmação de eliminação', async () => {
        const interacoes = prepararInteracoes();
        const botaoEliminar = criarBotaoEliminar();
        const pendente = criarPedidoPendente();

        vi.spyOn(interacoes, 'confirmarEliminacao')
            .mockReturnValue(pendente.promessa);

        const eliminar = vi.spyOn(axios, 'delete')
            .mockResolvedValue({data: null});

        pedido.mockResolvedValue(resposta(42, [true, true, true]));

        const eliminacao = interacoes.tratarInteracao(
            botaoEliminar,
            'eliminar',
        );

        prepararSubmissao();

        await gestor.submeterFormulario({
            preventDefault() {},
        });

        const pedidosDuranteEliminacao = pedido.mock.calls.length;

        pendente.resolver(false);

        await eliminacao;

        expect(pedidosDuranteEliminacao).toBe(0);
        expect(eliminar).not.toHaveBeenCalled();
        expect(existemOperacoesAudicaoPendentes()).toBe(false);

        await avaliar(42, resposta(42, [true, true, true]));

        expect(pedido).toHaveBeenCalledTimes(1);
        verificarProgresso(2);
    });

    it('mantém o bloqueio quando o cartão é substituído durante uma avaliação', async () => {
        const interacoes = prepararInteracoes();
        const pendente = criarPedidoPendente();

        prepararSubmissao();

        pedido.mockReturnValueOnce(pendente.promessa)
            .mockResolvedValue(respostaAudicaoManual());

        const original = document.getElementById('metal-thursday-42');
        const substituto = original.cloneNode(true);

        const operacao = gestor.submeterFormulario({
            preventDefault() {},
        });

        const rascunho = document.createElement('textarea');

        substituto.append(rascunho);
        original.replaceWith(substituto);

        rascunho.value = 'Comentário ainda não submetido.';

        await interacoes.tratarInteracao(
            obterAudicao(15),
            'alternar-audicao',
        );

        const pedidosDuranteAvaliacao = pedido.mock.calls.length;

        pendente.resolver(resposta(42, [true, true, true], [
            removido('musica', 50),
        ]));

        await operacao;

        expect(pedidosDuranteAvaliacao).toBe(1);
        expect(original.isConnected).toBe(false);
        expect(substituto.isConnected).toBe(true);
        expect(existemOperacoesAudicaoPendentes()).toBe(false);

        expect(original.querySelector('#avaliar-42')
            .dataset.pontuacaoUtilizador).toBe('0');

        expect(substituto.dataset.estadoAvaliacaoIncerto).toBe('true');
        expect(substituto.querySelectorAll('[data-aviso-avaliacao-incerta]'))
            .toHaveLength(1);

        expect(obterAvaliacao(42).dataset.pontuacaoUtilizador).toBe('0');
        expect(obterAudicao(42).dataset.estadoAudicao).toBe('false');

        expect(rascunho.isConnected).toBe(true);
        expect(rascunho.value).toBe('Comentário ainda não submetido.');

        verificarGuardado(15, false);
        verificarGuardado(25, false);
        verificarGuardado(26, true);

        expect(eventosAvaliacao).toHaveBeenCalledTimes(1);
        expect(eventosGuardados).toHaveBeenCalledTimes(1);
        expect(eventosAudicao).not.toHaveBeenCalled();

        // O bloqueio temporário foi libertado, mas o cartão
        // desatualizado não pode iniciar novas operações.
        await interacoes.tratarInteracao(
            obterAudicao(15),
            'alternar-audicao',
        );

        prepararSubmissao();

        await gestor.submeterFormulario({
            preventDefault() {},
        });

        expect(pedido).toHaveBeenCalledTimes(1);
        expect(gestor.elementoErro.textContent).toContain(
            'Atualiza a página',
        );

        expect(existemOperacoesAudicaoPendentes()).toBe(false);
    });

    it('protege o cartão substituto quando a avaliação falha', async () => {
        const interacoes = prepararInteracoes();
        const pendente = criarPedidoPendente();

        prepararSubmissao();

        pedido.mockReturnValueOnce(pendente.promessa)
            .mockResolvedValue(respostaAudicaoManual());

        const original = document.getElementById('metal-thursday-42');
        const substituto = original.cloneNode(true);

        const operacao = gestor.submeterFormulario({
            preventDefault() {},
        });

        original.replaceWith(substituto);

        pendente.rejeitar(erroComunicacao());

        await operacao;

        expect(substituto.dataset.estadoAvaliacaoIncerto).toBe('true');
        expect(substituto.querySelectorAll('[data-aviso-avaliacao-incerta]'))
            .toHaveLength(1);

        verificarGuardadosIncertos();

        expect(existemOperacoesAudicaoPendentes()).toBe(false);
        expect(gestor.emSubmissao).toBe(false);
        expect(eventosAvaliacao).not.toHaveBeenCalled();
        expect(eventosAudicao).not.toHaveBeenCalled();
        expect(sucesso).not.toHaveBeenCalled();

        await interacoes.tratarInteracao(
            obterAudicao(15),
            'alternar-audicao',
        );

        prepararSubmissao();

        await gestor.submeterFormulario({
            preventDefault() {},
        });

        expect(pedido).toHaveBeenCalledTimes(1);
    });

    describe('Atualização das listagens após avaliações', () => {
        let navegar;
        let destruirListagem;

        function prepararListagem({
            estado = 'por_ouvir',
            guardados = 'todos',
            conteudos = 'todos',
        } = {}) {
            const listagem = document.getElementById('interacoes');

            listagem.dataset.listagemMetalThursdays = '';
            listagem.dataset.estadoAudicaoAplicado = estado;
            listagem.dataset.vistaAplicada = 'completa';
            listagem.dataset.guardadosAplicado = guardados;
            listagem.dataset.conteudosGuardadosAplicado = conteudos;

            listagem.insertAdjacentHTML('afterbegin', `
                <form id="formulario-filtros-ordenacao">
                    <input name="pesquisa" value="metal">
                    <input name="vista" value="completa">
                    <input name="ordenar_por" value="data">
                    <input name="filtro_estado_audicao" value="${estado}">
                    <input name="filtro_guardados" value="${guardados}">
                    <input name="filtro_conteudos_guardados" value="${conteudos}">
                </form>
                <div>
                    <p id="resumo-resultados-arquivo"></p>
                </div>
            `);

            const parametros = new URLSearchParams({
                vista: 'completa',
                pesquisa: 'metal',
                ordenar_por: 'data',
                filtro_estado_audicao: estado,
                filtro_guardados: guardados,
                filtro_conteudos_guardados: conteudos,
                page: '3',
            });

            window.history.replaceState(
                {},
                '',
                `/?${parametros}#metal-thursday-42`,
            );

            navegar = vi.fn();

            destruirListagem = iniciarAtualizacaoListagemAudicoes({
                navegar,
            });
        }

        function obterAviso() {
            return document.querySelector(
                '[data-aviso-atualizacao-audicoes]',
            );
        }

        function verificarNavegacao(estado = 'por_ouvir') {
            expect(navegar).toHaveBeenCalledTimes(1);

            const destino = new URL(navegar.mock.calls[0][0]);

            expect(destino.searchParams.get('vista')).toBe('completa');
            expect(destino.searchParams.get('pesquisa')).toBe('metal');
            expect(destino.searchParams.get('ordenar_por')).toBe('data');
            expect(destino.searchParams.get('filtro_estado_audicao'))
                .toBe(estado);

            expect(destino.searchParams.has('page')).toBe(false);
            expect(destino.hash).toBe('');
        }

        afterEach(() => {
            destruirListagem?.();
            destruirListagem = undefined;

            window.history.replaceState({}, '', '/');
        });

        it('aguarda o fecho efetivo da modal antes de atualizar a listagem', async () => {
            prepararListagem();

            const modal = document.getElementById('modal-avaliacao');

            modal.classList.add('modal', 'show');
            modal.setAttribute('aria-modal', 'true');

            Modal.getOrCreateInstance.mockReturnValue({
                hide: vi.fn(() => {
                    modal.dispatchEvent(new Event('hide.bs.modal', {
                        bubbles: true,
                        cancelable: true,
                    }));

                    modal.classList.remove('show');
                }),
            });

            await avaliar(42, resposta(42, [true, true, true]));

            expect(existemOperacoesAudicaoPendentes()).toBe(false);
            expect(modal.getAttribute('aria-modal')).toBe('true');
            expect(navegar).not.toHaveBeenCalled();

            modal.removeAttribute('aria-modal');
            modal.setAttribute('aria-hidden', 'true');

            modal.dispatchEvent(new Event('hidden.bs.modal', {
                bubbles: true,
            }));

            await Promise.resolve();

            verificarNavegacao();

            expect(pedido).toHaveBeenCalledTimes(1);
        });

        it.each([
            'comentário por submeter',
            'filtro em inicialização',
            'outra operação pendente',
        ])('protege %s durante o fecho da modal', async (impedimento) => {
            prepararListagem();

            const modal = document.getElementById('modal-avaliacao');

            modal.classList.add('modal', 'show');
            modal.setAttribute('aria-modal', 'true');

            Modal.getOrCreateInstance.mockReturnValue({
                hide: vi.fn(() => {
                    modal.dispatchEvent(new Event('hide.bs.modal', {
                        bubbles: true,
                        cancelable: true,
                    }));

                    modal.classList.remove('show');
                }),
            });

            await avaliar(42, resposta(42, [true, true, true]));

            expect(navegar).not.toHaveBeenCalled();
            expect(existemOperacoesAudicaoPendentes()).toBe(false);

            let libertar = null;
            let campo = null;

            try {
                if (impedimento === 'comentário por submeter') {
                    campo = document.createElement('textarea');

                    document.getElementById('metal-thursday-42')
                        .append(campo);

                    campo.value = 'Comentário por publicar';
                } else if (impedimento === 'filtro em inicialização') {
                    campo = document.createElement('input');
                    campo.name = 'filtro_regressao';
                    campo.value = 'alterado';
                    campo.dataset.inicializacaoFiltroPendente = '';

                    document.getElementById('formulario-filtros-ordenacao')
                        .append(campo);
                } else {
                    const {
                        iniciarOperacaoAudicaoOuEliminacao,
                    } = await import(
                        '../../../resources/js/modulos/CoordenadorOperacoesAudicao.js'
                    );

                    libertar = iniciarOperacaoAudicaoOuEliminacao();

                    expect(libertar).not.toBeNull();
                    expect(existemOperacoesAudicaoPendentes()).toBe(true);
                }

                const outraModal = document.createElement('div');

                document.body.append(outraModal);

                outraModal.dispatchEvent(new Event('hidden.bs.modal', {
                    bubbles: true,
                }));

                outraModal.remove();

                await Promise.resolve();

                expect(navegar).not.toHaveBeenCalled();

                modal.removeAttribute('aria-modal');
                modal.setAttribute('aria-hidden', 'true');

                modal.dispatchEvent(new Event('hidden.bs.modal', {
                    bubbles: true,
                }));

                await Promise.resolve();

                expect(navegar).not.toHaveBeenCalled();
                expect(obterAviso()).not.toBeNull();

                obterAviso().querySelector('button').click();

                expect(navegar).not.toHaveBeenCalled();

                if (campo !== null) {
                    expect(campo.value).toBe(
                        impedimento === 'comentário por submeter'
                            ? 'Comentário por publicar'
                            : 'alterado',
                    );

                    campo.remove();
                }

                libertar?.();
                libertar = null;

                obterAviso().querySelector('button').click();

                verificarNavegacao();

                expect(obterAviso()).toBeNull();

                modal.dispatchEvent(new Event('hidden.bs.modal', {
                    bubbles: true,
                }));

                await Promise.resolve();

                expect(navegar).toHaveBeenCalledTimes(1);
                expect(pedido).toHaveBeenCalledTimes(1);
            } finally {
                libertar?.();
            }
        });

        it('aplica os novos filtros após o fecho efetivo da modal', async () => {
            prepararListagem();

            const modal = document.getElementById('modal-avaliacao');
            const formulario = document.getElementById(
                'formulario-filtros-ordenacao',
            );

            let dadosSubmetidos = null;

            const submeter = vi.spyOn(formulario, 'requestSubmit')
                .mockImplementation(() => {
                    dadosSubmetidos = new FormData(formulario);

                    formulario.dispatchEvent(new Event('submit', {
                        bubbles: true,
                        cancelable: true,
                    }));
                });

            modal.classList.add('modal', 'show');
            modal.setAttribute('aria-modal', 'true');

            Modal.getOrCreateInstance.mockReturnValue({
                hide: vi.fn(() => {
                    modal.dispatchEvent(new Event('hide.bs.modal', {
                        bubbles: true,
                        cancelable: true,
                    }));

                    modal.classList.remove('show');
                }),
            });

            try {
                await avaliar(42, resposta(42, [true, true, true]));

                formulario.querySelector('[name="filtro_estado_audicao"]')
                    .value = 'ouvidas';

                formulario.querySelector('[name="pesquisa"]')
                    .value = 'nova pesquisa';

                expect(submeter).not.toHaveBeenCalled();
                expect(navegar).not.toHaveBeenCalled();

                modal.removeAttribute('aria-modal');
                modal.setAttribute('aria-hidden', 'true');

                modal.dispatchEvent(new Event('hidden.bs.modal', {
                    bubbles: true,
                }));

                await Promise.resolve();

                expect(submeter).toHaveBeenCalledTimes(1);
                expect(navegar).not.toHaveBeenCalled();
                expect(obterAviso()).toBeNull();

                expect(dadosSubmetidos.get('filtro_estado_audicao'))
                    .toBe('ouvidas');

                expect(dadosSubmetidos.get('pesquisa'))
                    .toBe('nova pesquisa');

                expect(dadosSubmetidos.get('vista')).toBe('completa');
                expect(dadosSubmetidos.get('ordenar_por')).toBe('data');
                expect(dadosSubmetidos.has('page')).toBe(false);

                modal.dispatchEvent(new Event('hidden.bs.modal', {
                    bubbles: true,
                }));

                await Promise.resolve();

                expect(submeter).toHaveBeenCalledTimes(1);
                expect(pedido).toHaveBeenCalledTimes(1);
            } finally {
                submeter.mockRestore();
            }
        });

        it('atualiza uma listagem quando a avaliação altera o estado filtrado', async () => {
            prepararListagem();

            await avaliar(42, resposta(42, [true, true, true]));

            verificarNavegacao();

            expect(obterAviso()).toBeNull();
            expect(pedido).toHaveBeenCalledTimes(1);
            expect(existemOperacoesAudicaoPendentes()).toBe(false);
        });

        it('mantém a listagem quando a avaliação não altera o estado filtrado', async () => {
            prepararListagem({estado: 'parcial'});

            obterAudicao(15).dataset.estadoAudicao = 'true';

            await avaliar(15, resposta(
                15,
                [false, true, false],
                [],
                false,
            ));

            expect(navegar).not.toHaveBeenCalled();
            expect(obterAviso()).toBeNull();

            verificarProgresso(1);
        });

        it('protege comentários antes de aplicar os novos filtros', async () => {
            prepararListagem();

            const cartao = document.getElementById('metal-thursday-42');
            const comentario = document.createElement('textarea');

            cartao.append(comentario);

            comentario.value = 'Comentário ainda não publicado.';

            const pesquisa = document.querySelector('[name="pesquisa"]');

            pesquisa.value = 'Pesquisa ainda não aplicada';

            const formulario = pesquisa.form;
            let dadosSubmetidos = null;

            const submeter = vi.spyOn(formulario, 'requestSubmit')
                .mockImplementation(() => {
                    dadosSubmetidos = new FormData(formulario);

                    formulario.dispatchEvent(new Event('submit', {
                        bubbles: true,
                        cancelable: true,
                    }));
                });

            try {
                await avaliar(42, resposta(42, [true, true, true]));

                expect(navegar).not.toHaveBeenCalled();
                expect(submeter).not.toHaveBeenCalled();
                expect(obterAviso()).not.toBeNull();

                const atualizar = obterAviso().querySelector('button');

                atualizar.click();

                expect(navegar).not.toHaveBeenCalled();
                expect(submeter).not.toHaveBeenCalled();

                expect(comentario.value)
                    .toBe('Comentário ainda não publicado.');

                expect(pesquisa.value)
                    .toBe('Pesquisa ainda não aplicada');

                comentario.value = '';

                atualizar.click();

                expect(navegar).not.toHaveBeenCalled();
                expect(submeter).toHaveBeenCalledTimes(1);
                expect(obterAviso()).toBeNull();

                expect(dadosSubmetidos.get('pesquisa'))
                    .toBe('Pesquisa ainda não aplicada');

                expect(dadosSubmetidos.get('filtro_estado_audicao'))
                    .toBe('por_ouvir');

                expect(dadosSubmetidos.has('page')).toBe(false);
            } finally {
                submeter.mockRestore();
            }
        });

        it('protege a modal enquanto está aberta', async () => {
            prepararListagem();

            gestor.modal.classList.add('show');
            gestor.modal.setAttribute('aria-modal', 'true');

            await avaliar(42, resposta(42, [true, true, true]));

            expect(navegar).not.toHaveBeenCalled();
            expect(obterAviso()).not.toBeNull();

            const atualizar = obterAviso().querySelector('button');

            atualizar.click();

            expect(navegar).not.toHaveBeenCalled();

            gestor.modal.classList.remove('show');
            gestor.modal.removeAttribute('aria-modal');

            atualizar.click();

            verificarNavegacao();
        });

        it('atualiza a listagem de conteúdos guardados após avaliar', async () => {
            prepararListagem({
                estado: 'todas',
                conteudos: 'sim',
            });

            await avaliar(15, resposta(15, [false, true, false], [
                removido('musica', 50),
            ]));

            verificarNavegacao('todas');

            const destino = new URL(navegar.mock.calls[0][0]);

            expect(destino.searchParams.get('filtro_conteudos_guardados'))
                .toBe('sim');

            verificarGuardado(15, false);
            verificarGuardado(25, false);
        });

        it('atualiza apenas uma vez perante alterações de audições e guardados', async () => {
            prepararListagem({
                estado: 'por_ouvir',
                guardados: 'sim',
                conteudos: 'sim',
            });

            await avaliar(42, resposta(42, [true, true, true], [
                removido('metal_thursday', 42),
                removido('musica', 50),
                removido('lancamento', 60),
            ]));

            expect(eventosAudicao).toHaveBeenCalledTimes(1);
            expect(eventosGuardados).toHaveBeenCalledTimes(1);

            verificarNavegacao();

            expect(pedido).toHaveBeenCalledTimes(1);
        });

        it('não atualiza a listagem perante um resultado incerto', async () => {
            prepararListagem({
                guardados: 'sim',
                conteudos: 'sim',
            });

            prepararSubmissao();

            pedido.mockRejectedValueOnce(erroComunicacao());

            await gestor.submeterFormulario({
                preventDefault() {},
            });

            expect(navegar).not.toHaveBeenCalled();
            expect(obterAviso()).toBeNull();

            verificarPublicacaoIncerta();
            verificarGuardadosIncertos();
        });
    });
});

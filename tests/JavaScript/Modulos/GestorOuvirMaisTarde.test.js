import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import axios from '../../../resources/js/modulos/ClienteHttp.js';
import GestorAlertas from '../../../resources/js/modulos/GestorAlertas.js';
import GestorOuvirMaisTarde from '../../../resources/js/modulos/GestorOuvirMaisTarde.js';
import GestorInteracoes from '../../../resources/js/modulos/GestorInteracoes.js';

function criarBotao(
    origem,
    tipo = 'musica',
    conteudo = 50,
    guardado = false,
    compacto = false,
) {
    const tipoOrigem = tipo === 'metal_thursday'
        ? 'metal-thursday'
        : 'seccao-metal-thursday';

    return `
        <button id="guardado-${origem}"
            type="button"
            class="btn btn-sm btn-primary"
            data-botao-ouvir-mais-tarde
            data-tipo-origem="${tipoOrigem}"
            data-identificador-origem="${origem}"
            data-tipo-conteudo="${tipo}"
            data-identificador-conteudo="${conteudo}"
            data-estado-ouvir-mais-tarde="${guardado}"
            data-endereco-ouvir-mais-tarde="/ouvir-mais-tarde/${tipoOrigem}/${origem}"
            aria-label="Ouvir mais tarde: Conteúdo"
            aria-pressed="${guardado}"
            disabled>
            <i data-icone-ouvir-mais-tarde
                class="bi ${guardado ? 'bi-bookmark-fill' : 'bi-bookmark'}">
            </i>
            ${compacto ? '' : `
                <span data-texto-ouvir-mais-tarde>
                    ${guardado ? 'Guardado para ouvir mais tarde' : 'Ouvir mais tarde'}
                </span>
            `}
        </button>
    `;
}

function obterBotao(origem) {
    return document.getElementById(`guardado-${origem}`);
}

function respostaConfirmada(
    guardado,
    tipo = 'musica',
    identificador = 50,
) {
    return {
        data: {
            tipo_conteudo: tipo,
            identificador_conteudo: identificador,
            guardado_para_ouvir_mais_tarde: guardado,
        },
    };
}

function criarPedidoPendente() {
    let resolver;
    let rejeitar;

    const promessa = new Promise((resolve, reject) => {
        resolver = resolve;
        rejeitar = reject;
    });

    return { promessa, resolver, rejeitar };
}

describe('GestorOuvirMaisTarde', () => {
    let gestor;
    let pedido;
    let sucesso;
    let erro;

    beforeEach(() => {
        document.body.innerHTML = `
            <main id="conteudos">
                ${criarBotao(10)}
                ${criarBotao(20, 'musica', 50, false, true)}
                ${criarBotao(30, 'lancamento', 50)}
            </main>
        `;

        pedido = vi.spyOn(axios, 'post');

        sucesso = vi.spyOn(GestorAlertas, 'mostrarSucesso')
            .mockResolvedValue(undefined);

        erro = vi.spyOn(GestorAlertas, 'mostrarErro')
            .mockResolvedValue(undefined);
    });

    afterEach(() => {
        gestor?.destruir();
        gestor = undefined;

        vi.restoreAllMocks();

        document.body.replaceChildren();
    });

    function iniciar() {
        gestor = new GestorOuvirMaisTarde(
            document.getElementById('conteudos'),
        );
    }

    function prepararInteracoes() {
        document.getElementById('conteudos')
            .insertAdjacentHTML('beforeend', `
                <article
                    class="cartao-metal-thursday"
                    id="metal-thursday-42"
                    data-identificador-metal-thursday="42"
                >
                    <button
                        id="audicao"
                        type="button"
                        data-tipo-interacao="alternar-audicao"
                        data-tipo-audivel="metal-thursday"
                        data-identificador-audivel="42"
                        data-estado-audicao="false"
                        data-endereco="/audicoes/metal-thursday/42"
                    >
                        <span data-texto-interacao>
                            Marcar como ouvida
                        </span>
                    </button>

                    <button
                        id="eliminar"
                        type="button"
                        data-tipo-interacao="eliminar"
                        data-endereco="/metal-thursday/42"
                        data-seletor-elemento-removivel="#metal-thursday-42"
                    >
                        Eliminar
                    </button>
                </article>
            `);

        const interacoes = new GestorInteracoes('#conteudos');

        vi.spyOn(interacoes, 'mostrarErroPedido')
            .mockResolvedValue(undefined);

        vi.spyOn(interacoes, 'mostrarMensagemSucesso')
            .mockResolvedValue(undefined);

        const aviso = vi.spyOn(GestorAlertas, 'mostrarAviso')
            .mockResolvedValue(undefined);

        return {
            interacoes,
            aviso,
            audicao: document.getElementById('audicao'),
            eliminar: document.getElementById('eliminar'),
        };
    }

    it('impede audicoes e eliminacoes enquanto existem guardados pendentes', async () => {
        iniciar();

        const contexto = prepararInteracoes();
        const pendente = criarPedidoPendente();

        pedido.mockReturnValueOnce(pendente.promessa);

        const eliminar = vi.spyOn(axios, 'delete');

        const confirmar = vi.spyOn(
            contexto.interacoes,
            'confirmarEliminacao',
        ).mockResolvedValue(false);

        const operacao = gestor.alternar(obterBotao(10));

        await contexto.interacoes.tratarInteracao(
            contexto.audicao,
            'alternar-audicao',
        );

        await contexto.interacoes.tratarInteracao(
            contexto.eliminar,
            'eliminar',
        );

        expect(pedido).toHaveBeenCalledTimes(1);
        expect(eliminar).not.toHaveBeenCalled();
        expect(confirmar).not.toHaveBeenCalled();
        expect(contexto.aviso).toHaveBeenCalledTimes(2);

        pendente.resolver(respostaConfirmada(true));

        await operacao;

        pedido.mockResolvedValueOnce({
            data: {
                marcado_como_ouvido: true,
                numero_audicoes: 1,
                guardados_sincronizados: [],
            },
        });

        await contexto.interacoes.tratarInteracao(
            contexto.audicao,
            'alternar-audicao',
        );

        expect(pedido).toHaveBeenCalledTimes(2);

        await contexto.interacoes.tratarInteracao(
            contexto.eliminar,
            'eliminar',
        );

        expect(confirmar).toHaveBeenCalledTimes(1);
    });

    it('impede guardar em qualquer cartao durante uma audicao', async () => {
        iniciar();

        const contexto = prepararInteracoes();
        const pendente = criarPedidoPendente();

        pedido.mockReturnValueOnce(pendente.promessa);

        const operacao = contexto.interacoes.tratarInteracao(
            contexto.audicao,
            'alternar-audicao',
        );

        await gestor.alternar(obterBotao(10));
        await gestor.alternar(obterBotao(30));

        expect(pedido).toHaveBeenCalledTimes(1);
        expect(contexto.aviso).toHaveBeenCalledTimes(2);

        pendente.resolver({
            data: {
                marcado_como_ouvido: true,
                numero_audicoes: 1,
                guardados_sincronizados: [],
            },
        });

        await operacao;

        pedido.mockResolvedValueOnce(respostaConfirmada(true));

        await gestor.alternar(obterBotao(10));

        expect(pedido).toHaveBeenCalledTimes(2);
        expect(obterBotao(10).dataset.estadoOuvirMaisTarde)
            .toBe('true');
    });

    it('protege guardados durante a confirmacao de eliminacao', async () => {
        iniciar();

        const contexto = prepararInteracoes();
        const confirmacao = criarPedidoPendente();

        vi.spyOn(
            contexto.interacoes,
            'confirmarEliminacao',
        ).mockReturnValue(confirmacao.promessa);

        const operacao = contexto.interacoes.tratarInteracao(
            contexto.eliminar,
            'eliminar',
        );

        await gestor.alternar(obterBotao(10));

        expect(pedido).not.toHaveBeenCalled();
        expect(contexto.aviso).toHaveBeenCalledTimes(1);

        confirmacao.resolver(false);

        await operacao;

        pedido.mockResolvedValueOnce(respostaConfirmada(true));

        await gestor.alternar(obterBotao(10));

        expect(pedido).toHaveBeenCalledTimes(1);
        expect(obterBotao(10).dataset.estadoOuvirMaisTarde)
            .toBe('true');
    });

    it('liberta a coordenacao quando uma operacao de guardados falha', async () => {
        iniciar();

        const contexto = prepararInteracoes();

        pedido.mockRejectedValueOnce(
            new Error('Falha simulada.'),
        );

        await gestor.alternar(obterBotao(10));

        expect(erro).toHaveBeenCalledTimes(1);

        pedido.mockResolvedValueOnce({
            data: {
                marcado_como_ouvido: true,
                numero_audicoes: 1,
                guardados_sincronizados: [],
            },
        });

        await contexto.interacoes.tratarInteracao(
            contexto.audicao,
            'alternar-audicao',
        );

        expect(pedido).toHaveBeenCalledTimes(2);
        expect(contexto.aviso).not.toHaveBeenCalled();
    });

    it('mantem a coordenacao apos destruir o gestor ate terminar o pedido', async () => {
        iniciar();

        const contexto = prepararInteracoes();
        const pendente = criarPedidoPendente();

        pedido.mockReturnValueOnce(pendente.promessa);

        const operacao = gestor.alternar(obterBotao(10));

        gestor.destruir();

        await contexto.interacoes.tratarInteracao(
            contexto.audicao,
            'alternar-audicao',
        );

        expect(pedido).toHaveBeenCalledTimes(1);
        expect(contexto.aviso).toHaveBeenCalledTimes(1);

        pendente.resolver(respostaConfirmada(true));

        await operacao;

        pedido.mockResolvedValueOnce({
            data: {
                marcado_como_ouvido: true,
                numero_audicoes: 1,
                guardados_sincronizados: [],
            },
        });

        await contexto.interacoes.tratarInteracao(
            contexto.audicao,
            'alternar-audicao',
        );

        expect(pedido).toHaveBeenCalledTimes(2);
        expect(obterBotao(10).dataset.estadoOuvirMaisTarde)
            .toBe('false');
    });

    function estadoNaoGuardado(tipo = 'musica', identificador = 50) {
        return {
            tipo_conteudo: tipo,
            identificador_conteudo: identificador,
            guardado_para_ouvir_mais_tarde: false,
        };
    }

    function emitirSincronizacao(estados, falha = false) {
        document.dispatchEvent(new CustomEvent(
            'metalthursday:guardados-sincronizados',
            {
                detail: {
                    estados,
                    falha,
                },
            },
        ));
    }

    function prepararGuardadosExistentes() {
        for (const origem of [10, 20, 30]) {
            gestor.apresentarEstado(obterBotao(origem), true);
        }
    }

    it('sincroniza guardados de uma audicao confirmada pelo servidor', async () => {
        iniciar();

        const contexto = prepararInteracoes();

        prepararGuardadosExistentes();

        pedido.mockResolvedValueOnce({
            data: {
                marcado_como_ouvido: true,
                numero_audicoes: 1,
                guardados_sincronizados: [
                    estadoNaoGuardado(),
                ],
            },
        });

        await contexto.interacoes.tratarInteracao(
            contexto.audicao,
            'alternar-audicao',
        );

        for (const origem of [10, 20]) {
            const botao = obterBotao(origem);

            expect(botao.dataset.estadoOuvirMaisTarde).toBe('false');
            expect(botao.getAttribute('aria-pressed')).toBe('false');
            expect(botao.classList.contains('btn-primary')).toBe(true);
            expect(botao.classList.contains('btn-secondary')).toBe(false);
            expect(botao.title).toBe('Ouvir mais tarde');
            expect(botao.querySelector('.bi-bookmark')).not.toBeNull();
            expect(botao.disabled).toBe(false);
        }

        expect(obterBotao(30).dataset.estadoOuvirMaisTarde)
            .toBe('true');

        expect(contexto.aviso).not.toHaveBeenCalled();
    });

    it('preserva guardados quando o servidor devolve uma lista vazia', async () => {
        iniciar();

        const contexto = prepararInteracoes();

        prepararGuardadosExistentes();

        pedido.mockResolvedValueOnce({
            data: {
                marcado_como_ouvido: true,
                numero_audicoes: 1,
                guardados_sincronizados: [],
            },
        });

        await contexto.interacoes.tratarInteracao(
            contexto.audicao,
            'alternar-audicao',
        );

        for (const origem of [10, 20, 30]) {
            expect(obterBotao(origem).dataset.estadoOuvirMaisTarde)
                .toBe('true');
        }

        expect(contexto.aviso).not.toHaveBeenCalled();
    });

    it('sincroniza varios tipos de conteudo sem confundir identificadores', () => {
        document.getElementById('conteudos')
            .insertAdjacentHTML(
                'beforeend',
                criarBotao(40, 'metal_thursday', 40, true),
            );

        iniciar();

        prepararGuardadosExistentes();

        emitirSincronizacao([
            estadoNaoGuardado('metal_thursday', 40),
            estadoNaoGuardado('lancamento', 50),
        ]);

        expect(obterBotao(40).dataset.estadoOuvirMaisTarde).toBe('false');
        expect(obterBotao(30).dataset.estadoOuvirMaisTarde).toBe('false');
        expect(obterBotao(10).dataset.estadoOuvirMaisTarde).toBe('true');
        expect(obterBotao(20).dataset.estadoOuvirMaisTarde).toBe('true');
    });

    it('sincroniza guardados mesmo quando o botao de audicao foi removido', async () => {
        iniciar();

        const contexto = prepararInteracoes();
        const pendente = criarPedidoPendente();

        prepararGuardadosExistentes();

        pedido.mockReturnValueOnce(pendente.promessa);

        const operacao = contexto.interacoes.tratarInteracao(
            contexto.audicao,
            'alternar-audicao',
        );

        contexto.audicao.closest('.cartao-metal-thursday').remove();

        pendente.resolver({
            data: {
                marcado_como_ouvido: true,
                numero_audicoes: 1,
                guardados_sincronizados: [
                    estadoNaoGuardado(),
                ],
            },
        });

        await operacao;

        expect(obterBotao(10).dataset.estadoOuvirMaisTarde).toBe('false');
        expect(obterBotao(20).dataset.estadoOuvirMaisTarde).toBe('false');
        expect(obterBotao(30).dataset.estadoOuvirMaisTarde).toBe('true');
    });

    it.each([
        ['ausente', undefined],
        ['nula', null],
        ['tipo incorreto', [estadoNaoGuardado('outro')]],
        ['identificador invalido', [estadoNaoGuardado('musica', 0)]],
        ['estado invalido', [{
            ...estadoNaoGuardado(),
            guardado_para_ouvir_mais_tarde: true,
        }]],
        ['identidade duplicada', [
            estadoNaoGuardado(),
            estadoNaoGuardado(),
        ]],
        ['lista parcialmente invalida', [
            estadoNaoGuardado(),
            null,
        ]],
    ])('rejeita integralmente uma sincronizacao %s', (_descricao, estados) => {
        iniciar();

        const aviso = vi.spyOn(GestorAlertas, 'mostrarAviso')
            .mockResolvedValue(undefined);

        prepararGuardadosExistentes();

        emitirSincronizacao(estados);

        for (const origem of [10, 20, 30]) {
            const botao = obterBotao(origem);

            expect(botao.dataset.estadoOuvirMaisTarde).toBe('desconhecido');
            expect(botao.disabled).toBe(true);
            expect(botao.hasAttribute('aria-pressed')).toBe(false);
        }

        expect(aviso).toHaveBeenCalledTimes(1);
    });

    it('assinala guardados incertos quando o pedido de audicao falha', async () => {
        iniciar();

        const contexto = prepararInteracoes();

        prepararGuardadosExistentes();

        pedido.mockRejectedValueOnce(
            new Error('Falha de comunicação simulada.'),
        );

        await contexto.interacoes.tratarInteracao(
            contexto.audicao,
            'alternar-audicao',
        );

        for (const origem of [10, 20, 30]) {
            expect(obterBotao(origem).dataset.estadoOuvirMaisTarde)
                .toBe('desconhecido');

            expect(obterBotao(origem).disabled).toBe(true);
        }

        expect(contexto.interacoes.mostrarErroPedido)
            .toHaveBeenCalledTimes(1);

        expect(contexto.aviso).not.toHaveBeenCalled();
    });

    it('nao aplica uma resposta de guardados invalidada por uma sincronizacao', async () => {
        iniciar();

        const pendente = criarPedidoPendente();

        pedido.mockReturnValueOnce(pendente.promessa);

        const operacao = gestor.alternar(obterBotao(10));

        const aviso = vi.spyOn(GestorAlertas, 'mostrarAviso')
            .mockResolvedValue(undefined);

        emitirSincronizacao([estadoNaoGuardado()]);

        expect(obterBotao(10).disabled).toBe(true);

        pendente.resolver(respostaConfirmada(true));

        await operacao;

        expect(obterBotao(10).dataset.estadoOuvirMaisTarde)
            .toBe('desconhecido');

        expect(obterBotao(20).dataset.estadoOuvirMaisTarde)
            .toBe('desconhecido');

        expect(aviso).toHaveBeenCalledTimes(1);
        expect(erro).toHaveBeenCalledTimes(1);
        expect(sucesso).not.toHaveBeenCalled();
    });

    it('ignora sincronizacoes depois de destruir o gestor', () => {
        iniciar();

        prepararGuardadosExistentes();

        gestor.destruir();

        emitirSincronizacao([estadoNaoGuardado()]);

        expect(obterBotao(10).dataset.estadoOuvirMaisTarde).toBe('true');
        expect(obterBotao(20).dataset.estadoOuvirMaisTarde).toBe('true');
        expect(obterBotao(10).disabled).toBe(true);
    });

    it('ativa apenas botoes com identidade e endereco validos', () => {
        obterBotao(20).dataset.enderecoOuvirMaisTarde =
            'https://exemplo.invalid/';

        obterBotao(30).dataset.identificadorConteudo =
            '9007199254740993';

        iniciar();

        expect(obterBotao(10).disabled).toBe(false);
        expect(obterBotao(20).disabled).toBe(true);
        expect(obterBotao(30).disabled).toBe(true);

        expect(pedido).not.toHaveBeenCalled();
    });

    it('guarda e sincroniza todas as ocorrencias da mesma musica', async () => {
        iniciar();

        pedido.mockResolvedValue(respostaConfirmada(true));

        obterBotao(10).click();

        await vi.waitFor(() => {
            expect(sucesso).toHaveBeenCalledTimes(1);
        });

        expect(pedido).toHaveBeenCalledWith(
            new URL(
                '/ouvir-mais-tarde/seccao-metal-thursday/10',
                window.location.href,
            ).href,
            {
                estado_desejado: true,
                tipo_conteudo: 'musica',
                identificador_conteudo: 50,
            },
            {
                timeout: 15000,
            },
        );

        for (const origem of [10, 20]) {
            const botao = obterBotao(origem);

            expect(botao.dataset.estadoOuvirMaisTarde).toBe('true');
            expect(botao.getAttribute('aria-pressed')).toBe('true');
            expect(botao.classList.contains('btn-primary')).toBe(true);
            expect(botao.querySelector('.bi-bookmark-fill')).not.toBeNull();
            expect(botao.disabled).toBe(false);
        }

        expect(obterBotao(10).textContent)
            .toContain('Guardado para ouvir mais tarde');

        expect(obterBotao(10).title).toBe('Remover dos guardados');
        expect(obterBotao(20).title).toBe('Remover dos guardados');
        expect(obterBotao(10).classList.contains('btn-secondary'))
            .toBe(false);
        expect(obterBotao(20).querySelector(
            '[data-texto-ouvir-mais-tarde]',
        )).toBeNull();

        expect(obterBotao(30).dataset.estadoOuvirMaisTarde)
            .toBe('false');
    });

    it('remove um conteudo guardado e sincroniza as ocorrencias', async () => {
        iniciar();

        pedido
            .mockResolvedValueOnce(respostaConfirmada(true))
            .mockResolvedValueOnce(respostaConfirmada(false));

        await gestor.alternar(obterBotao(10));
        await gestor.alternar(obterBotao(20));

        expect(pedido.mock.calls[1][1]).toEqual({
            estado_desejado: false,
            tipo_conteudo: 'musica',
            identificador_conteudo: 50,
        });

        for (const origem of [10, 20]) {
            const botao = obterBotao(origem);

            expect(botao.dataset.estadoOuvirMaisTarde).toBe('false');
            expect(botao.getAttribute('aria-pressed')).toBe('false');
            expect(botao.classList.contains('btn-primary')).toBe(true);
            expect(botao.classList.contains('btn-secondary')).toBe(false);
            expect(botao.title).toBe('Ouvir mais tarde');
            expect(botao.querySelector('.bi-bookmark')).not.toBeNull();
        }
    });

    it('impede pedidos concorrentes para a mesma identidade', async () => {
        iniciar();

        const pendente = criarPedidoPendente();

        pedido.mockReturnValue(pendente.promessa);

        const operacao = gestor.alternar(obterBotao(10));

        expect(obterBotao(10).disabled).toBe(true);
        expect(obterBotao(20).disabled).toBe(true);
        expect(obterBotao(20).getAttribute('aria-busy')).toBe('true');

        await gestor.alternar(obterBotao(10));
        await gestor.alternar(obterBotao(20));

        expect(pedido).toHaveBeenCalledTimes(1);

        pendente.resolver(respostaConfirmada(true));

        await operacao;

        expect(obterBotao(10).disabled).toBe(false);
        expect(obterBotao(20).disabled).toBe(false);
        expect(obterBotao(20).hasAttribute('aria-busy')).toBe(false);
    });

    it('permite pedidos distintos mesmo quando o identificador coincide', async () => {
        iniciar();

        const pendente = criarPedidoPendente();

        pedido
            .mockReturnValueOnce(pendente.promessa)
            .mockResolvedValueOnce(
                respostaConfirmada(true, 'lancamento', 50),
            );

        const musica = gestor.alternar(obterBotao(10));

        expect(obterBotao(30).disabled).toBe(false);

        await gestor.alternar(obterBotao(30));

        expect(obterBotao(30).dataset.estadoOuvirMaisTarde)
            .toBe('true');

        expect(obterBotao(10).disabled).toBe(true);

        pendente.resolver(respostaConfirmada(true));

        await musica;

        expect(obterBotao(10).dataset.estadoOuvirMaisTarde)
            .toBe('true');

        expect(obterBotao(20).dataset.estadoOuvirMaisTarde)
            .toBe('true');

        expect(erro).not.toHaveBeenCalled();

        expect(pedido).toHaveBeenCalledTimes(2);
        expect(obterBotao(30).dataset.estadoOuvirMaisTarde)
            .toBe('true');
    });

    it('assinala estado incerto perante uma falha de comunicacao', async () => {
        iniciar();

        pedido.mockRejectedValue(
            new Error('Falha de comunicação simulada.'),
        );

        await gestor.alternar(obterBotao(10));

        for (const origem of [10, 20]) {
            const botao = obterBotao(origem);

            expect(botao.dataset.estadoOuvirMaisTarde)
                .toBe('desconhecido');

            expect(botao.disabled).toBe(true);
            expect(botao.hasAttribute('aria-pressed')).toBe(false);
            expect(botao.hasAttribute('aria-busy')).toBe(false);
            expect(botao.classList.contains('btn-primary')).toBe(true);
            expect(botao.classList.contains('btn-secondary')).toBe(false);
            expect(botao.title)
                .toBe('Atualiza a página para confirmar o estado.');
            expect(botao.querySelector('.bi-question-circle'))
                .not.toBeNull();
        }

        expect(erro).toHaveBeenCalledTimes(1);
        expect(erro.mock.calls[0][0]).toContain('Atualiza a página');
        expect(sucesso).not.toHaveBeenCalled();
    });

    it.each([
        ['tipo incorreto', respostaConfirmada(true, 'lancamento')],
        ['identificador incorreto', respostaConfirmada(true, 'musica', 99)],
        ['estado invalido', respostaConfirmada('true')],
    ])('rejeita resposta com %s', async (_descricao, resposta) => {
        iniciar();

        pedido.mockResolvedValue(resposta);

        await gestor.alternar(obterBotao(10));

        expect(obterBotao(10).dataset.estadoOuvirMaisTarde)
            .toBe('desconhecido');

        expect(obterBotao(20).dataset.estadoOuvirMaisTarde)
            .toBe('desconhecido');

        expect(erro).toHaveBeenCalledTimes(1);
        expect(sucesso).not.toHaveBeenCalled();
    });

    it('ativa botoes inseridos posteriormente no contentor', async () => {
        iniciar();

        document.getElementById('conteudos')
            .insertAdjacentHTML(
                'beforeend',
                criarBotao(40, 'metal_thursday', 40),
            );

        await vi.waitFor(() => {
            expect(obterBotao(40).disabled).toBe(false);
        });

        pedido.mockResolvedValue(
            respostaConfirmada(true, 'metal_thursday', 40),
        );

        await gestor.alternar(obterBotao(40));

        expect(obterBotao(40).dataset.estadoOuvirMaisTarde)
            .toBe('true');
    });

    it('nao sobrepoe elementos substituidos durante um pedido', async () => {
        iniciar();

        const pendente = criarPedidoPendente();

        pedido.mockReturnValue(pendente.promessa);

        const antigo = obterBotao(10);
        const operacao = gestor.alternar(antigo);

        antigo.outerHTML = criarBotao(10);

        const novo = obterBotao(10);

        await vi.waitFor(() => {
            expect(novo.getAttribute('aria-busy')).toBe('true');
        });

        pendente.resolver(respostaConfirmada(true));

        await operacao;

        expect(antigo.dataset.estadoOuvirMaisTarde).toBe('false');
        expect(novo.dataset.estadoOuvirMaisTarde).toBe('desconhecido');
        expect(novo.disabled).toBe(true);

        expect(obterBotao(20).dataset.estadoOuvirMaisTarde)
            .toBe('true');

        expect(erro).toHaveBeenCalledTimes(1);
    });

    it('ignora respostas sem ocorrencias ainda ligadas ao DOM', async () => {
        iniciar();

        const pendente = criarPedidoPendente();

        pedido.mockReturnValue(pendente.promessa);

        const primeiro = obterBotao(10);
        const segundo = obterBotao(20);

        const operacao = gestor.alternar(primeiro);

        primeiro.remove();
        segundo.remove();

        pendente.resolver(respostaConfirmada(true));

        await operacao;

        expect(primeiro.dataset.estadoOuvirMaisTarde).toBe('false');
        expect(segundo.dataset.estadoOuvirMaisTarde).toBe('false');

        expect(sucesso).not.toHaveBeenCalled();
        expect(erro).not.toHaveBeenCalled();
    });

    it('ignora respostas posteriores a destruicao do gestor', async () => {
        iniciar();

        const pendente = criarPedidoPendente();

        pedido.mockReturnValue(pendente.promessa);

        const operacao = gestor.alternar(obterBotao(10));

        gestor.destruir();

        pendente.resolver(respostaConfirmada(true));

        await operacao;

        expect(obterBotao(10).dataset.estadoOuvirMaisTarde)
            .toBe('false');

        expect(obterBotao(10).disabled).toBe(true);
        expect(obterBotao(10).hasAttribute('aria-busy')).toBe(false);

        expect(sucesso).not.toHaveBeenCalled();
        expect(erro).not.toHaveBeenCalled();
    });
});

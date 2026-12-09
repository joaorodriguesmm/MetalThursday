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
            class="btn btn-sm ${guardado ? 'btn-primary' : 'btn-secondary'}"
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
                    ${guardado ? 'Guardado' : 'Ouvir mais tarde'}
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

        expect(obterBotao(10).textContent).toContain('Guardado');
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
            expect(botao.classList.contains('btn-secondary')).toBe(true);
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

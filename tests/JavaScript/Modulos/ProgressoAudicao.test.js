import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import axios from '../../../resources/js/modulos/ClienteHttp.js';
import GestorInteracoes
    from '../../../resources/js/modulos/GestorInteracoes.js';

function criarBotao(tipo, identificador, ouvido, conta = false) {
    return `
        <div data-contentor-interacoes>
            <button type="button"
                data-tipo-interacao="alternar-audicao"
                data-tipo-audivel="${tipo}"
                data-identificador-audivel="${identificador}"
                data-estado-audicao="${ouvido}"
                data-endereco="/audicoes/${tipo}/${identificador}"
                ${conta ? 'data-conta-progresso-audicao' : ''}>
                <span data-texto-interacao></span>
            </button>
            <span class="apresentacao-audicoes">
                <span class="quantidade-audicoes">0</span>
            </span>
        </div>
    `;
}

function criarCartao(identificador, estados) {
    return `
        <article class="cartao-metal-thursday"
            id="metal-thursday-${identificador}">
            <div data-progresso-audicao>
                <span data-progresso-audicao-texto></span>
                <strong data-progresso-audicao-percentagem>0%</strong>
                <progress data-progresso-audicao-barra
                    max="100" value="0"></progress>
            </div>
            ${estados.map((estado, indice) => criarBotao(
                'seccao-metal-thursday',
                identificador * 1000 + indice,
                estado,
                true,
            )).join('')}
            ${criarBotao('metal-thursday', identificador, false)}
            ${criarBotao('seccao-metal-thursday', identificador * 1000 + 999, false)}
        </article>
    `;
}

function obterCartao(identificador = 1) {
    return document.getElementById(`metal-thursday-${identificador}`);
}

function obterSecoes(identificador = 1) {
    return obterCartao(identificador).querySelectorAll(
        '[data-conta-progresso-audicao]',
    );
}

function verificarProgresso(
    cartao,
    ouvidas,
    total,
    percentagem,
) {
    const unidade = total === 1
        ? 'secção ouvida'
        : 'secções ouvidas';

    expect(cartao.querySelector(
        '[data-progresso-audicao-texto]',
    ).textContent).toBe(`${ouvidas} de ${total} ${unidade}`);

    expect(cartao.querySelector(
        '[data-progresso-audicao-percentagem]',
    ).textContent).toBe(`${percentagem}%`);

    expect(cartao.querySelector(
        '[data-progresso-audicao-barra]',
    ).value).toBe(percentagem);
}

function criarPedidoPendente() {
    let resolver;

    const promessa = new Promise((resolve) => {
        resolver = resolve;
    });

    return { promessa, resolver };
}

function resposta(ouvido) {
    return {
        data: {
            marcado_como_ouvido: ouvido,
            numero_audicoes: ouvido ? 1 : 0,
        },
    };
}

function respostaSincronizada(botao, estados) {
    const botoes = [...obterCartao().querySelectorAll('button[data-identificador-audivel]')]
        .filter((elemento) => elemento.dataset.tipoAudivel === 'metal-thursday'
            || elemento.hasAttribute('data-conta-progresso-audicao'));
    const audicoes = botoes.map((elemento, indice) => ({
        tipo_audivel: elemento.dataset.tipoAudivel,
        identificador_audivel: Number(elemento.dataset.identificadorAudivel),
        marcado_como_ouvido: estados[indice],
        numero_audicoes: estados[indice] ? 2 : 1,
        conteudo_indicador_html: estados[indice] ? 'Ana<br>Bruno' : 'Ana',
    }));
    const acionada = audicoes.find((estado) => estado.tipo_audivel === botao.dataset.tipoAudivel
        && estado.identificador_audivel === Number(botao.dataset.identificadorAudivel));

    return { data: { ...acionada, audicoes_sincronizadas: audicoes } };
}

function verificarEstado(botao, ouvido, texto) {
    expect(botao.dataset.estadoAudicao).toBe(String(ouvido));
    expect(botao.querySelector('[data-texto-interacao]').textContent).toBe(texto);
    const indicador = botao.closest('[data-contentor-interacoes]')
        .querySelector('.apresentacao-audicoes');
    expect(indicador.querySelector('.quantidade-audicoes').textContent).toBe(ouvido ? '2' : '1');
    expect(indicador.getAttribute('data-bs-title')).toBe(ouvido ? 'Ana<br>Bruno' : 'Ana');
}

describe('Progresso individual de audicao', () => {
    let gestor;

    beforeEach(() => {
        document.body.innerHTML = `
            <main id="interacoes">
                ${criarCartao(1, [false, false, false])}
                ${criarCartao(2, [false, false, false])}
            </main>
        `;

        gestor = new GestorInteracoes('#interacoes');

        vi.spyOn(gestor, 'mostrarErroPedido')
            .mockResolvedValue(undefined);

        vi.spyOn(gestor, 'mostrarMensagemSucesso')
            .mockResolvedValue(undefined);

        vi.spyOn(gestor, 'atualizarTooltip').mockImplementation((elemento, conteudo) => {
            elemento.setAttribute('data-bs-title', conteudo);
        });

        gestor.atualizarProgressoAudicao(obterSecoes()[0]);
        gestor.atualizarProgressoAudicao(obterSecoes(2)[0]);
    });

    afterEach(() => {
        vi.restoreAllMocks();
        document.body.replaceChildren();
    });

    it('atualiza ao marcar e desmarcar uma seccao', async () => {
        const botao = obterSecoes()[0];

        const pedido = vi.spyOn(axios, 'post')
            .mockResolvedValueOnce(resposta(true))
            .mockResolvedValueOnce(resposta(false));

        await gestor.tratarInteracao(botao, 'alternar-audicao');

        verificarProgresso(obterCartao(), 1, 3, 33);

        await gestor.tratarInteracao(botao, 'alternar-audicao');

        verificarProgresso(obterCartao(), 0, 3, 0);

        expect(pedido).toHaveBeenNthCalledWith(
            1, new URL(botao.dataset.endereco, window.location.href).href, { estado_desejado: true },
        );

        expect(pedido).toHaveBeenNthCalledWith(
            2, new URL(botao.dataset.endereco, window.location.href).href, { estado_desejado: false },
        );
    });

    it('bloqueia pedidos concorrentes no mesmo cartao e permite outros cartoes', async () => {
        const primeira = criarPedidoPendente();
        const segunda = criarPedidoPendente();
        const pedido = vi.spyOn(axios, 'post')
            .mockReturnValueOnce(primeira.promessa)
            .mockReturnValueOnce(segunda.promessa);

        const seccoes = obterSecoes();
        const global = obterCartao().querySelector('[data-tipo-audivel="metal-thursday"]');
        seccoes[2].disabled = true;
        seccoes[2].setAttribute('aria-busy', 'false');

        const operacao1 = gestor.tratarInteracao(seccoes[0], 'alternar-audicao');

        expect(seccoes[1].disabled).toBe(true);
        expect(global.disabled).toBe(true);
        expect(seccoes[1].getAttribute('aria-busy')).toBe('true');
        expect(obterSecoes(2)[0].disabled).toBe(false);

        await gestor.tratarInteracao(seccoes[1], 'alternar-audicao');
        await gestor.tratarInteracao(global, 'alternar-audicao');
        expect(pedido).toHaveBeenCalledTimes(1);

        const operacao2 = gestor.tratarInteracao(obterSecoes(2)[0], 'alternar-audicao');
        expect(pedido).toHaveBeenCalledTimes(2);

        segunda.resolver(resposta(true));
        await operacao2;
        verificarProgresso(obterCartao(2), 1, 3, 33);
        verificarProgresso(obterCartao(), 0, 3, 0);

        primeira.resolver(resposta(true));
        await operacao1;
        verificarProgresso(obterCartao(), 1, 3, 33);
        expect(global.disabled).toBe(false);
        expect(seccoes[1].disabled).toBe(false);
        expect(seccoes[1].hasAttribute('aria-busy')).toBe(false);
        expect(seccoes[2].disabled).toBe(true);
        expect(seccoes[2].getAttribute('aria-busy')).toBe('false');
    });

    it('sincroniza todos os botoes e indicadores na marcacao e desmarcacao global', async () => {
        const global = obterCartao().querySelector('[data-tipo-audivel="metal-thursday"]');
        const pedido = vi.spyOn(axios, 'post')
            .mockResolvedValueOnce(respostaSincronizada(global, [true, true, true, true]))
            .mockResolvedValueOnce(respostaSincronizada(global, [false, false, false, false]));
        const atualizarProgresso = vi.spyOn(gestor, 'atualizarProgressoAudicao');

        await gestor.tratarInteracao(global, 'alternar-audicao');
        verificarEstado(global, true, 'Ouvida');
        obterSecoes().forEach((botao) => verificarEstado(botao, true, 'Ouvido'));
        verificarProgresso(obterCartao(), 3, 3, 100);
        verificarProgresso(obterCartao(2), 0, 3, 0);
        expect(atualizarProgresso).toHaveBeenCalledTimes(1);

        await gestor.tratarInteracao(global, 'alternar-audicao');
        verificarEstado(global, false, 'Marcar como ouvida');
        obterSecoes().forEach((botao) => verificarEstado(botao, false, 'Marcar como ouvido'));
        verificarProgresso(obterCartao(), 0, 3, 0);
        expect(pedido).toHaveBeenCalledTimes(2);
        expect(atualizarProgresso).toHaveBeenCalledTimes(2);
    });

    it('sincroniza a conclusao global e reabre o progresso por uma seccao', async () => {
        const global = obterCartao().querySelector('[data-tipo-audivel="metal-thursday"]');
        const seccoes = obterSecoes();
        vi.spyOn(axios, 'post')
            .mockResolvedValueOnce(respostaSincronizada(seccoes[2], [true, true, true, true]))
            .mockResolvedValueOnce(respostaSincronizada(seccoes[1], [true, false, true, false]));

        await gestor.tratarInteracao(seccoes[2], 'alternar-audicao');
        verificarEstado(global, true, 'Ouvida');
        verificarProgresso(obterCartao(), 3, 3, 100);

        await gestor.tratarInteracao(seccoes[1], 'alternar-audicao');
        verificarEstado(global, false, 'Marcar como ouvida');
        verificarEstado(seccoes[0], true, 'Ouvido');
        verificarEstado(seccoes[1], false, 'Marcar como ouvido');
        verificarEstado(seccoes[2], true, 'Ouvido');
        verificarProgresso(obterCartao(), 2, 3, 67);
    });

    it.each(['incompleta', 'duplicada', 'invalida'])('rejeita resposta sincronizada %s sem atualizar parcialmente', async (tipo) => {
        const global = obterCartao().querySelector('[data-tipo-audivel="metal-thursday"]');
        const dados = respostaSincronizada(global, [true, true, true, true]);
        const estados = dados.data.audicoes_sincronizadas;

        if (tipo === 'incompleta') {
            estados.shift();
        } else if (tipo === 'duplicada') {
            estados.push(estados[0]);
        } else {
            estados[0].numero_audicoes = -1;
        }

        vi.spyOn(axios, 'post').mockResolvedValue(dados);

        await gestor.tratarInteracao(global, 'alternar-audicao');

        verificarProgresso(obterCartao(), 0, 3, 0);
        expect(global.dataset.estadoAudicao).toBe('false');
        expect(global.disabled).toBe(false);
        obterSecoes().forEach((botao) => {
            expect(botao.dataset.estadoAudicao).toBe('false');
            expect(botao.disabled).toBe(false);
        });
        expect(gestor.mostrarErroPedido).toHaveBeenCalledTimes(1);
    });

    it('preserva o progresso perante uma falha HTTP', async () => {
        vi.spyOn(axios, 'post')
            .mockRejectedValue(new Error('Falha simulada.'));

        const botao = obterSecoes()[0];

        await gestor.tratarInteracao(botao, 'alternar-audicao');

        verificarProgresso(obterCartao(), 0, 3, 0);

        expect(botao.dataset.estadoAudicao).toBe('false');
        expect(botao.disabled).toBe(false);
        obterCartao().querySelectorAll('button').forEach((elemento) => {
            expect(elemento.disabled).toBe(false);
            expect(elemento.hasAttribute('aria-busy')).toBe(false);
        });
        expect(gestor.mostrarErroPedido).toHaveBeenCalledTimes(1);
    });

    it('ignora respostas com um estado invalido', async () => {
        vi.spyOn(axios, 'post').mockResolvedValue({
            data: { marcado_como_ouvido: 'true' },
        });

        const botao = obterSecoes()[0];

        await gestor.tratarInteracao(botao, 'alternar-audicao');

        verificarProgresso(obterCartao(), 0, 3, 0);

        expect(botao.dataset.estadoAudicao).toBe('false');
    });

    it('ignora a audicao global e as seccoes excluidas', async () => {
        vi.spyOn(axios, 'post').mockResolvedValue(resposta(true));

        const botoes = obterCartao().querySelectorAll(
            'button:not([data-conta-progresso-audicao])',
        );

        for (const botao of botoes) {
            await gestor.tratarInteracao(botao, 'alternar-audicao');

            expect(botao.dataset.estadoAudicao).toBe('true');
        }

        verificarProgresso(obterCartao(), 0, 3, 0);
    });

    it('isola o progresso de cada MetalThursday', async () => {
        vi.spyOn(axios, 'post').mockResolvedValue(resposta(true));

        await gestor.tratarInteracao(
            obterSecoes()[0], 'alternar-audicao',
        );

        verificarProgresso(obterCartao(), 1, 3, 33);
        verificarProgresso(obterCartao(2), 0, 3, 0);
    });

    it('ignora respostas tardias de um cartao substituido', async () => {
        const pendente = criarPedidoPendente();

        vi.spyOn(axios, 'post').mockReturnValue(pendente.promessa);

        const antigo = obterCartao();

        const operacao = gestor.tratarInteracao(
            obterSecoes()[0], 'alternar-audicao',
        );

        antigo.outerHTML = criarCartao(1, [false, false, false]);

        gestor.atualizarProgressoAudicao(obterSecoes()[0]);

        pendente.resolver(resposta(true));

        await operacao;

        verificarProgresso(obterCartao(), 0, 3, 0);
        verificarProgresso(antigo, 0, 3, 0);

        expect(obterSecoes()[0].dataset.estadoAudicao).toBe('false');
    });

    it('apresenta corretamente uma unica seccao musical', async () => {
        obterCartao().outerHTML = criarCartao(1, [false]);

        vi.spyOn(axios, 'post').mockResolvedValue(resposta(true));

        await gestor.tratarInteracao(
            obterSecoes()[0], 'alternar-audicao',
        );

        verificarProgresso(obterCartao(), 1, 1, 100);
    });

    it('nao apresenta 100 por cento antes da conclusao', () => {
        obterCartao().outerHTML = criarCartao(
            1, [...Array(199).fill(true), false],
        );

        gestor.atualizarProgressoAudicao(obterSecoes()[0]);

        verificarProgresso(obterCartao(), 199, 200, 99);
    });

    it('nao apresenta zero por cento com audicao parcial', () => {
        obterCartao().outerHTML = criarCartao(
            1, [true, ...Array(200).fill(false)],
        );

        gestor.atualizarProgressoAudicao(obterSecoes()[0]);

        verificarProgresso(obterCartao(), 1, 201, 1);
    });
});

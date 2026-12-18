import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import axios from '../../../resources/js/modulos/ClienteHttp.js';
import GestorInteracoes from '../../../resources/js/modulos/GestorInteracoes.js';

const tipos = [
    ['gosto', '👍', 'Gosto'],
    ['adoro', '❤️', 'Adoro'],
    ['metal', '🤘', 'Metal'],
    ['excelente', '🔥', 'Excelente'],
    ['divertido', '😂', 'Divertido'],
    ['surpresa', '😮', 'Surpresa'],
    ['nao_gosto', '👎', 'Não gosto'],
];

function dadosResposta(tipo, valores = {}) {
    const contagens = Object.fromEntries(
        tipos.map(([chave]) => [chave, valores[chave] ?? 0]),
    );

    const total = Object.values(contagens).reduce((soma, valor) => soma + valor, 0);

    return {
        adicionado: tipo !== null,
        tipo_reacao: tipo,
        numero_reacoes: total,
        numero_reacoes_positivas: total - contagens.nao_gosto,
        contagens_reacoes: contagens,
    };
}

function obterBotao(tipo) {
    return document.querySelector(`[data-reacao="${tipo}"]`);
}

describe('Reações aos comentários', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <main id="interacoes">
                <article class="comentario" id="comentario-42">
                    <div data-reacoes-comentario data-tipo-reacao-atual="">
                        <button data-alternador-reacoes class="btn-secondary">
                            <span data-emoji-reacao-atual hidden></span>
                            <span data-designacao-reacao-atual>Reagir</span>
                        </button>

                        ${tipos.map(([tipo, emoji, nome]) => `
                            <button type="button"
                                data-tipo-interacao="definir-reacao"
                                data-reacao="${tipo}"
                                data-emoji-reacao="${emoji}"
                                data-designacao-reacao="${nome}"
                                data-endereco="/comentarios/42/gosto"
                                aria-pressed="false">
                                ${emoji} ${nome}
                            </button>
                        `).join('')}

                        <button data-abrir-utilizadores-reacoes hidden>
                            ${tipos.map(([tipo]) => `
                                <span data-contagem-reacao="${tipo}" hidden>
                                    <span data-valor-contagem-reacao>0</span>
                                </span>
                            `).join('')}
                        </button>

                        <div data-lista-utilizadores-reacoes></div>
                    </div>

                    <button data-tipo-interacao="eliminar"
                        data-endereco="/comentarios/42">
                        Eliminar
                    </button>
                </article>
            </main>
        `;
    });

    afterEach(() => {
        vi.restoreAllMocks();
        document.body.replaceChildren();
    });

    it('define e remove a mesma reacao atualizando toda a interface', async () => {
        const gestor = new GestorInteracoes('#interacoes');
        const grupo = document.querySelector('[data-reacoes-comentario]');
        const resumo = grupo.querySelector('[data-abrir-utilizadores-reacoes]');
        const metal = obterBotao('metal');

        const pedido = vi.spyOn(axios, 'post')
            .mockResolvedValueOnce({
                data: dadosResposta('metal', { metal: 1 }),
            })
            .mockResolvedValueOnce({
                data: dadosResposta(null),
            });

        await gestor.tratarInteracao(metal, 'definir-reacao');

        expect(pedido).toHaveBeenNthCalledWith(
            1,
            new URL('/comentarios/42/gosto', window.location.origin).href,
            { reacao_desejada: 'metal' },
        );

        expect(grupo.dataset.tipoReacaoAtual).toBe('metal');
        expect(metal.getAttribute('aria-pressed')).toBe('true');
        expect(grupo.querySelector('[data-designacao-reacao-atual]').textContent).toBe('Metal');
        expect(grupo.querySelector('[data-emoji-reacao-atual]').textContent).toBe('🤘');
        expect(resumo.hidden).toBe(false);

        const contador = grupo.querySelector('[data-contagem-reacao="metal"]');
        expect(contador.hidden).toBe(false);
        expect(contador.querySelector('[data-valor-contagem-reacao]').textContent).toBe('1');

        await gestor.tratarInteracao(metal, 'definir-reacao');

        expect(pedido).toHaveBeenNthCalledWith(
            2,
            new URL('/comentarios/42/gosto', window.location.origin).href,
            { reacao_desejada: 'nenhuma' },
        );

        expect(grupo.dataset.tipoReacaoAtual).toBe('');
        expect(metal.getAttribute('aria-pressed')).toBe('false');
        expect(resumo.hidden).toBe(true);
        expect(contador.hidden).toBe(true);
    });

    it('impede outra reacao e eliminacao enquanto o pedido decorre', async () => {
        const gestor = new GestorInteracoes('#interacoes');
        const metal = obterBotao('metal');
        const adoro = obterBotao('adoro');
        const eliminar = document.querySelector('[data-tipo-interacao="eliminar"]');

        let concluir;

        const pedido = vi.spyOn(axios, 'post').mockReturnValue(
            new Promise(resolve => {
                concluir = resolve;
            }),
        );

        const confirmar = vi.spyOn(gestor, 'confirmarEliminacao')
            .mockResolvedValue(false);

        const pendente = gestor.tratarInteracao(metal, 'definir-reacao');
        const outraBloqueada = adoro.disabled;

        await gestor.tratarInteracao(adoro, 'definir-reacao');
        await gestor.tratarInteracao(eliminar, 'eliminar');

        concluir({ data: dadosResposta('metal', { metal: 1 }) });
        await pendente;

        expect(pedido).toHaveBeenCalledTimes(1);
        expect(confirmar).not.toHaveBeenCalled();
        expect(outraBloqueada).toBe(true);
        expect(metal.disabled).toBe(false);
        expect(adoro.disabled).toBe(false);
    });

    it('rejeita uma resposta invalida preservando a interface', async () => {
        const gestor = new GestorInteracoes('#interacoes');
        const metal = obterBotao('metal');

        const erro = vi.spyOn(gestor, 'mostrarErroPedido')
            .mockResolvedValue(undefined);

        vi.spyOn(axios, 'post').mockResolvedValue({
            data: dadosResposta('metal', { metal: -1 }),
        });

        await gestor.tratarInteracao(metal, 'definir-reacao');

        expect(erro).toHaveBeenCalledTimes(1);
        expect(metal.getAttribute('aria-pressed')).toBe('false');
        expect(metal.disabled).toBe(false);
        expect(document.querySelector('[data-reacoes-comentario]')
            .dataset.tipoReacaoAtual).toBe('');
    });
});

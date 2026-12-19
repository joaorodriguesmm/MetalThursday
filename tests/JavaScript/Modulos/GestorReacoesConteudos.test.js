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

const tipos = [
    'gosto', 'adoro', 'metal', 'excelente',
    'divertido', 'surpresa', 'nao_gosto',
];

function criarGrupo(tipo, label) {
    return `
        <div data-reacoes data-reacoes-conteudo
            data-tipo-reagivel="${tipo}"
            data-identificador-reagivel="42"
            data-label-reagir="${label}"
            data-tipo-reacao-atual="">
            <button data-alternador-reacoes class="btn-secondary">
                <span data-emoji-reacao-atual hidden></span>
                <span data-designacao-reacao-atual>Reagir</span>
            </button>
            ${tipos.map((reacao) => `
                <button data-tipo-interacao="definir-reacao"
                    data-reacao="${reacao}"
                    data-designacao-reacao="${reacao}"
                    data-endereco="/reacoes-conteudos/${tipo}/42"
                    aria-pressed="false">
                    ${reacao}
                </button>
            `).join('')}
            <button data-abrir-utilizadores-reacoes
                data-endereco-utilizadores-reacoes="/reacoes-conteudos/${tipo}/42/utilizadores"
                hidden>
                ${tipos.map((reacao) => `
                    <span data-contagem-reacao="${reacao}" hidden>
                        <span data-valor-contagem-reacao>0</span>
                    </span>
                `).join('')}
            </button>
            <div data-lista-utilizadores-reacoes></div>
        </div>
    `;
}

function respostaReacao(tipo) {
    return {
        data: {
            adicionado: tipo !== null,
            tipo_reacao: tipo,
            numero_reacoes: tipo === null ? 0 : 1,
            numero_reacoes_positivas:
                tipo !== null && tipo !== 'nao_gosto' ? 1 : 0,
            contagens_reacoes: Object.fromEntries(
                tipos.map((chave) => [chave, chave === tipo ? 1 : 0]),
            ),
        },
    };
}

function obterGrupo(tipo) {
    return document.querySelector(`[data-tipo-reagivel="${tipo}"]`);
}

describe('Reações aos conteúdos', () => {
    let gestor;

    beforeEach(() => {
        document.body.innerHTML = `
            <main id="interacoes">
                <article class="cartao-metal-thursday" id="metal-thursday-42">
                    <button id="eliminar" data-tipo-interacao="eliminar"
                        data-endereco="/metal-thursday/42"
                        data-seletor-elemento-removivel="#metal-thursday-42">
                        Eliminar
                    </button>
                    ${criarGrupo('metal-thursday', 'Reagir à MetalThursday')}
                    ${criarGrupo('seccao-metal-thursday', 'Reagir à secção')}
                </article>
            </main>
        `;

        gestor = new GestorInteracoes('#interacoes');

        vi.spyOn(gestor, 'mostrarErroPedido').mockResolvedValue(undefined);
        vi.spyOn(gestor, 'mostrarMensagemSucesso').mockResolvedValue(undefined);
    });

    afterEach(() => {
        vi.restoreAllMocks();
        document.body.replaceChildren();
    });

    it('mantem estados independentes mesmo com identificadores iguais', async () => {
        const publicacao = obterGrupo('metal-thursday');
        const seccao = obterGrupo('seccao-metal-thursday');

        const pedido = vi.spyOn(axios, 'post')
            .mockResolvedValueOnce(respostaReacao('metal'))
            .mockResolvedValueOnce(respostaReacao('adoro'))
            .mockResolvedValueOnce(respostaReacao(null));

        await gestor.tratarInteracao(
            publicacao.querySelector('[data-reacao="metal"]'),
            'definir-reacao',
        );

        await gestor.tratarInteracao(
            seccao.querySelector('[data-reacao="adoro"]'),
            'definir-reacao',
        );

        expect(publicacao.dataset.tipoReacaoAtual).toBe('metal');
        expect(seccao.dataset.tipoReacaoAtual).toBe('adoro');

        expect(pedido).toHaveBeenNthCalledWith(
            2,
            new URL('/reacoes-conteudos/seccao-metal-thursday/42', window.location.origin).href,
            { reacao_desejada: 'adoro' },
        );

        await gestor.tratarInteracao(
            publicacao.querySelector('[data-reacao="metal"]'),
            'definir-reacao',
        );

        expect(publicacao.dataset.tipoReacaoAtual).toBe('');
        expect(seccao.dataset.tipoReacaoAtual).toBe('adoro');

        expect(publicacao.querySelector('[data-alternador-reacoes]')
            .getAttribute('aria-label')).toBe('Reagir à MetalThursday');
    });

    it('permite reacoes distintas mas impede eliminar o cartao durante um pedido', async () => {
        const publicacao = obterGrupo('metal-thursday');
        const seccao = obterGrupo('seccao-metal-thursday');
        const eliminar = document.getElementById('eliminar');

        let terminar;

        const pedido = vi.spyOn(axios, 'post')
            .mockReturnValueOnce(new Promise((resolve) => {
                terminar = resolve;
            }))
            .mockResolvedValue(respostaReacao('adoro'));

        const confirmar = vi.spyOn(gestor, 'confirmarEliminacao')
            .mockResolvedValue(false);

        const operacao = gestor.tratarInteracao(
            publicacao.querySelector('[data-reacao="metal"]'),
            'definir-reacao',
        );

        await gestor.tratarInteracao(
            publicacao.querySelector('[data-reacao="adoro"]'),
            'definir-reacao',
        );

        await gestor.tratarInteracao(eliminar, 'eliminar');

        expect(confirmar).not.toHaveBeenCalled();
        expect(pedido).toHaveBeenCalledTimes(1);

        await gestor.tratarInteracao(
            seccao.querySelector('[data-reacao="adoro"]'),
            'definir-reacao',
        );

        terminar(respostaReacao('metal'));
        await operacao;

        expect(pedido).toHaveBeenCalledTimes(2);
        expect(publicacao.dataset.tipoReacaoAtual).toBe('metal');
        expect(seccao.dataset.tipoReacaoAtual).toBe('adoro');

        await gestor.tratarInteracao(eliminar, 'eliminar');

        expect(confirmar).toHaveBeenCalledTimes(1);
    });

    it('impede reagir durante a confirmacao de eliminacao', async () => {
        const publicacao = obterGrupo('metal-thursday');
        const eliminar = document.getElementById('eliminar');

        let terminarConfirmacao;

        vi.spyOn(gestor, 'confirmarEliminacao')
            .mockReturnValue(new Promise((resolve) => {
                terminarConfirmacao = resolve;
            }));

        const pedido = vi.spyOn(axios, 'post')
            .mockResolvedValue(respostaReacao('metal'));

        const eliminacao = gestor.tratarInteracao(eliminar, 'eliminar');

        const botao = publicacao.querySelector('[data-reacao="metal"]');

        await gestor.tratarInteracao(botao, 'definir-reacao');

        expect(pedido).not.toHaveBeenCalled();

        terminarConfirmacao(false);
        await eliminacao;

        await gestor.tratarInteracao(botao, 'definir-reacao');

        expect(pedido).toHaveBeenCalledTimes(1);
    });

    it('carrega a lista de utilizadores apenas para o conteudo solicitado', async () => {
        const publicacao = obterGrupo('metal-thursday');
        const seccao = obterGrupo('seccao-metal-thursday');

        const pedido = vi.spyOn(axios, 'get').mockResolvedValue({
            data: {
                utilizadores_por_reacao: Object.fromEntries(
                    tipos.map((tipo) => [
                        tipo,
                        tipo === 'metal' ? ['Utilizador 1'] : [],
                    ]),
                ),
            },
        });

        const botao = seccao.querySelector('[data-abrir-utilizadores-reacoes]');

        botao.hidden = false;
        botao.dispatchEvent(new Event('show.bs.dropdown', { bubbles: true }));

        await vi.waitFor(() => {
            expect(seccao.querySelector('[data-lista-utilizadores-reacoes]')
                .textContent).toContain('Utilizador 1');
        });

        expect(pedido).toHaveBeenCalledTimes(1);
        expect(pedido).toHaveBeenCalledWith(
            new URL('/reacoes-conteudos/seccao-metal-thursday/42/utilizadores', window.location.origin).href,
        );

        expect(publicacao.querySelector('[data-lista-utilizadores-reacoes]')
            .textContent).toBe('');
    });
});

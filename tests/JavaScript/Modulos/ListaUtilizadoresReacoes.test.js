import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import Dropdown from 'bootstrap/js/dist/dropdown';
import axios from '../../../resources/js/modulos/ClienteHttp.js';
import GestorInteracoes
    from '../../../resources/js/modulos/GestorInteracoes.js';

const tipos = {
    gosto: ['👍', 'Gosto'],
    adoro: ['❤️', 'Adoro'],
    metal: ['🤘', 'Metal'],
    excelente: ['🔥', 'Excelente'],
    divertido: ['😂', 'Divertido'],
    surpresa: ['😮', 'Surpresa'],
    nao_gosto: ['👎', 'Não gosto'],
};

function respostaLista(nomes = []) {
    return {
        data: {
            utilizadores_por_reacao: Object.fromEntries(
                Object.keys(tipos).map((tipo) => [
                    tipo,
                    tipo === 'metal' ? nomes : [],
                ]),
            ),
        },
    };
}

function abrir(botao) {
    botao.dispatchEvent(new Event(
        'show.bs.dropdown',
        {bubbles: true},
    ));
}

function pedidoPendente() {
    let resolver;

    const promessa = new Promise((resolve) => {
        resolver = resolve;
    });

    return {promessa, resolver};
}

describe('Lista de utilizadores por reação', () => {
    let gestor;
    let botao;
    let lista;
    let metal;

    beforeEach(() => {
        const opcoes = Object.entries(tipos).map(
            ([tipo, [emoji, designacao]]) => `
                <button
                    data-tipo-interacao="definir-reacao"
                    data-reacao="${tipo}"
                    data-emoji-reacao="${emoji}"
                    data-designacao-reacao="${designacao}"
                    data-endereco="/comentarios/42/gosto"
                    aria-pressed="false"
                >${emoji} ${designacao}</button>
            `,
        ).join('');

        const indicadores = Object.keys(tipos).map(
            (tipo) => `
                <span data-contagem-reacao="${tipo}">
                    <span data-valor-contagem-reacao>0</span>
                </span>
            `,
        ).join('');

        document.body.innerHTML = `
            <main id="interacoes">
                <article class="comentario">
                    <div data-reacoes-comentario
                         data-tipo-reacao-atual="">
                        <button data-alternador-reacoes>
                            <span data-emoji-reacao-atual hidden></span>
                            <span data-designacao-reacao-atual>Reagir</span>
                        </button>

                        ${opcoes}

                        <button
                            data-abrir-utilizadores-reacoes
                            data-endereco-utilizadores-reacoes="/comentarios/42/utilizadores-gosto"
                        >${indicadores}</button>

                        <div data-lista-utilizadores-reacoes>
                            A carregar...
                        </div>
                    </div>
                </article>
            </main>
        `;

        gestor = new GestorInteracoes('#interacoes');

        botao = document.querySelector(
            '[data-abrir-utilizadores-reacoes]',
        );

        lista = document.querySelector(
            '[data-lista-utilizadores-reacoes]',
        );

        metal = document.querySelector('[data-reacao="metal"]');
    });

    afterEach(() => {
        vi.restoreAllMocks();
        document.body.replaceChildren();
    });

    it('recalcula a posicao do menu depois de apresentar os nomes', async () => {
        const pendente = pedidoPendente();

        vi.spyOn(axios, 'get')
            .mockReturnValue(pendente.promessa);

        const atualizar = vi.fn(() => {
            expect(lista.textContent).toContain('Utilizador 1');
        });

        vi.spyOn(Dropdown, 'getInstance')
            .mockReturnValue({update: atualizar});

        abrir(botao);
        botao.setAttribute('aria-expanded', 'true');

        expect(atualizar).not.toHaveBeenCalled();

        pendente.resolver(respostaLista(['Utilizador 1']));

        await pendente.promessa;
        await Promise.resolve();

        expect(lista.textContent).toContain('Utilizador 1');
        expect(atualizar).toHaveBeenCalledTimes(1);
    });

    it('preserva a navegacao por teclado durante uma reacao', async () => {
        const pendente = pedidoPendente();

        vi.spyOn(axios, 'post')
            .mockReturnValue(pendente.promessa);

        const alternador = document.querySelector(
            '[data-alternador-reacoes]',
        );

        metal.focus();
        expect(document.activeElement).toBe(metal);

        const operacao = gestor.tratarInteracao(
            metal,
            'definir-reacao',
        );

        const focoDurantePedido = document.activeElement;

        const outroControlo = document.createElement('button');
        document.body.append(outroControlo);
        outroControlo.focus();

        pendente.resolver({
            data: {
                adicionado: true,
                tipo_reacao: 'metal',
                numero_reacoes: 1,
                numero_reacoes_positivas: 1,
                contagens_reacoes: Object.fromEntries(
                    Object.keys(tipos).map((tipo) => [
                        tipo,
                        Number(tipo === 'metal'),
                    ]),
                ),
            },
        });

        await operacao;

        expect(focoDurantePedido).toBe(alternador);
        expect(document.activeElement).toBe(outroControlo);
    });

    it('impede consultas durante uma alteracao de reacao', async () => {
        const pendente = pedidoPendente();

        vi.spyOn(axios, 'post')
            .mockReturnValue(pendente.promessa);

        const pedido = vi.spyOn(axios, 'get')
            .mockResolvedValue(respostaLista(['Utilizador 1']));

        const operacao = gestor.tratarInteracao(
            metal,
            'definir-reacao',
        );

        const bloqueado = botao.disabled;

        abrir(botao);
        const consultasDurantePedido = pedido.mock.calls.length;

        pendente.resolver({
            data: {
                adicionado: true,
                tipo_reacao: 'metal',
                numero_reacoes: 1,
                numero_reacoes_positivas: 1,
                contagens_reacoes: Object.fromEntries(
                    Object.keys(tipos).map((tipo) => [
                        tipo,
                        Number(tipo === 'metal'),
                    ]),
                ),
            },
        });

        await operacao;

        expect(bloqueado).toBe(true);
        expect(consultasDurantePedido).toBe(0);
        expect(botao.disabled).toBe(false);
    });

    it('carrega apenas quando solicitado e nao duplica pedidos', async () => {
        const pendente = pedidoPendente();
        const pedido = vi.spyOn(axios, 'get')
            .mockReturnValue(pendente.promessa);

        expect(pedido).not.toHaveBeenCalled();

        abrir(botao);
        abrir(botao);

        expect(pedido).toHaveBeenCalledTimes(1);

        const nome = '<img src=x onerror=alert(1)>';

        pendente.resolver(respostaLista([
            'Nome repetido',
            'Nome repetido',
            nome,
        ]));

        await vi.waitFor(() => {
            expect(lista.textContent).toContain(nome);
        });

        expect(lista.querySelector('img')).toBeNull();

        expect(lista.textContent.match(/Nome repetido/g))
            .toHaveLength(2);

        abrir(botao);

        expect(pedido).toHaveBeenCalledTimes(1);
    });

    it('liga nomes iguais aos respetivos perfis', async () => {
        const resposta = respostaLista([
            'Nome repetido',
            'Nome repetido',
            'Utilizador sem perfil',
        ]);

        resposta.data.perfis_por_reacao = {
            metal: [
                {
                    nome: 'Nome repetido',
                    endereco: '/utilizadores/12/perfil',
                },
                {
                    nome: 'Nome repetido',
                    endereco: '/utilizadores/34/perfil',
                },
                {
                    nome: 'Utilizador sem perfil',
                    endereco: null,
                },
            ],
        };

        vi.spyOn(axios, 'get').mockResolvedValue(resposta);

        abrir(botao);

        await vi.waitFor(() => {
            expect(lista.querySelectorAll('a')).toHaveLength(2);
        });

        const ligacoes = lista.querySelectorAll('a');

        expect(new URL(ligacoes[0].href).pathname)
            .toBe('/utilizadores/12/perfil');

        expect(new URL(ligacoes[1].href).pathname)
            .toBe('/utilizadores/34/perfil');

        expect(lista.textContent)
            .toContain('Utilizador sem perfil');
    });

    it('rejeita enderecos externos e esquemas inseguros', async () => {
        const resposta = respostaLista([
            'Utilizador externo',
            'Utilizador inseguro',
            'Utilizador diferente',
        ]);

        resposta.data.perfis_por_reacao = {
            metal: [
                {
                    nome: 'Utilizador externo',
                    endereco: 'https://exemplo.invalid/perfil',
                },
                {
                    nome: 'Utilizador inseguro',
                    endereco: 'javascript:alert(1)',
                },
                {
                    nome: 'Outro utilizador',
                    endereco: '/utilizadores/12/perfil',
                },
            ],
        };

        vi.spyOn(axios, 'get').mockResolvedValue(resposta);

        abrir(botao);

        await vi.waitFor(() => {
            expect(lista.textContent)
                .toContain('Utilizador diferente');
        });

        expect(lista.querySelectorAll('a')).toHaveLength(0);
    });

    it('permite repetir um pedido que tenha falhado', async () => {
        const pedido = vi.spyOn(axios, 'get')
            .mockRejectedValueOnce(new Error('Falha simulada.'))
            .mockResolvedValueOnce(respostaLista(['Utilizador 1']));

        abrir(botao);

        expect(pedido).toHaveBeenCalledTimes(1);

        await vi.waitFor(() => {
            expect(lista.textContent).toContain('Não foi possível');
        });

        abrir(botao);

        await vi.waitFor(() => {
            expect(lista.textContent).toContain('Utilizador 1');
        });

        expect(pedido).toHaveBeenCalledTimes(2);
    });

    it('ignora respostas recebidas depois de eliminar o comentario', async () => {
        const pendente = pedidoPendente();

        const pedido = vi.spyOn(axios, 'get')
            .mockReturnValue(pendente.promessa);

        abrir(botao);

        expect(pedido).toHaveBeenCalledTimes(1);

        botao.closest('.comentario').remove();

        pendente.resolver(respostaLista(['Resultado antigo']));

        await pendente.promessa;
        await Promise.resolve();

        expect(lista.textContent).not.toContain('Resultado antigo');
    });

    it('invalida pedidos anteriores depois de alterar uma reacao', async () => {
        const pendente = pedidoPendente();

        const pedido = vi.spyOn(axios, 'get')
            .mockReturnValueOnce(pendente.promessa)
            .mockResolvedValueOnce(respostaLista(['Resultado recente']));

        vi.spyOn(axios, 'post').mockResolvedValue({
            data: {
                adicionado: true,
                tipo_reacao: 'metal',
                numero_reacoes: 1,
                numero_reacoes_positivas: 1,
                contagens_reacoes: Object.fromEntries(
                    Object.keys(tipos).map((tipo) => [
                        tipo,
                        Number(tipo === 'metal'),
                    ]),
                ),
            },
        });

        abrir(botao);

        expect(pedido).toHaveBeenCalledTimes(1);

        await gestor.tratarInteracao(metal, 'definir-reacao');

        abrir(botao);

        await vi.waitFor(() => {
            expect(lista.textContent).toContain('Resultado recente');
        });

        pendente.resolver(respostaLista(['Resultado antigo']));

        await pendente.promessa;
        await Promise.resolve();

        expect(pedido).toHaveBeenCalledTimes(2);
        expect(lista.textContent).toContain('Resultado recente');
        expect(lista.textContent).not.toContain('Resultado antigo');
    });
});

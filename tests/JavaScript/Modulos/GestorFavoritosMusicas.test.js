import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import axios from '../../../resources/js/modulos/ClienteHttp';
import GestorAlertas from '../../../resources/js/modulos/GestorAlertas';
import GestorFavoritosMusicas
    from '../../../resources/js/modulos/GestorFavoritosMusicas';

function criarBotao(seccao, musica = 50, favorita = false, compacto = false) {
    return `
        <button id="favorito-${seccao}" type="button"
            class="btn btn-sm ${favorita ? 'btn-primary' : 'btn-secondary'}"
            data-botao-favorito-musica
            data-identificador-seccao="${seccao}"
            data-identificador-musica="${musica}"
            data-endereco-favorito="/musicas-favoritas/seccoes/${seccao}"
            data-estado-favorito="${favorita}"
            aria-label="Favoritos: Música ${musica}"
            aria-pressed="${favorita}"
            disabled>
            <i class="bi ${favorita ? 'bi-star-fill' : 'bi-star'}"
                data-icone-favorito-musica aria-hidden="true"></i>
            ${compacto ? '' : '<span data-texto-favorito-musica></span>'}
        </button>
    `;
}

function respostaConfirmada(favorita, musica = 50) {
    return { data: { musica_id: musica, favorita } };
}

function criarPedidoPendente() {
    let resolver;

    const promessa = new Promise((resolve) => {
        resolver = resolve;
    });

    return { promessa, resolver };
}

describe('GestorFavoritosMusicas', () => {
    let gestor;
    let pedido;
    let sucesso;
    let erro;
    let contentor;

    const botao = (seccao) => document.getElementById(`favorito-${seccao}`);

    beforeEach(() => {
        document.body.innerHTML = `
            <main>
                ${criarBotao(10)}
                ${criarBotao(20, 50, false, true)}
                ${criarBotao(30, 60, true)}
            </main>
        `;

        contentor = document.querySelector('main');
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
        gestor = new GestorFavoritosMusicas(contentor);
    }

    function verificarEstado(elemento, favorita) {
        expect(elemento.dataset.estadoFavorito).toBe(String(favorita));
        expect(elemento.getAttribute('aria-pressed')).toBe(String(favorita));
        expect(elemento.classList.contains('btn-primary')).toBe(favorita);
        expect(elemento.classList.contains('btn-secondary')).toBe(!favorita);
        expect(elemento.querySelector('i').classList.contains('bi-star-fill'))
            .toBe(favorita);
        expect(elemento.querySelector('i').classList.contains('bi-star'))
            .toBe(!favorita);
        expect(elemento.title).toBe(favorita
            ? 'Remover dos favoritos'
            : 'Adicionar aos favoritos');
        expect(elemento.disabled).toBe(false);
        expect(elemento.hasAttribute('aria-busy')).toBe(false);
    }

    it('ativa apenas os botoes com identidade, origem e estado validos', () => {
        contentor.insertAdjacentHTML('beforeend', criarBotao(40));
        contentor.insertAdjacentHTML('beforeend', criarBotao(41));
        contentor.insertAdjacentHTML('beforeend', criarBotao(42));
        contentor.insertAdjacentHTML('beforeend', criarBotao(43));
        contentor.insertAdjacentHTML('beforeend', criarBotao(44));
        botao(40).dataset.identificadorMusica = '9007199254740992';
        botao(41).dataset.enderecoFavorito = 'https://externo.invalid/musicas-favoritas/seccoes/41';
        botao(42).dataset.enderecoFavorito = '/musicas-favoritas/seccoes/99';
        botao(43).dataset.estadoFavorito = 'invalido';
        botao(44).dataset.identificadorSeccao = '0';

        iniciar();

        expect(botao(10).disabled).toBe(false);
        expect(botao(20).disabled).toBe(false);
        expect(botao(30).disabled).toBe(false);

        for (const seccao of [40, 41, 42, 43, 44]) {
            expect(botao(seccao).disabled).toBe(true);
        }

        expect(pedido).not.toHaveBeenCalled();
    });

    it('adiciona a musica com a origem clicada e sincroniza as representacoes', async () => {
        iniciar();
        pedido.mockResolvedValueOnce(respostaConfirmada(true));

        botao(20).querySelector('i').click();

        await vi.waitFor(() => expect(sucesso).toHaveBeenCalledOnce());

        expect(pedido).toHaveBeenCalledExactlyOnceWith(
            new URL('/musicas-favoritas/seccoes/20', window.location.href).href,
            { musica_id: 50, estado_desejado: true },
            { timeout: 15000 },
        );
        verificarEstado(botao(10), true);
        verificarEstado(botao(20), true);
        expect(botao(10).querySelector('span').textContent).toBe('Nos favoritos');
        expect(botao(20).querySelector('span')).toBeNull();
        expect(botao(10).getAttribute('aria-label')).toBe('Favoritos: Música 50');
        expect(botao(30).dataset.estadoFavorito).toBe('true');
        expect(erro).not.toHaveBeenCalled();
    });

    it('remove a musica atraves de outra representacao apos adicionar', async () => {
        iniciar();
        pedido.mockResolvedValueOnce(respostaConfirmada(true));
        pedido.mockResolvedValueOnce(respostaConfirmada(false));

        await gestor.alternar(botao(10));
        await gestor.alternar(botao(20));

        expect(pedido).toHaveBeenLastCalledWith(
            new URL('/musicas-favoritas/seccoes/20', window.location.href).href,
            { musica_id: 50, estado_desejado: false },
            { timeout: 15000 },
        );
        verificarEstado(botao(10), false);
        verificarEstado(botao(20), false);
        expect(botao(10).querySelector('span').textContent)
            .toBe('Adicionar aos favoritos');
        expect(sucesso).toHaveBeenLastCalledWith('Música removida dos favoritos.');
    });

    it('bloqueia pedidos concorrentes da mesma musica mas nao de outras', async () => {
        iniciar();
        const pendente = criarPedidoPendente();
        pedido.mockReturnValueOnce(pendente.promessa);
        pedido.mockResolvedValueOnce(respostaConfirmada(false, 60));

        const operacao = gestor.alternar(botao(10));

        for (const seccao of [10, 20]) {
            expect(botao(seccao).disabled).toBe(true);
            expect(botao(seccao).getAttribute('aria-busy')).toBe('true');
            expect(botao(seccao).dataset.estadoFavorito).toBe('false');
        }

        await gestor.alternar(botao(20));
        expect(pedido).toHaveBeenCalledTimes(1);

        await gestor.alternar(botao(30));
        verificarEstado(botao(30), false);
        expect(pedido).toHaveBeenCalledTimes(2);

        pendente.resolver(respostaConfirmada(true));
        await operacao;

        verificarEstado(botao(10), true);
        verificarEstado(botao(20), true);
    });

    it('sincroniza botoes introduzidos durante e depois do pedido', async () => {
        iniciar();
        const pendente = criarPedidoPendente();
        pedido.mockReturnValueOnce(pendente.promessa);

        const operacao = gestor.alternar(botao(10));

        contentor.insertAdjacentHTML('beforeend', criarBotao(40));
        await vi.waitFor(() => {
            expect(botao(40).getAttribute('aria-busy')).toBe('true');
        });
        expect(botao(40).disabled).toBe(true);

        pendente.resolver(respostaConfirmada(true));
        await operacao;
        verificarEstado(botao(40), true);

        contentor.insertAdjacentHTML('beforeend', criarBotao(41));
        await vi.waitFor(() => verificarEstado(botao(41), true));
        expect(pedido).toHaveBeenCalledTimes(1);
    });

    it('sincroniza os botoes restantes quando a origem clicada desaparece', async () => {
        iniciar();
        const pendente = criarPedidoPendente();
        pedido.mockReturnValueOnce(pendente.promessa);

        const operacao = gestor.alternar(botao(10));

        botao(10).remove();
        pendente.resolver(respostaConfirmada(true));
        await operacao;

        verificarEstado(botao(20), true);
    });

    function verificarEstadoIncerto(elemento) {
        expect(elemento.dataset.estadoFavorito).toBe('desconhecido');
        expect(elemento.hasAttribute('aria-pressed')).toBe(false);
        expect(elemento.hasAttribute('aria-busy')).toBe(false);
        expect(elemento.querySelector('i').classList.contains('bi-question-circle'))
            .toBe(true);
        expect(elemento.disabled).toBe(true);
    }

    it('bloqueia a musica quando falha a comunicacao e preserva as restantes', async () => {
        iniciar();
        pedido.mockRejectedValueOnce(new Error('Falha de comunicação.'));

        await gestor.alternar(botao(10));

        verificarEstadoIncerto(botao(10));
        verificarEstadoIncerto(botao(20));
        expect(botao(10).querySelector('span').textContent).toBe('Por confirmar');
        expect(botao(30).disabled).toBe(false);
        expect(erro).toHaveBeenCalledOnce();
        expect(sucesso).not.toHaveBeenCalled();

        await gestor.alternar(botao(20));
        expect(pedido).toHaveBeenCalledTimes(1);

        contentor.insertAdjacentHTML('beforeend', criarBotao(40));
        await vi.waitFor(() => verificarEstadoIncerto(botao(40)));
    });

    it.each([
        { musica_id: 51, favorita: true },
        { musica_id: 50, favorita: false },
        { musica_id: 50, favorita: 'true' },
        { musica_id: '50', favorita: true },
        null,
    ])('rejeita uma resposta que nao confirma a escrita: %j', async (data) => {
        iniciar();
        pedido.mockResolvedValueOnce({ data });

        await gestor.alternar(botao(10));

        verificarEstadoIncerto(botao(10));
        verificarEstadoIncerto(botao(20));
        expect(erro).toHaveBeenCalledOnce();
        expect(sucesso).not.toHaveBeenCalled();
    });

    it('ignora respostas tardias depois de destruir o gestor', async () => {
        iniciar();
        const pendente = criarPedidoPendente();
        pedido.mockReturnValueOnce(pendente.promessa);

        const operacao = gestor.alternar(botao(10));
        gestor.destruir();

        pendente.resolver(respostaConfirmada(true));
        await operacao;

        expect(botao(10).dataset.estadoFavorito).toBe('false');
        expect(botao(10).disabled).toBe(true);
        expect(botao(20).disabled).toBe(true);
        expect(sucesso).not.toHaveBeenCalled();
        expect(erro).not.toHaveBeenCalled();
    });
});

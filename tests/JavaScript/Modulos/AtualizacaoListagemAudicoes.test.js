import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import iniciarAtualizacaoListagemAudicoes
    from '../../../resources/js/modulos/AtualizacaoListagemAudicoes.js';

describe('atualização da listagem após audições', () => {
    let navegar;
    let cartao;
    let outroCartao;

    const iniciar = (filtro = 'parcial', aplicado = filtro) => {
        window.history.replaceState(
            {},
            '',
            '/?vista=completa&pesquisa=metal&ordenar_por=data'
            + '&filtro_estado_audicao=' + filtro
            + '&page=3#cartao-1',
        );

        if (aplicado !== null) {
            document.querySelector('[data-listagem-metal-thursdays]')
                .dataset.estadoAudicaoAplicado = aplicado;
        }

        iniciarAtualizacaoListagemAudicoes({navegar});
    };

    const emitir = (estado, elemento = cartao) => {
        elemento.dispatchEvent(new CustomEvent(
            'metalthursday:audicao-atualizada',
            {
                bubbles: true,
                detail: {
                    estadoPublicacao: estado,
                },
            },
        ));
    };

    const obterAviso = () => document.querySelector(
        '[data-aviso-atualizacao-audicoes]',
    );

    const aguardar = () => Promise.resolve();

    beforeEach(() => {
        document.body.innerHTML = `
            <main data-listagem-metal-thursdays>
                <form id="formulario-filtros-ordenacao">
                    <input name="pesquisa" value="metal">
                </form>
                <div>
                    <p id="resumo-resultados-arquivo"></p>
                </div>
                <article id="cartao-1" class="cartao-metal-thursday">
                    <textarea></textarea>
                    <button id="audicao"></button>
                </article>
                <article id="cartao-2" class="cartao-metal-thursday">
                    <button id="outra-audicao"></button>
                </article>
            </main>
        `;

        navegar = vi.fn();
        cartao = document.querySelector('#cartao-1');
        outroCartao = document.querySelector('#cartao-2');
    });

    afterEach(() => {
        document.body.innerHTML = '';
        window.history.replaceState({}, '', '/');
    });

    it('utiliza o estado aplicado pelo servidor em vez do URL', async () => {
        iniciar('ouvidas', 'parcial');

        emitir('ouvidas');

        await aguardar();

        expect(navegar).toHaveBeenCalledTimes(1);
    });

    it('não atualiza quando o servidor rejeita o filtro', async () => {
        iniciar('parcial', null);

        emitir('ouvidas');

        await aguardar();

        expect(navegar).not.toHaveBeenCalled();
        expect(obterAviso()).toBeNull();
    });

    it('protege diálogos SweetAlert2 sem bloquear notificações temporárias', async () => {
        iniciar();

        const dialogo = document.createElement('div');

        dialogo.className = 'swal2-popup swal2-modal';
        document.body.append(dialogo);

        emitir('ouvidas');

        await aguardar();

        expect(navegar).not.toHaveBeenCalled();
        expect(obterAviso()).not.toBeNull();

        obterAviso().querySelector('button').click();

        expect(navegar).not.toHaveBeenCalled();

        dialogo.className = 'swal2-popup swal2-toast';

        obterAviso().querySelector('button').click();

        expect(navegar).toHaveBeenCalledTimes(1);
    });

    it('mantém a listagem quando o estado corresponde ao filtro', async () => {
        iniciar();

        emitir('parcial');

        await aguardar();

        expect(navegar).not.toHaveBeenCalled();
        expect(obterAviso()).toBeNull();
    });

    it('atualiza resultados preservando os parâmetros aplicados', async () => {
        iniciar();

        emitir('ouvidas');

        await aguardar();

        expect(navegar).toHaveBeenCalledTimes(1);

        const destino = new URL(navegar.mock.calls[0][0]);

        expect(destino.searchParams.get('vista')).toBe('completa');
        expect(destino.searchParams.get('pesquisa')).toBe('metal');
        expect(destino.searchParams.get('ordenar_por')).toBe('data');
        expect(destino.searchParams.get('filtro_estado_audicao'))
            .toBe('parcial');

        expect(destino.searchParams.has('page')).toBe(false);
        expect(destino.hash).toBe('');
    });

    it('não atualiza quando o filtro está inativo', async () => {
        iniciar('todas');

        emitir('ouvidas');

        await aguardar();

        expect(navegar).not.toHaveBeenCalled();
        expect(obterAviso()).toBeNull();
    });

    it('não atualiza perante um estado desconhecido', async () => {
        iniciar();

        emitir('desconhecido');

        await aguardar();

        expect(navegar).not.toHaveBeenCalled();
    });

    it('aguarda a reposição dos controlos da interação concluída', async () => {
        iniciar();

        const botao = document.querySelector('#audicao');

        botao.setAttribute('aria-busy', 'true');

        emitir('ouvidas');

        botao.removeAttribute('aria-busy');

        await aguardar();

        expect(navegar).toHaveBeenCalledTimes(1);
    });

    it('não interrompe outro pedido em curso', async () => {
        iniciar();

        const botao = document.querySelector('#outra-audicao');

        botao.setAttribute('aria-busy', 'true');

        emitir('ouvidas');

        await aguardar();

        expect(navegar).not.toHaveBeenCalled();
        expect(obterAviso()).not.toBeNull();

        obterAviso().querySelector('button').click();

        expect(navegar).not.toHaveBeenCalled();

        botao.removeAttribute('aria-busy');

        obterAviso().querySelector('button').click();

        expect(navegar).toHaveBeenCalledTimes(1);
    });

    it('preserva comentários ainda não submetidos', async () => {
        iniciar();

        const campo = cartao.querySelector('textarea');

        campo.value = 'Comentário por publicar';

        emitir('ouvidas');

        await aguardar();

        expect(navegar).not.toHaveBeenCalled();

        obterAviso().querySelector('button').click();

        expect(campo.value).toBe('Comentário por publicar');
        expect(navegar).not.toHaveBeenCalled();

        campo.value = '';

        obterAviso().querySelector('button').click();

        expect(navegar).toHaveBeenCalledTimes(1);
    });

    it('preserva alterações aos filtros ainda não aplicadas', async () => {
        iniciar();

        const campo = document.querySelector('[name="pesquisa"]');

        campo.value = 'outra pesquisa';

        emitir('ouvidas');

        await aguardar();

        expect(navegar).not.toHaveBeenCalled();
        expect(obterAviso()).not.toBeNull();
        expect(campo.value).toBe('outra pesquisa');
    });

    it('preserva um modal de avaliação aberto', async () => {
        iniciar();

        const modal = document.createElement('div');

        modal.className = 'modal show';
        document.body.append(modal);

        emitir('ouvidas');

        await aguardar();

        expect(navegar).not.toHaveBeenCalled();
        expect(obterAviso()).not.toBeNull();
    });

    it('evita navegações duplicadas perante vários eventos', async () => {
        iniciar();

        emitir('ouvidas');
        emitir('por_ouvir', outroCartao);

        await aguardar();

        expect(navegar).toHaveBeenCalledTimes(1);
    });

    it('remove o aviso quando a publicação volta a corresponder', async () => {
        iniciar();

        cartao.querySelector('textarea').value = 'Comentário';

        emitir('ouvidas');

        await aguardar();

        expect(obterAviso()).not.toBeNull();

        emitir('parcial');

        expect(obterAviso()).toBeNull();
        expect(navegar).not.toHaveBeenCalled();
    });
});

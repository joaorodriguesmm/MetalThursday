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

import {
    iniciarOperacaoGuardados,
    iniciarOperacaoAudicaoOuEliminacao,
} from '../../../resources/js/modulos/CoordenadorOperacoesAudicao.js';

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

    it('aplica os filtros selecionados quando os resultados mudam', async () => {
        const formulario = document.getElementById(
            'formulario-filtros-ordenacao',
        );

        formulario.insertAdjacentHTML('beforeend', `
            <input name="vista" value="completa">
            <input name="ordenar_por" value="data">
            <select name="filtro_estado_audicao">
                <option value="parcial" selected>Parcialmente ouvidas</option>
                <option value="ouvidas">Ouvidas</option>
            </select>
        `);

        iniciar();

        const pesquisa = formulario.querySelector('[name="pesquisa"]');
        const estado = formulario.querySelector(
            '[name="filtro_estado_audicao"]',
        );

        pesquisa.value = 'outra pesquisa';
        estado.value = 'ouvidas';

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
            emitir('ouvidas');

            await aguardar();

            expect(submeter).toHaveBeenCalledTimes(1);
            expect(navegar).not.toHaveBeenCalled();
            expect(obterAviso()).toBeNull();

            expect(dadosSubmetidos.get('pesquisa'))
                .toBe('outra pesquisa');

            expect(dadosSubmetidos.get('filtro_estado_audicao'))
                .toBe('ouvidas');

            expect(dadosSubmetidos.get('vista')).toBe('completa');
            expect(dadosSubmetidos.get('ordenar_por')).toBe('data');
            expect(dadosSubmetidos.has('page')).toBe(false);
        } finally {
            submeter.mockRestore();
        }
    });

    it.each([
        'inválida',
        'cancelada',
    ])('permite repetir uma submissão %s dos filtros', async (tipo) => {
        iniciar();

        const formulario = document.getElementById(
            'formulario-filtros-ordenacao',
        );

        formulario.querySelector('[name="pesquisa"]')
            .value = 'nova pesquisa';

        const submeter = vi.spyOn(formulario, 'requestSubmit')
            .mockImplementation(() => {
                formulario.dispatchEvent(new Event('submit', {
                    bubbles: true,
                    cancelable: true,
                }));
            });

        if (tipo === 'inválida') {
            submeter.mockImplementationOnce(() => {});
        } else {
            formulario.addEventListener(
                'submit',
                (evento) => evento.preventDefault(),
                {once: true},
            );
        }

        try {
            emitir('ouvidas');

            await aguardar();

            expect(submeter).toHaveBeenCalledTimes(1);
            expect(navegar).not.toHaveBeenCalled();
            expect(obterAviso()).not.toBeNull();

            expect(obterAviso().textContent)
                .toContain('Não foi possível aplicar os filtros');

            obterAviso().querySelector('button').click();

            expect(submeter).toHaveBeenCalledTimes(2);
            expect(navegar).not.toHaveBeenCalled();
            expect(obterAviso()).toBeNull();

            emitir('ouvidas');

            await aguardar();

            expect(submeter).toHaveBeenCalledTimes(2);
        } finally {
            submeter.mockRestore();
        }
    });

    it('não aplica filtros sem alterações nos resultados', async () => {
        iniciar();

        const formulario = document.getElementById(
            'formulario-filtros-ordenacao',
        );

        formulario.querySelector('[name="pesquisa"]')
            .value = 'nova pesquisa';

        const submeter = vi.spyOn(formulario, 'requestSubmit')
            .mockImplementation(() => {});

        try {
            emitir('parcial');

            await aguardar();

            expect(submeter).not.toHaveBeenCalled();
            expect(navegar).not.toHaveBeenCalled();
            expect(obterAviso()).toBeNull();
        } finally {
            submeter.mockRestore();
        }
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

describe('atualização da listagem após alterações dos guardados', () => {
    let navegar;
    let destruir;
    let contentor;

    const iniciar = ({
        vista = 'completa',
        guardados = '',
        conteudos = '',
        audicao = '',
    } = {}) => {
        contentor.dataset.vistaAplicada = vista;
        contentor.dataset.guardadosAplicado = guardados;
        contentor.dataset.conteudosGuardadosAplicado = conteudos;
        contentor.dataset.estadoAudicaoAplicado = audicao;

        window.history.replaceState(
            {},
            '',
            '/?vista=' + vista
            + '&pesquisa=metal&ordenar_por=data'
            + '&filtro_guardados=' + guardados
            + '&page=3#cartao-1',
        );

        destruir = iniciarAtualizacaoListagemAudicoes({navegar});
    };

    const estado = (
        tipo,
        guardado = false,
        identificador = 15,
    ) => ({
        tipo_conteudo: tipo,
        identificador_conteudo: identificador,
        guardado_para_ouvir_mais_tarde: guardado,
    });

    const emitir = (...estados) => {
        document.body.dispatchEvent(new CustomEvent(
            'metalthursday:guardados-atualizados',
            {
                bubbles: true,
                detail: {estados},
            },
        ));
    };

    const emitirAudicao = (estadoPublicacao) => {
        document.querySelector('.cartao-metal-thursday')
            .dispatchEvent(new CustomEvent(
                'metalthursday:audicao-atualizada',
                {
                    bubbles: true,
                    detail: {estadoPublicacao},
                },
            ));
    };

    const obterAviso = () => document.querySelector(
        '[data-aviso-atualizacao-audicoes]',
    );

    beforeEach(() => {
        document.body.innerHTML = `
            <main data-listagem-metal-thursdays>
                <form id="formulario-filtros-ordenacao">
                    <input name="pesquisa" value="metal">
                </form>
                <div>
                    <p id="resumo-resultados-arquivo"></p>
                </div>
                <article class="cartao-metal-thursday">
                    <textarea></textarea>
                    <button id="operacao"></button>
                </article>
            </main>
        `;

        contentor = document.querySelector(
            '[data-listagem-metal-thursdays]',
        );

        navegar = vi.fn();
        destruir = undefined;
    });

    afterEach(() => {
        destruir?.();
        document.body.replaceChildren();
        window.history.replaceState({}, '', '/');
    });

    it.each([
        ['completa', 'sim', '', 'metal_thursday', true],
        ['completa', 'nao', '', 'metal_thursday', true],
        ['completa', 'sim', '', 'musica', false],
        ['completa', 'nao', '', 'lancamento', false],
        ['completa', '', 'sim', 'musica', true],
        ['completa', '', 'nao', 'lancamento', true],
        ['completa', '', 'sim', 'metal_thursday', false],
        ['simplificada', 'sim', '', 'musica', true],
        ['simplificada', 'nao', '', 'lancamento', true],
        ['simplificada', 'sim', '', 'metal_thursday', false],
        ['simplificada', '', 'sim', 'musica', false],
        ['completa', '', '', 'musica', false],
        ['completa', 'invalido', '', 'metal_thursday', false],
    ])(
        'avalia relevância em %s com %s / %s e tipo %s: %s',
        async (vista, guardados, conteudos, tipo, relevante) => {
            iniciar({vista, guardados, conteudos});

            emitir(estado(tipo));

            await Promise.resolve();

            expect(navegar).toHaveBeenCalledTimes(
                relevante ? 1 : 0,
            );
        },
    );

    it('considera alterações a identidades fora da página atual', async () => {
        iniciar({guardados: 'sim'});

        emitir(estado('metal_thursday', false, 999));

        await Promise.resolve();

        expect(navegar).toHaveBeenCalledTimes(1);

        const destino = new URL(navegar.mock.calls[0][0]);

        expect(destino.searchParams.get('vista')).toBe('completa');
        expect(destino.searchParams.get('pesquisa')).toBe('metal');
        expect(destino.searchParams.get('ordenar_por')).toBe('data');
        expect(destino.searchParams.get('filtro_guardados')).toBe('sim');
        expect(destino.searchParams.has('page')).toBe(false);
        expect(destino.hash).toBe('');
    });

    it('rejeita integralmente eventos inválidos ou duplicados', async () => {
        iniciar({guardados: 'sim'});

        emitir();
        emitir(estado('metal_thursday'), null);
        emitir(estado('metal_thursday', 'false'));
        emitir(estado('metal_thursday', false, 0));
        emitir(estado('metal_thursday'), estado('metal_thursday'));
        emitir(estado('metal_thursday'), estado('desconhecido'));

        await Promise.resolve();

        expect(navegar).not.toHaveBeenCalled();
        expect(obterAviso()).toBeNull();
    });

    it('coordena audições e guardados numa única navegação', async () => {
        iniciar({
            guardados: 'sim',
            conteudos: 'sim',
            audicao: 'parcial',
        });

        emitir(estado('metal_thursday'), estado('musica'));
        emitirAudicao('ouvidas');
        emitir(estado('lancamento'));

        await Promise.resolve();

        expect(navegar).toHaveBeenCalledTimes(1);
    });

    it('preserva comentários e operações em curso', async () => {
        iniciar({guardados: 'sim'});

        const campo = document.querySelector('textarea');
        const botao = document.querySelector('#operacao');

        campo.value = 'Comentário por submeter';
        botao.setAttribute('aria-busy', 'true');

        emitir(estado('metal_thursday'));

        await Promise.resolve();

        expect(navegar).not.toHaveBeenCalled();
        expect(obterAviso()).not.toBeNull();

        obterAviso().querySelector('button').click();

        expect(navegar).not.toHaveBeenCalled();
        expect(campo.value).toBe('Comentário por submeter');

        campo.value = '';

        obterAviso().querySelector('button').click();

        expect(navegar).not.toHaveBeenCalled();

        botao.removeAttribute('aria-busy');

        obterAviso().querySelector('button').click();

        expect(navegar).toHaveBeenCalledTimes(1);
    });

    it('mantém a atualização pendente se a audição voltar ao estado inicial', async () => {
        iniciar({
            guardados: 'sim',
            audicao: 'parcial',
        });

        document.querySelector('textarea').value = 'Comentário';

        emitirAudicao('ouvidas');
        emitir(estado('metal_thursday'));

        await Promise.resolve();

        expect(obterAviso()).not.toBeNull();

        emitirAudicao('parcial');

        expect(obterAviso()).not.toBeNull();
        expect(navegar).not.toHaveBeenCalled();
    });

    it.each([
        ['guardados', iniciarOperacaoGuardados],
        ['audições ou eliminações', iniciarOperacaoAudicaoOuEliminacao],
    ])(
        'protege operações de %s mesmo sem controlos ocupados no DOM',
        async (_tipo, iniciarOperacao) => {
            iniciar({guardados: 'sim'});

            const libertar = iniciarOperacao();

            expect(libertar).toBeTypeOf('function');

            try {
                expect(document.querySelector('[aria-busy="true"]'))
                    .toBeNull();

                emitir(estado('metal_thursday'));

                await Promise.resolve();

                expect(navegar).not.toHaveBeenCalled();
                expect(obterAviso()).not.toBeNull();

                obterAviso().querySelector('button').click();

                expect(navegar).not.toHaveBeenCalled();
            } finally {
                libertar();
            }

            obterAviso().querySelector('button').click();

            expect(navegar).toHaveBeenCalledTimes(1);
        },
    );

    it('aguarda a conclusão de todas as operações de guardados', async () => {
        iniciar({guardados: 'sim'});

        const libertarPrimeira = iniciarOperacaoGuardados();
        const libertarSegunda = iniciarOperacaoGuardados();

        try {
            emitir(estado('metal_thursday'));

            await Promise.resolve();

            expect(navegar).not.toHaveBeenCalled();
            expect(obterAviso()).not.toBeNull();

            libertarPrimeira();

            obterAviso().querySelector('button').click();

            expect(navegar).not.toHaveBeenCalled();
        } finally {
            libertarPrimeira();
            libertarSegunda();
        }

        obterAviso().querySelector('button').click();

        expect(navegar).toHaveBeenCalledTimes(1);
    });

    it('não atualiza depois de desativar o mecanismo', async () => {
        iniciar({guardados: 'sim'});

        emitir(estado('metal_thursday'));

        destruir();

        await Promise.resolve();

        expect(navegar).not.toHaveBeenCalled();
    });
});

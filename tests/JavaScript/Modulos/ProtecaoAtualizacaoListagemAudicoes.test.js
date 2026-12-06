import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import GestorAlertas
    from '../../../resources/js/modulos/GestorAlertas.js';

import GestorFiltrosDinamicos
    from '../../../resources/js/modulos/GestorFiltrosDinamicos.js';

import iniciarAtualizacaoListagemAudicoes
    from '../../../resources/js/modulos/AtualizacaoListagemAudicoes.js';

const {fire} = vi.hoisted(() => ({
    fire: vi.fn(),
}));

vi.mock('sweetalert2/dist/sweetalert2.esm.js', () => ({
    default: {
        mixin: () => ({fire}),
    },
}));

describe('proteção assíncrona da atualização de audições', () => {
    let navegar;

    const emitir = () => {
        document.querySelector('.cartao-metal-thursday')
            .dispatchEvent(new CustomEvent(
                'metalthursday:audicao-atualizada',
                {
                    bubbles: true,
                    detail: {
                        estadoPublicacao: 'ouvidas',
                    },
                },
            ));
    };

    const obterAviso = () => document.querySelector(
        '[data-aviso-atualizacao-audicoes]',
    );

    const iniciarFiltros = () => new GestorFiltrosDinamicos({
        seletorListaFiltros: '#seletor-adicionar-filtro',
        seletorContentorFiltros: '#area-filtros-ativos',
        dadosFiltros: {
            estados_audicao: [
                {identificador: 'parcial', nome: 'Parcialmente ouvidas'},
                {identificador: 'ouvidas', nome: 'Ouvidas'},
            ],
        },
        filtrosDisponiveis: {
            estado_audicao: {
                parametro: 'estado_audicao',
                rotulo: 'Estado de audição',
                tipo: 'selecao',
                chaveDados: 'estados_audicao',
            },
        },
    });

    beforeEach(() => {
        navegar = vi.fn();

        window.history.replaceState(
            {},
            '',
            '/?filtro_estado_audicao=parcial',
        );

        document.body.innerHTML = `
            <main
                data-listagem-metal-thursdays
                data-estado-audicao-aplicado="parcial"
            >
                <form id="formulario-filtros-ordenacao">
                    <select id="seletor-adicionar-filtro"></select>
                    <div id="area-filtros-ativos"></div>
                </form>
                <div>
                    <p id="resumo-resultados-arquivo"></p>
                </div>
                <article class="cartao-metal-thursday"></article>
            </main>
        `;
    });

    afterEach(() => {
        vi.restoreAllMocks();
        fire.mockReset();

        document.body.innerHTML = '';

        window.history.replaceState({}, '', '/');
    });

    it('protege uma confirmação antes de ser apresentada', async () => {
        let resolver;

        fire.mockReturnValue(new Promise((resolve) => {
            resolver = resolve;
        }));

        iniciarAtualizacaoListagemAudicoes({navegar});

        const confirmacao = GestorAlertas.confirmar({
            mensagem: 'Confirmar eliminação?',
        });

        expect(GestorAlertas.existemDialogosPendentes()).toBe(true);

        emitir();

        await Promise.resolve();

        expect(navegar).not.toHaveBeenCalled();
        expect(obterAviso()).not.toBeNull();

        await vi.waitFor(() => {
            expect(fire).toHaveBeenCalledTimes(1);
        });

        await GestorAlertas.mostrarSucesso('Audição registada');

        expect(fire).toHaveBeenCalledTimes(1);

        resolver({isConfirmed: false});

        expect(await confirmacao).toBe(false);

        expect(GestorAlertas.existemDialogosPendentes()).toBe(false);

        obterAviso().querySelector('button').click();

        expect(navegar).toHaveBeenCalledTimes(1);
    });

    it('liberta a proteção quando falha um diálogo', async () => {
        vi.spyOn(window, 'alert').mockImplementation(() => {});

        fire.mockRejectedValue(new Error('Falha simulada'));

        const operacao = GestorAlertas.mostrarErro('Erro simulado');

        expect(GestorAlertas.existemDialogosPendentes()).toBe(true);

        await operacao;

        expect(window.alert).toHaveBeenCalledTimes(1);

        expect(GestorAlertas.existemDialogosPendentes()).toBe(false);
    });

    it('protege o carregamento real do Tom Select', async () => {
        let resolver;

        const carregamento = new Promise((resolve) => {
            resolver = resolve;
        });

        const carregarOriginal =
            GestorFiltrosDinamicos.prototype.carregarTomSelect;

        vi.spyOn(
            GestorFiltrosDinamicos.prototype,
            'carregarTomSelect',
        ).mockImplementation(function () {
            return carregamento.then(() => carregarOriginal.call(this));
        });

        iniciarFiltros();

        const campo = document.querySelector(
            '[name="filtro_estado_audicao"]',
        );

        expect(campo.value).toBe('parcial');
        expect(campo.hasAttribute(
            'data-inicializacao-filtro-pendente',
        )).toBe(true);

        iniciarAtualizacaoListagemAudicoes({navegar});

        emitir();

        await Promise.resolve();

        expect(navegar).not.toHaveBeenCalled();
        expect(obterAviso()).not.toBeNull();

        resolver();

        await vi.waitFor(() => {
            expect(campo.tomselect).toBeTruthy();

            expect(campo.hasAttribute(
                'data-inicializacao-filtro-pendente',
            )).toBe(false);
        });

        expect(campo.value).toBe('parcial');

        obterAviso().querySelector('button').click();

        expect(navegar).toHaveBeenCalledTimes(1);

        campo.tomselect.destroy();
    }, 15000);

    it('liberta a proteção após recuperar a seleção nativa', async () => {
        let rejeitar;

        const carregamento = new Promise((resolve, reject) => {
            rejeitar = reject;
        });

        vi.spyOn(
            GestorFiltrosDinamicos.prototype,
            'carregarTomSelect',
        ).mockReturnValue(carregamento);

        iniciarFiltros();

        iniciarAtualizacaoListagemAudicoes({navegar});

        emitir();

        await Promise.resolve();

        expect(navegar).not.toHaveBeenCalled();

        rejeitar(new Error('Falha simulada'));

        const campo = document.querySelector(
            '[name="filtro_estado_audicao"]',
        );

        await vi.waitFor(() => {
            expect(campo.hasAttribute(
                'data-inicializacao-filtro-pendente',
            )).toBe(false);
        });

        expect(campo.value).toBe('parcial');

        obterAviso().querySelector('button').click();

        expect(navegar).toHaveBeenCalledTimes(1);
    });
});

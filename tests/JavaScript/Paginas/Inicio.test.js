import Tooltip from 'bootstrap/js/dist/tooltip';

import {
    afterEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

const prepararPagina = async (vista = 'completa') => {
    document.body.innerHTML = `
        <script
            id="configuracao-listagem-metal-thursday"
            type="application/json"
        >
            {
                "dadosFiltros": {},
                "filtrosDisponiveis": {},
                "vistas": {
                    "completa": "completa",
                    "simplificada": "simplificada"
                }
            }
        </script>

        <main
            data-listagem-metal-thursdays
            data-estado-audicao-aplicado="parcial"
        >
        <form id="formulario-filtros-ordenacao">
            <input
                id="campo-tipo-vista"
                type="hidden"
                value="${vista}"
            >
        </form>

        <select id="seletor-adicionar-filtro"></select>

        <div id="area-filtros-ativos"></div>

        <button
            id="botao-alternar-vista"
            type="button"
        >
            Alternar
        </button>
        <div>
            <p id="resumo-resultados-arquivo"></p>
        </div>
        <article class="cartao-metal-thursday">
            <textarea></textarea>
        </article>
        </main>
    `;

    vi.resetModules();

    await import(
        '../../../resources/js/paginas/inicio.js'
    );

    document.dispatchEvent(
        new Event(
            'DOMContentLoaded',
        ),
    );
};

const adicionarTooltip = (
    identificador,
    titulo,
) => {
    const botao =
        document.createElement(
            'button',
        );

    botao.id =
        identificador;

    botao.type =
        'button';

    botao.dataset.bsToggle =
        'tooltip';

    botao.dataset.bsHtml =
        'true';

    botao.dataset.bsTitle =
        titulo;

    document.body.append(
        botao,
    );

    return botao;
};

const esperarInicializacaoDelegada =
    async () => {
        await vi.waitFor(
            () => {
                expect(
                    Tooltip.getInstance(
                        document.body,
                    ),
                ).toBeInstanceOf(
                    Tooltip,
                );
            },
        );
    };

afterEach(
    () => {
        document
            .querySelectorAll(
                '[data-bs-toggle="tooltip"]',
            )
            .forEach(
                (elemento) => {
                    if (
                        elemento
                        instanceof HTMLElement
                    ) {
                        Tooltip
                            .getInstance(
                                elemento,
                            )
                            ?.dispose();
                    }
                },
            );

        Tooltip
            .getInstance(
                document.body,
            )
            ?.dispose();

        document.body.replaceChildren();

        vi.restoreAllMocks();
    },
);

describe(
    'página inicial',
    () => {
        it(
            'carrega os tooltips no primeiro foco e reproduz a interação',
            async () => {
                await prepararPagina();

                const botao =
                    adicionarTooltip(
                        'tooltip-focus',
                        'Utilizador A<br>Utilizador B',
                    );

                expect(
                    Tooltip.getInstance(
                        document.body,
                    ),
                ).toBeNull();

                expect(
                    Tooltip.getInstance(
                        botao,
                    ),
                ).toBeNull();

                botao.focus();

                await vi.waitFor(
                    () => {
                        expect(
                            Tooltip.getInstance(
                                botao,
                            ),
                        ).toBeInstanceOf(
                            Tooltip,
                        );
                    },
                );

                await vi.waitFor(
                    () => {
                        expect(
                            document.querySelector(
                                '.tooltip-inner',
                            )?.innerHTML,
                        ).toBe(
                            'Utilizador A<br>Utilizador B',
                        );
                    },
                );
            },
        );

        it(
            'carrega os tooltips no primeiro hover e reproduz a interação',
            async () => {
                await prepararPagina();

                const botao =
                    adicionarTooltip(
                        'tooltip-hover',
                        'Utilizador C<br>Utilizador D',
                    );

                const matchesOriginal =
                    botao.matches.bind(
                        botao,
                    );

                vi.spyOn(
                    botao,
                    'matches',
                ).mockImplementation(
                    (seletor) =>
                        seletor === ':hover'
                            ? true
                            : matchesOriginal(
                                seletor,
                            ),
                );

                botao.dispatchEvent(
                    new MouseEvent(
                        'mouseover',
                        {
                            bubbles:
                                true,

                            relatedTarget:
                                null,
                        },
                    ),
                );

                await vi.waitFor(
                    () => {
                        expect(
                            Tooltip.getInstance(
                                botao,
                            ),
                        ).toBeInstanceOf(
                            Tooltip,
                        );
                    },
                );

                await vi.waitFor(
                    () => {
                        expect(
                            document.querySelector(
                                '.tooltip-inner',
                            )?.innerHTML,
                        ).toBe(
                            'Utilizador C<br>Utilizador D',
                        );
                    },
                );
            },
        );

        it(
            'não apresenta um tooltip atrasado se o foco desaparecer durante o carregamento',
            async () => {
                await prepararPagina();

                const botao =
                    adicionarTooltip(
                        'tooltip-foco-perdido',
                        'Tooltip atrasado',
                    );

                botao.focus();
                botao.blur();

                await esperarInicializacaoDelegada();

                expect(
                    Tooltip.getInstance(
                        botao,
                    ),
                ).toBeNull();

                expect(
                    document.querySelector(
                        '.tooltip',
                    ),
                ).toBeNull();
            },
        );
    },
);

it('integra a atualização de audições sem perder comentários', async () => {
    await prepararPagina();

    const cartao = document.querySelector('.cartao-metal-thursday');
    const campo = cartao.querySelector('textarea');

    campo.value = 'Comentário por submeter';

    cartao.dispatchEvent(new CustomEvent(
        'metalthursday:audicao-atualizada',
        {
            bubbles: true,
            detail: {
                estadoPublicacao: 'ouvidas',
            },
        },
    ));

    await vi.waitFor(() => {
        expect(document.querySelector(
            '[data-aviso-atualizacao-audicoes]',
        )).not.toBeNull();
    });

    expect(campo.value).toBe('Comentário por submeter');

    const aviso = document.querySelector(
        '[data-aviso-atualizacao-audicoes]',
    );

    aviso.querySelector('button').click();

    expect(aviso.querySelector('[role="status"]').textContent)
        .toContain('Ainda não foi possível atualizar a listagem.');

    expect(campo.value).toBe('Comentário por submeter');
});

it.each(['completa', 'simplificada'])('preserva guardados na mesma vista e remove-os ao alternar de %s', async (vista) => {
    await prepararPagina(vista);

    const formulario = document.querySelector(
        '#formulario-filtros-ordenacao',
    );

    const campoVista = document.querySelector(
        '#campo-tipo-vista',
    );

    const vistaInicial = campoVista.value;

    campoVista.name = 'vista';

    formulario.insertAdjacentHTML(
        'beforeend',
        '<input name="filtro_guardados" value="sim">'
        + '<input name="filtro_conteudos_guardados" value="nao">'
        + '<input name="filtro_autoria_utilizador" value="sim">'
        + '<input name="pesquisa" value="metal">',
    );

    const recolherDados = () => {
        const dados = new FormData(formulario);
        const evento = new Event('formdata');

        Object.defineProperty(evento, 'formData', {
            value: dados,
        });

        formulario.dispatchEvent(evento);

        return dados;
    };

    const dadosIniciais = recolherDados();

    expect(dadosIniciais.get('vista')).toBe(vistaInicial);
    expect(dadosIniciais.get('filtro_guardados')).toBe('sim');

    expect(dadosIniciais.get('filtro_conteudos_guardados'))
        .toBe(vistaInicial === 'completa' ? 'nao' : null);

    let dadosAlternados;

    const submeter = vi.spyOn(
        formulario,
        'requestSubmit',
    ).mockImplementation(() => {
        dadosAlternados = recolherDados();
    });

    document.querySelector('#botao-alternar-vista').click();

    expect(submeter).toHaveBeenCalledTimes(1);

    expect(dadosAlternados.get('vista')).toBe(
        vistaInicial === 'completa' ? 'simplificada' : 'completa',
    );

    expect(dadosAlternados.has('filtro_guardados')).toBe(false);
    expect(dadosAlternados.has('filtro_conteudos_guardados')).toBe(false);
    expect(dadosAlternados.get('filtro_autoria_utilizador')).toBe('sim');
    expect(dadosAlternados.get('pesquisa')).toBe('metal');

    submeter.mockRestore();
});

it.each([
    ['completa', 'simplificada', 'filtro_estado_audicao', 'filtro_audicao'],
    ['simplificada', 'completa', 'filtro_audicao', 'filtro_estado_audicao'],
])(
    'remove o filtro incompatível ao alternar de %s para %s',
    async (vista, destino, removido, preservado) => {
        await prepararPagina();

        const formulario = document.querySelector(
            '#formulario-filtros-ordenacao',
        );

        const campoVista = document.querySelector(
            '#campo-tipo-vista',
        );

        campoVista.name = 'vista';
        campoVista.value = vista;

        formulario.insertAdjacentHTML('beforeend', `
            <input name="filtro_estado_audicao" value="parcial">
            <input name="filtro_audicao" value="nao">
            <input name="filtro_autoria_utilizador" value="sim">
            <input name="pesquisa" value="metal">
            <input name="ordenar_por" value="data">
        `);

        let dados;

        const submeter = vi.spyOn(
            formulario,
            'requestSubmit',
        ).mockImplementation(() => {
            dados = new FormData(formulario);

            const evento = new Event('formdata');

            Object.defineProperty(evento, 'formData', {
                value: dados,
            });

            formulario.dispatchEvent(evento);
        });

        document.querySelector('#botao-alternar-vista').click();

        expect(submeter).toHaveBeenCalledTimes(1);
        expect(dados.get('vista')).toBe(destino);
        expect(dados.has(removido)).toBe(false);
        expect(dados.has(preservado)).toBe(true);
        expect(dados.get('filtro_autoria_utilizador')).toBe('sim');
        expect(dados.get('pesquisa')).toBe('metal');
        expect(dados.get('ordenar_por')).toBe('data');
    },
);

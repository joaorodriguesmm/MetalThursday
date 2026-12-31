import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

function prepararDados(...argumentos) {
    return JSON.parse(execFileSync('php', [
        'tests/Support/Processos/PrepararFavoritosMusicas.php',
        ...argumentos,
    ], {
        encoding: 'utf8',
        timeout: 60000,
    }));
}

async function autenticar(page, email) {
    await page.goto('/entrar');

    await page.getByLabel('E-mail *', { exact: true }).fill(email);
    await page.getByLabel('Palavra-passe *', { exact: true })
        .fill('PalavraPasse#2026');

    await page.getByRole('button', {
        name: 'Iniciar sessão',
        exact: true,
    }).click();

    await expect(page).toHaveURL(/\/condicoes-de-participacao$/u);

    const termos = page.locator('input[name="aceitou_termos_e_normas"]');
    const idade = page.locator('input[name="confirmou_idade_minima"]');

    await expect(termos).not.toBeChecked();
    await expect(idade).not.toBeChecked();

    await termos.check();
    await idade.check();

    await page.getByRole('button', {
        name: 'Aceitar e continuar',
        exact: true,
    }).click();

    await expect(page).not.toHaveURL(/\/condicoes-de-participacao$/u);
}

function obterBotao(page, musica, seccao = null) {
    const origem = seccao === null
        ? ''
        : `[data-identificador-seccao="${seccao}"]`;

    return page.locator(
        `button[data-botao-favorito-musica][data-identificador-musica="${musica}"]${origem}`,
    );
}

async function verificarEstado(botao, favorita) {
    await expect(botao).toBeEnabled();
    await expect(botao).toHaveAttribute('aria-pressed', String(favorita));
    await expect(botao).toHaveAttribute('data-estado-favorito', String(favorita));

    await expect(botao.locator('[data-icone-favorito-musica]'))
        .toHaveClass(favorita ? /(?:^|\s)bi-star-fill(?:\s|$)/u : /(?:^|\s)bi-star(?:\s|$)/u);

    await expect(botao).toHaveClass(favorita ? /\bbtn-primary\b/u : /\bbtn-secondary\b/u);
}

async function filtrarEdicao(page, edicao) {
    await page.getByLabel('Edição', { exact: true })
        .selectOption(String(edicao));

    await page.getByRole('button', {
        name: 'Aplicar',
        exact: true,
    }).click();

    await expect(page.getByLabel('Edição', { exact: true }))
        .toHaveValue(String(edicao));
}

async function validarLarguraMovel(page) {
    if (page.viewportSize()?.width !== 320) {
        return;
    }

    await expect.poll(() => page.evaluate(() => ({
        larguraPagina: globalThis.document.documentElement.clientWidth,
        larguraTotal: globalThis.document.documentElement.scrollWidth,
    })), {
        message: 'A página deve caber no ecrã de 320 px sem deslocamento horizontal',
    }).toEqual({
        larguraPagina: 320,
        larguraTotal: 320,
    });
}

async function validarAcessibilidade(page) {
    const resultados = await new AxeBuilder({ page }).analyze();

    expect(resultados.violations).toEqual([]);
}

test('gere musicas favoritas e filtra a lista pessoal sem duplicacoes', async ({
    page,
    browser,
}, testInfo) => {
    test.setTimeout(180000);

    if (testInfo.project.name === 'chromium-mobile') {
        await page.setViewportSize({
            width: 320,
            height: 640,
        });
    }

    const dados = prepararDados('preparar');

    try {
        await test.step('adicionar e remover a musica nas duas origens', async () => {
            await autenticar(page, dados.email_lista);
            await page.goto(`/metal-thursday/${dados.publicacao_a}`);

            if (testInfo.project.name === 'chromium-mobile') {
                const navegacao = page.getByRole('navigation', { name: 'Navegação principal' });
                const logotipo = navegacao.locator('.navbar-brand img');
                const notificacoes = navegacao.locator('[aria-label="Acessos rápidos"] .icone-notificacoes:not(.icone-chat)');
                const alternador = navegacao.getByRole('button', {
                    name: 'Abrir ou fechar a navegação principal',
                });

                await expect.poll(async () => {
                    const [marca, sino, menu] = await Promise.all([
                        logotipo.boundingBox(),
                        notificacoes.boundingBox(),
                        alternador.boundingBox(),
                    ]);

                    if (marca === null || sino === null || menu === null) {
                        return false;
                    }

                    return marca.x + marca.width <= sino.x
                        && sino.x + sino.width <= menu.x
                        && Math.max(marca.y, sino.y, menu.y)
                            < Math.min(marca.y + marca.height, sino.y + sino.height, menu.y + menu.height);
                }, {
                    message: 'O logótipo, as notificações e o menu devem permanecer na mesma linha',
                }).toBe(true);
            }

            const listaFaixas = page.locator('details[data-lista-faixas]');
            await expect(listaFaixas).toHaveCount(1);
            await expect(listaFaixas).toHaveJSProperty('open', false);
            await validarLarguraMovel(page);
            await listaFaixas.locator('summary').click();
            await validarLarguraMovel(page);

            const individual = obterBotao(page, dados.musica_comum, dados.seccao_individual);
            const faixa = obterBotao(page, dados.musica_comum, dados.seccao_lancamento);
            const exclusiva = obterBotao(page, dados.musica_faixa, dados.seccao_lancamento);

            await verificarEstado(individual, false);
            await verificarEstado(faixa, false);
            await verificarEstado(exclusiva, false);

            await individual.click();
            await verificarEstado(individual, true);
            await verificarEstado(faixa, true);
            await verificarEstado(exclusiva, false);

            await faixa.click();
            await verificarEstado(individual, false);
            await verificarEstado(faixa, false);

            await faixa.click();
            await verificarEstado(individual, true);
            await verificarEstado(faixa, true);

            await exclusiva.click();
            await verificarEstado(exclusiva, true);

            await page.reload();
            await expect(listaFaixas).toHaveJSProperty('open', false);
            await listaFaixas.locator('summary').click();

            await verificarEstado(individual, true);
            await verificarEstado(faixa, true);
            await verificarEstado(exclusiva, true);
        });

        await test.step('adicionar uma musica de outra edicao e abrir a lista pessoal', async () => {
            await page.goto(`/metal-thursday/${dados.publicacao_b}`);

            const outra = obterBotao(page, dados.musica_outra);
            await verificarEstado(outra, false);
            await outra.click();
            await verificarEstado(outra, true);

            const ligacao = page.getByRole('link', {
                name: 'Área pessoal',
                exact: true,
            });

            if (! await ligacao.isVisible()) {
                await page.getByRole('button', {
                    name: 'Abrir ou fechar a navegação principal',
                }).click();
            }

            await ligacao.click();
            await expect(page).toHaveURL(/\/ouvir-mais-tarde$/u);

            const separadores = page.getByRole('navigation', {
                name: 'Secções da área pessoal',
            });

            const separadorFavoritos = separadores.getByRole('link', {
                name: 'Músicas favoritas',
                exact: true,
            });

            await separadorFavoritos.click();
            await expect(separadorFavoritos)
                .toHaveAttribute('aria-current', 'page');
            await expect(page).toHaveURL(/\/musicas-favoritas$/u);

            await expect(page.getByRole('heading', {
                name: 'Área pessoal',
                level: 1,
            })).toBeVisible();

            await expect(page.locator('[data-favorito-id]')).toHaveCount(3);
            await validarLarguraMovel(page);
            await expect(page.getByRole('article').filter({
                hasText: `Musica comum ${dados.sufixo}`,
            })).toHaveCount(1);

            const cartaoComum = page.getByRole('article').filter({
                hasText: `Musica comum ${dados.sufixo}`,
            });
            await expect(cartaoComum.locator('header h2')).toHaveClass(/\btext-white\b/u);
            await expect(cartaoComum.locator('.card-body p.fw-semibold')).toBeVisible();
            await expect(cartaoComum.locator('.card-body')).toContainText('Adicionada em');

            const pesquisa = page.getByLabel('Pesquisar nas músicas favoritas');
            await pesquisa.fill(`Musica comum ${dados.sufixo}`);
            await page.getByLabel('Resultados por página').selectOption('5');
            await page.getByLabel('Ordenar por').selectOption('titulo');
            await page.getByLabel('Ordem', { exact: true }).selectOption('asc');
            await page.getByRole('button', { name: 'Aplicar', exact: true }).click();

            await expect(page.locator('[data-favorito-id]')).toHaveCount(1);
            await expect(page.getByRole('link', { name: 'Consultar MetalThursday' }))
                .toHaveAttribute('href', new RegExp(`/metal-thursday/${dados.publicacao_a}#musica-seccao-${dados.seccao_individual}$`, 'u'));
            await expect(pesquisa).toHaveValue(`Musica comum ${dados.sufixo}`);
            await validarLarguraMovel(page);
            await validarAcessibilidade(page);

            await page.getByRole('link', { name: 'Limpar tudo', exact: true }).click();
            await expect(page.locator('[data-favorito-id]')).toHaveCount(3);
        });

        await test.step('navegar diretamente para uma musica e uma faixa favorita', async () => {
            const individual = page.getByRole('article').filter({
                hasText: `Musica comum ${dados.sufixo}`,
            });

            await individual.getByRole('link', { name: 'Consultar MetalThursday' }).click();
            await expect(page.locator(`#musica-seccao-${dados.seccao_individual}`))
                .toBeFocused();
            await expect(page.locator('details[data-lista-faixas]'))
                .toHaveJSProperty('open', false);

            await page.goto('/musicas-favoritas');

            const exclusiva = page.getByRole('article').filter({
                hasText: `Faixa exclusiva ${dados.sufixo}`,
            });

            await exclusiva.getByRole('link', { name: 'Consultar MetalThursday' }).click();

            await expect(page.locator('details[data-lista-faixas]'))
                .toHaveJSProperty('open', true);

            const destino = page.locator('details[data-lista-faixas] li:target');
            await expect(destino).toHaveAttribute('data-musica-id', String(dados.musica_faixa));
            await expect(destino).toBeFocused();
            await expect(destino).toBeInViewport();
            await expect(destino).toHaveCSS('outline-style', 'solid');
            await validarLarguraMovel(page);

            await page.goto('/musicas-favoritas');
        });

        await test.step('filtrar por edicao e remover diretamente na listagem', async () => {
            await filtrarEdicao(page, dados.edicao_a);
            await expect(page.locator('[data-favorito-id]')).toHaveCount(2);
            await validarLarguraMovel(page);
            await expect(page.getByText(`Musica outra edicao ${dados.sufixo}`, {
                exact: true,
            })).toHaveCount(0);

            const cartao = page.getByRole('article').filter({
                hasText: `Musica comum ${dados.sufixo}`,
            });

            const remover = cartao.getByRole('button', {
                name: 'Remover dos favoritos',
                exact: true,
            });

            await expect(remover).toHaveAccessibleDescription(
                `Musica comum ${dados.sufixo}`,
            );

            await remover.click();

            await expect(page.getByLabel('Edição', { exact: true }))
                .toHaveValue(String(dados.edicao_a));

            await expect(page.locator('[data-favorito-id]')).toHaveCount(1);
            await expect(cartao).toHaveCount(0);

            await filtrarEdicao(page, dados.edicao_b);
            await expect(page.locator('[data-favorito-id]')).toHaveCount(1);
            await expect(page.getByText(`Musica outra edicao ${dados.sufixo}`, {
                exact: true,
            })).toBeVisible();

            await page.getByRole('link', {
                name: 'Limpar tudo',
                exact: true,
            }).click();

            await expect(page.locator('[data-favorito-id]')).toHaveCount(2);

            await page.goto(`/metal-thursday/${dados.publicacao_a}`);
            await page.locator('details[data-lista-faixas] summary').click();

            await verificarEstado(
                obterBotao(page, dados.musica_comum, dados.seccao_individual),
                false,
            );
            await verificarEstado(
                obterBotao(page, dados.musica_comum, dados.seccao_lancamento),
                false,
            );
            await verificarEstado(obterBotao(page, dados.musica_faixa), true);
        });

        await test.step('isolar os favoritos de outro utilizador', async () => {
            const contexto = await browser.newContext({
                baseURL: testInfo.project.use.baseURL,
            });

            try {
                const outraPagina = await contexto.newPage();

                await autenticar(outraPagina, dados.email_vazio);
                await outraPagina.goto('/musicas-favoritas');

                await expect(outraPagina.getByText(
                    'Ainda não tens músicas favoritas.',
                )).toBeVisible();
                await expect(outraPagina.locator('[data-favorito-id]')).toHaveCount(0);

                await validarAcessibilidade(outraPagina);

                await outraPagina.goto(`/metal-thursday/${dados.publicacao_a}`);
                await outraPagina.locator('details[data-lista-faixas] summary').click();

                await verificarEstado(
                    obterBotao(outraPagina, dados.musica_faixa),
                    false,
                );
            } finally {
                await contexto.close();
            }
        });
    } finally {
        expect(prepararDados('limpar', dados.sufixo)).toEqual({
            publicacoes: 2,
            lancamentos: 1,
            musicas: 3,
            artistas: 1,
            edicoes: 2,
            utilizadores: 2,
        });
    }
});

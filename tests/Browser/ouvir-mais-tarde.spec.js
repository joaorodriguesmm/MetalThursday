import { execFileSync } from 'node:child_process';
import AxeBuilder from '@axe-core/playwright';
import { expect, test } from '@playwright/test';

function prepararDados(...argumentos) {
    return JSON.parse(execFileSync('php', [
        'tests/Support/Processos/PrepararAcessibilidadeGuardados.php',
        ...argumentos,
    ], {
        encoding: 'utf8',
        timeout: 60000,
    }));
}

async function autenticar(page, email) {
    await page.goto('/entrar');

    await page.getByLabel('E-mail *', {
        exact: true,
    }).fill(email);

    await page.getByLabel('Palavra-passe *', {
        exact: true,
    }).fill('PalavraPasse#2026');

    await page.getByRole('button', {
        name: 'Iniciar sessão',
        exact: true,
    }).click();

    await expect(page).toHaveURL(/\/condicoes-de-participacao$/u);

    // A navegação direta não pode contornar a confirmação.
    await page.goto('/chat');
    await expect(page).toHaveURL(/\/condicoes-de-participacao$/u);
    await validarLarguraMovel(page);
    await validarAcessibilidade(page);

    const termos = page.locator('input[name="aceitou_termos_e_normas"]');
    const idade = page.locator('input[name="confirmou_idade_minima"]');

    await expect(termos).not.toBeChecked();
    await expect(idade).not.toBeChecked();

    const aceitar = page.getByRole('button', {
        name: 'Aceitar e continuar',
        exact: true,
    });

    await aceitar.click();
    await expect(page).toHaveURL(/\/condicoes-de-participacao$/u);
    await expect(termos).toHaveAttribute('aria-invalid', 'true');
    await expect(idade).toHaveAttribute('aria-invalid', 'true');
    await expect(page.locator('#erro-aceitou-termos-e-normas')).toBeVisible();
    await expect(page.locator('#erro-confirmou-idade-minima')).toBeVisible();

    await termos.check();
    await expect(termos).not.toHaveAttribute('aria-invalid', 'true');
    await expect(idade).toHaveAttribute('aria-invalid', 'true');

    await idade.check();
    await expect(idade).not.toHaveAttribute('aria-invalid', 'true');
    await aceitar.click();

    await expect(page).not.toHaveURL(/\/condicoes-de-participacao$/u);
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

test('valida a acessibilidade das paginas pessoais de guardados', async ({
    page,
}, testInfo) => {
    test.setTimeout(120000);

    if (testInfo.project.name === 'chromium-mobile') {
        await page.setViewportSize({
            width: 320,
            height: 640,
        });
    }

    const dados = prepararDados('preparar');

    try {
        await test.step('lista pessoal vazia', async () => {
            await autenticar(page, dados.email_vazio);
            await page.goto('/ouvir-mais-tarde');

            await expect(page.getByRole('heading', {
                name: 'Área pessoal',
                level: 1,
            })).toBeVisible();

            await expect(page.getByText(
                'Ainda não tens conteúdos guardados para ouvir mais tarde.',
            )).toBeVisible();

            const separadores = page.getByRole('navigation', {
                name: 'Secções da área pessoal',
            });

            const ouvirMaisTarde = separadores.getByRole('link', {
                name: 'Ouvir mais tarde',
                exact: true,
            });

            const musicasFavoritas = separadores.getByRole('link', {
                name: 'Músicas favoritas',
                exact: true,
            });

            await expect(ouvirMaisTarde)
                .toHaveAttribute('aria-current', 'page');

            await musicasFavoritas.click();
            await expect(page).toHaveURL(/\/musicas-favoritas$/u);

            await expect(musicasFavoritas)
                .toHaveAttribute('aria-current', 'page');

            await ouvirMaisTarde.click();
            await expect(page).toHaveURL(/\/ouvir-mais-tarde$/u);

            await expect(ouvirMaisTarde)
                .toHaveAttribute('aria-current', 'page');

            await validarLarguraMovel(page);
            await validarAcessibilidade(page);
        });

        await test.step('aviso de verificacao de email', async () => {
            prepararDados('desverificar', dados.email_vazio);

            await page.goto('/ouvir-mais-tarde');

            await expect(page).toHaveURL(
                /\/verificacao-email\/aviso$/u,
            );

            await expect(page.getByRole('heading', {
                name: 'Verificação de e-mail',
                level: 1,
            })).toBeVisible();

            await validarAcessibilidade(page);

            await testInfo.attach('aviso-verificacao-email', {
                body: await page.screenshot({
                    path: testInfo.outputPath('aviso-verificacao-email.png'),
                    fullPage: true,
                }),
                contentType: 'image/png',
            });

            await page.getByRole('button', {
                name: 'Reenviar verificação',
                exact: true,
            }).click();

            await expect(page).toHaveURL(
                /\/verificacao-email\/reenviar$/u,
            );
        });

        await test.step('lista preenchida e navegacao por teclado', async () => {
            await autenticar(page, dados.email_lista);

            await page.goto(
                '/ouvir-mais-tarde?por_pagina=5&ordenar_por=titulo&ordem=asc',
            );

            await expect(page.locator('[data-guardado-id]'))
                .toHaveCount(5);

            const cartao = page.getByRole('article').filter({
                hasText: 'Ensaio navegador 01',
            });

            await expect(cartao).toBeVisible();
            await expect(cartao.locator('header.card-header'))
                .toContainText('Ensaio navegador 01');
            await expect(cartao.locator('header .badge')).toHaveText('Música');
            await expect(cartao.locator('.card-body .badge'))
                .toHaveText('Por ouvir');
            await expect(cartao.locator('.card-body'))
                .toContainText('Guardado em');

            await expect(cartao.getByRole('button', {
                name: 'Remover dos guardados',
                exact: true,
            })).toHaveAccessibleDescription(
                /Ensaio navegador 01/u,
            );

            await expect(page.getByRole('navigation', {
                name: 'Paginação dos resultados',
            })).toHaveCount(1);

            if (testInfo.project.name === 'chromium') {
                await page.getByRole('searchbox', {
                    name: 'Pesquisar nos guardados',
                }).focus();

                await page.keyboard.press('Tab');

                await expect(page.getByLabel(
                    'Resultados por página',
                )).toBeFocused();
            }

            await validarLarguraMovel(page);
            await validarAcessibilidade(page);
        });

        await test.step('paginacao e pesquisa', async () => {
            const paginacao = page.getByRole('navigation', {
                name: 'Paginação dos resultados',
            });

            await paginacao.getByRole('link', {
                name: /^(Página seguinte|Seguinte)$/u,
            }).click();

            await expect(page.locator('[data-guardado-id]'))
                .toHaveCount(1);

            await page.getByRole('searchbox', {
                name: 'Pesquisar nos guardados',
            }).fill('Ensaio navegador 01');

            await page.getByRole('button', {
                name: 'Aplicar',
                exact: true,
            }).click();

            await expect(page.locator('[data-guardado-id]'))
                .toHaveCount(1);

            await validarLarguraMovel(page);
            await validarAcessibilidade(page);
        });

        await test.step('pagina de ocorrencias', async () => {
            await page.getByRole('link', {
                name: 'Ver todas as ocorrências',
            }).click();

            await expect(page.getByRole('heading', {
                name: 'Ocorrências',
                level: 1,
            })).toBeVisible();

            await expect(page.getByRole('article')).toHaveCount(2);

            for (const artigo of await page.getByRole('article').all()) {
                await expect(artigo.locator('header.card-header'))
                    .toContainText('MetalThursday de');
                await expect(artigo.locator('.card-body .badge'))
                    .toHaveText('Por ouvir');
                await expect(artigo.getByRole('link', {
                    name: 'Consultar ocorrência',
                })).toHaveAccessibleDescription(
                    /MetalThursday de/u,
                );
            }

            await validarLarguraMovel(page);
            await validarAcessibilidade(page);
        });
    } finally {
        expect(prepararDados('limpar', dados.sufixo)).toEqual({
            publicacoes: 2,
            musicas: 6,
            artistas: 1,
            edicoes: 1,
            utilizadores: 2,
        });
    }
});

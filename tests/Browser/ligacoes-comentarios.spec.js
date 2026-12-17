import {
    readdirSync,
    readFileSync,
} from 'node:fs';

import {
    expect,
    test,
} from '@playwright/test';

const pastaRecursos = new globalThis.URL(
    '../../public/build/assets/',
    import.meta.url,
);

const url = `https://example.com/${'album'.repeat(350)}`;

function criarComentario(nivel, conteudo, respostas = '') {
    return `
        <article class="comentario mt-3" data-nivel-visual="${nivel}">
            <div class="d-flex align-items-start">
                <div class="me-3 flex-shrink-0">
                    <svg width="40" height="40" aria-hidden="true"></svg>
                </div>

                <div class="flex-grow-1">
                    <div class="p-3 rounded bg-secondary">
                        <header>
                            <p class="mb-0 fw-semibold text-white">
                                Utilizador ${nivel}
                            </p>
                        </header>

                        <div class="conteudo-comentario mt-2"
                             data-conteudo-comentario>
                            <p class="mb-0 text-white-50">
                                ${conteudo}
                            </p>
                        </div>
                    </div>

                    ${respostas}
                </div>
            </div>
        </article>
    `;
}

function criarLigacao(endereco) {
    return `<a class="ligacao-comentario"
        href="${endereco}"
        target="_blank"
        rel="noopener noreferrer ugc"
        aria-label="${endereco} (abre num novo separador)">${endereco}</a>`;
}

async function prepararPagina(page, conteudo) {
    const ficheiros = readdirSync(pastaRecursos)
        .filter((ficheiro) => /^app-.*\.css$/u.test(ficheiro));

    expect(ficheiros).toHaveLength(1);

    const css = readFileSync(
        new globalThis.URL(ficheiros[0], pastaRecursos),
        'utf8',
    );

    await page.setContent(`
        <!doctype html>
        <html lang="pt-PT">
            <head>
                <meta charset="utf-8">
                <meta name="viewport"
                      content="width=device-width, initial-scale=1">
                <title>Ligações nos comentários</title>
            </head>
            <body>
                <main class="container-fluid py-3">
                    ${conteudo}
                </main>
            </body>
        </html>
    `);

    await page.addStyleTag({ content: css });
}

function luminancia(cor) {
    const correspondencia = cor.match(
        /^rgb\((\d+),\s*(\d+),\s*(\d+)\)$/u,
    );

    if (!correspondencia) {
        throw new Error(`Formato de cor não suportado: ${cor}`);
    }

    const componentes = correspondencia
        .slice(1)
        .map((valor) => Number(valor) / 255)
        .map((valor) => valor <= 0.04045
            ? valor / 12.92
            : ((valor + 0.055) / 1.055) ** 2.4);

    return componentes[0] * 0.2126
        + componentes[1] * 0.7152
        + componentes[2] * 0.0722;
}

function contraste(primeira, segunda) {
    const valores = [
        luminancia(primeira),
        luminancia(segunda),
    ].sort((a, b) => b - a);

    return (valores[0] + 0.05) / (valores[1] + 0.05);
}

test.describe('Apresentação das ligações nos comentários', () => {
    test('URLs compridos não provocam deslocamento horizontal', async ({ page }) => {
        await prepararPagina(
            page,
            criarComentario(1, criarLigacao(url)),
        );

        for (const largura of [320, 393, 768, 1280]) {
            await page.setViewportSize({
                width: largura,
                height: 900,
            });

            const dimensoes = await page.evaluate(() => {
                const documento = globalThis.document;
                const conteudo = documento.querySelector(
                    '.conteudo-comentario',
                );

                const ligacao = conteudo.querySelector('a');
                const retangulos = ligacao.getClientRects();

                return {
                    larguraPagina: documento.documentElement.clientWidth,
                    larguraTotal: documento.documentElement.scrollWidth,
                    larguraConteudo: conteudo.clientWidth,
                    larguraTotalConteudo: conteudo.scrollWidth,
                    linhas: retangulos.length,
                };
            });

            expect(dimensoes.larguraTotal, `Ecrã de ${largura}px`)
                .toBeLessThanOrEqual(dimensoes.larguraPagina + 1);

            expect(dimensoes.larguraTotalConteudo)
                .toBeLessThanOrEqual(dimensoes.larguraConteudo + 1);

            expect(dimensoes.linhas).toBeGreaterThan(1);
        }

        await expect(page.locator('.ligacao-comentario'))
            .toHaveText(url);
    });

    test('preserva a largura das respostas aninhadas em ecrãs estreitos', async ({ page }) => {
        await page.setViewportSize({
            width: 320,
            height: 900,
        });

        const terceiro = criarComentario(3, criarLigacao(url));

        const segundo = criarComentario(
            2,
            criarLigacao(url),
            `<div class="respostas-comentario">${terceiro}</div>`,
        );

        const primeiro = criarComentario(
            1,
            criarLigacao(url),
            `<div class="respostas-comentario">${segundo}</div>`,
        );

        await prepararPagina(page, primeiro);

        const dimensoes = await page.evaluate(() => {
            const documento = globalThis.document;

            return {
                larguraPagina: documento.documentElement.clientWidth,
                larguraTotal: documento.documentElement.scrollWidth,
                contentores: Array.from(
                    documento.querySelectorAll('.conteudo-comentario'),
                ).map((elemento) => ({
                    largura: elemento.clientWidth,
                    larguraTotal: elemento.scrollWidth,
                    direita: elemento.getBoundingClientRect().right,
                })),
            };
        });

        expect(dimensoes.contentores).toHaveLength(3);

        expect(dimensoes.larguraTotal)
            .toBeLessThanOrEqual(dimensoes.larguraPagina + 1);

        for (const contentor of dimensoes.contentores) {
            expect(contentor.largura).toBeGreaterThan(0);

            expect(contentor.larguraTotal)
                .toBeLessThanOrEqual(contentor.largura + 1);

            expect(contentor.direita)
                .toBeLessThanOrEqual(dimensoes.larguraPagina + 1);
        }
    });

    test('apresenta sublinhado, contraste e foco visível por teclado', async ({ page }) => {
        const endereco = 'https://example.com/album';

        await prepararPagina(
            page,
            criarComentario(1, criarLigacao(endereco)),
        );

        const ligacao = page.getByRole('link', {
            name: `${endereco} (abre num novo separador)`,
            exact: true,
        });

        await expect(ligacao).toBeVisible();
        await expect(ligacao).toHaveAttribute('href', endereco);
        await expect(ligacao).toHaveAttribute('target', '_blank');
        await expect(ligacao).toHaveAttribute(
            'rel',
            'noopener noreferrer ugc',
        );

        await expect(ligacao).toHaveCSS(
            'text-decoration-line',
            'underline',
        );

        const obterCores = () => ligacao.evaluate((elemento) => ({
            texto: globalThis.getComputedStyle(elemento).color,
            fundo: globalThis.getComputedStyle(
                elemento.closest('.bg-secondary'),
            ).backgroundColor,
        }));

        // Aguarda o fim da transição de cor aplicada às ligações.
        await expect.poll(obterCores).toEqual({
            texto: 'rgb(223, 184, 185)',
            fundo: 'rgb(68, 68, 68)',
        });

        const coresNormais = await obterCores();

        expect(contraste(coresNormais.texto, coresNormais.fundo))
            .toBeGreaterThanOrEqual(4.5);

        await page.keyboard.press('Tab');

        await expect(ligacao).toBeFocused();
        await expect(ligacao).toHaveCSS('outline-style', 'solid');
        await expect(ligacao).toHaveCSS('outline-width', '2px');
        await expect(ligacao).toHaveCSS('outline-offset', '2px');

        await expect.poll(obterCores).toEqual({
            texto: 'rgb(244, 216, 217)',
            fundo: 'rgb(68, 68, 68)',
        });

        const coresFoco = await obterCores();

        expect(coresFoco.texto).not.toBe(coresNormais.texto);

        expect(contraste(coresFoco.texto, coresFoco.fundo))
            .toBeGreaterThanOrEqual(4.5);
    });
});

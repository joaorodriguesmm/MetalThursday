import { readdirSync } from 'node:fs';
import { expect, test } from '@playwright/test';

const pastaRecursos = 'public/build/assets';

const ficheirosCss = readdirSync(pastaRecursos).filter(
    (ficheiro) => /^app-.*\.css$/u.test(ficheiro),
);

async function obterDimensoes(campo) {
    return campo.evaluate((elemento) => ({
        altura: elemento.getBoundingClientRect().height,
        largura: elemento.getBoundingClientRect().width,
        alturaInterior: elemento.clientHeight,
        alturaConteudo: elemento.scrollHeight,
    }));
}

test.beforeEach(async ({ page }) => {
    expect(ficheirosCss).toHaveLength(1);

    await page.setContent(`
        <!DOCTYPE html>
        <html lang="pt-PT">
        <head>
            <meta name="viewport"
                  content="width=device-width, initial-scale=1">
        </head>
        <body>
            <main class="p-3" style="max-width: 36rem">
                <form id="formulario-comentario">
                    <textarea
                        id="novo-comentario"
                        class="form-control bg-secondary text-white border-secondary"
                        name="conteudo"
                        rows="2"
                        maxlength="2000"
                        data-endereco-mencoes="/mencoes"
                        placeholder="Escreve o teu comentário"
                    ></textarea>
                </form>

                <form id="formulario-resposta"
                      data-formulario-resposta-comentario>
                    <textarea
                        id="resposta"
                        class="form-control form-control-sm bg-secondary text-white border-secondary"
                        name="conteudo"
                        rows="2"
                        maxlength="2000"
                        data-endereco-mencoes="/mencoes"
                    ></textarea>
                </form>

                <form id="formulario-edicao"
                      data-formulario-edicao-comentario hidden>
                    <textarea
                        id="edicao"
                        class="form-control form-control-sm bg-dark text-white border-secondary"
                        name="conteudo"
                        rows="3"
                        maxlength="2000"
                        data-campo-conteudo-comentario
                        data-endereco-mencoes="/mencoes"
                    >${Array.from(
                        { length: 8 },
                        (_, indice) => `Linha ${indice + 1}`,
                    ).join('\n')}</textarea>
                </form>

                <textarea
                    id="outro-campo"
                    class="form-control"
                    name="descricao"
                    rows="2"
                ></textarea>
            </main>
        </body>
        </html>
    `);

    await page.addStyleTag({
        path: `${pastaRecursos}/${ficheirosCss[0]}`,
    });
});

test('aumenta e reduz a altura de comentarios e respostas', async ({
    page,
}) => {
    for (const seletor of ['#novo-comentario', '#resposta']) {
        const campo = page.locator(seletor);
        const inicial = await obterDimensoes(campo);

        await campo.fill('Linha de comentário\n'.repeat(7));

        await expect.poll(async () => (
            await obterDimensoes(campo)
        ).altura).toBeGreaterThan(inicial.altura + 20);

        const aumentado = await obterDimensoes(campo);

        expect(aumentado.largura).toBeCloseTo(inicial.largura, 0);

        await campo.fill('Comentário curto');

        await expect.poll(async () => (
            await obterDimensoes(campo)
        ).altura).toBeCloseTo(inicial.altura, 0);

        await campo.fill('Outra linha\n'.repeat(7));

        await campo.locator('..').evaluate(
            (formulario) => formulario.reset(),
        );

        await expect(campo).toHaveValue('');

        await expect.poll(async () => (
            await obterDimensoes(campo)
        ).altura).toBeCloseTo(inicial.altura, 0);
    }
});

test('ajusta a altura ao abrir a edicao de um comentario', async ({
    page,
}) => {
    const campo = page.locator('#edicao');

    await page.locator('#formulario-edicao').evaluate(
        (formulario) => {
            formulario.hidden = false;
        },
    );

    await expect(campo).toBeVisible();

    const inicial = await obterDimensoes(campo);

    expect(inicial.alturaConteudo).toBeLessThanOrEqual(
        inicial.alturaInterior + 1,
    );

    await campo.fill('Texto curto');

    await expect.poll(async () => (
        await obterDimensoes(campo)
    ).altura).toBeLessThan(inicial.altura - 20);
});

test('limita a altura de comentarios extensos', async ({ page }) => {
    const campo = page.locator('#novo-comentario');
    const inicial = await obterDimensoes(campo);

    await campo.fill('Linha extensa de comentário\n'.repeat(50));

    const aumentado = await obterDimensoes(campo);

    expect(aumentado.altura).toBeGreaterThan(inicial.altura + 20);
    expect(aumentado.altura).toBeLessThanOrEqual(321);

    expect(aumentado.alturaConteudo).toBeGreaterThan(
        aumentado.alturaInterior,
    );

    expect(aumentado.largura).toBeCloseTo(inicial.largura, 0);
});

test('nao altera outros campos de texto', async ({ page }) => {
    const campo = page.locator('#outro-campo');
    const inicial = await obterDimensoes(campo);

    await campo.fill('Outra descrição\n'.repeat(12));

    const final = await obterDimensoes(campo);

    expect(final.altura).toBeCloseTo(inicial.altura, 0);
});

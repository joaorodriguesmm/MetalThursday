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

test('o CSS compilado não contém imagens incorporadas incompatíveis com a CSP', () => {
    const ficheiros = readdirSync(pastaRecursos)
        .filter((ficheiro) => ficheiro.endsWith('.css'));

    expect(ficheiros.length).toBeGreaterThan(0);

    for (const ficheiro of ficheiros) {
        const css = readFileSync(
            new globalThis.URL(ficheiro, pastaRecursos),
            'utf8',
        );

        expect(css, ficheiro).not.toMatch(
            /data:image\//i,
        );
    }
});

test('os recursos SVG locais carregam sob a CSP da aplicação', async ({ page }) => {
    const resposta = await page.goto('/entrar');

    expect(resposta?.ok()).toBe(true);

    const politica = resposta.headers()['content-security-policy'];

    expect(politica).toBeTruthy();

    const diretiva = politica
        .split(';')
        .map((valor) => valor.trim())
        .find((valor) => valor.startsWith('img-src '));

    expect(diretiva).toBeTruthy();
    expect(diretiva).not.toContain('data:');

    const ficheiros = readdirSync(pastaRecursos)
        .filter((ficheiro) => ficheiro.endsWith('.svg'));

    expect(ficheiros.length).toBeGreaterThanOrEqual(18);

    const resultados = await page.evaluate(async (nomes) => {
        return Promise.all(nomes.map(async (nome) => {
            const imagem = new globalThis.Image();

            imagem.src = '/build/assets/' + nome;

            await imagem.decode();

            return {
                nome,
                largura: imagem.naturalWidth,
                altura: imagem.naturalHeight,
            };
        }));
    }, ficheiros);

    for (const resultado of resultados) {
        expect(resultado.largura, resultado.nome)
            .toBeGreaterThan(0);

        expect(resultado.altura, resultado.nome)
            .toBeGreaterThan(0);
    }
});

test('os controlos visíveis dos filtros dinâmicos apresentam a seta de seleção', async ({ page }) => {
    await page.goto('/entrar');

    const resultados = await page.evaluate(async () => {
        const documento = globalThis.document;
        const contentor = documento.createElement('div');

        contentor.id = 'area-filtros-ativos';

        contentor.innerHTML = `
            <div class="ts-wrapper form-select bg-dark single">
                <div class="ts-control">Artista</div>
            </div>

            <div class="ts-wrapper form-select bg-dark filtro-binario single full has-items">
                <div class="ts-control">Sim</div>
            </div>

            <div class="ts-wrapper form-select bg-dark single input-active">
                <div class="ts-control">Autor</div>
            </div>
        `;

        documento.body.append(contentor);

        try {
            const controlos = Array.from(
                contentor.querySelectorAll('.ts-control'),
            );

            return await Promise.all(controlos.map(async (controlo) => {
                const estilo = globalThis.getComputedStyle(controlo);

                const fundo = estilo.backgroundImage;

                const referencia = fundo.match(
                    /url\(["']?([^"')]+)["']?\)/,
                )?.[1];

                if (!referencia) {
                    throw new Error(
                        'Seta ausente: ' + controlo.textContent,
                    );
                }

                const imagem = new globalThis.Image();

                imagem.src = referencia;

                await imagem.decode();

                return {
                    fundo,
                    largura: imagem.naturalWidth,
                    altura: imagem.naturalHeight,
                    padding: parseFloat(estilo.paddingRight),
                };
            }));
        } finally {
            contentor.remove();
        }
    });

    expect(resultados).toHaveLength(3);

    for (const resultado of resultados) {
        expect(resultado.fundo).toMatch(
            /\/build\/assets\/seta-selecao-[\w-]+\.svg/,
        );

        expect(resultado.largura).toBeGreaterThan(0);
        expect(resultado.altura).toBeGreaterThan(0);
        expect(resultado.padding).toBeGreaterThan(16);
    }
});

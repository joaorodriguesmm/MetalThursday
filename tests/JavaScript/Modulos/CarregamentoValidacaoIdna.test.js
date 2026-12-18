import { describe, expect, it, vi } from 'vitest';

import * as apresentador from '../../../resources/js/modulos/ApresentadorMencoes.js';

const ligacao = (prefixo, rotulo, url = rotulo) => ({
    inicio: Array.from(prefixo).length,
    comprimento: Array.from(rotulo).length,
    url,
});

describe('CarregamentoValidacaoIdna', () => {
    it('rejeita Punycode sem um validador IDNA preparado', () => {
        const elemento = document.createElement('p');
        const url = 'https://xn--msica-7ua.example/';

        apresentador.apresentarTextoComMencoes(
            elemento,
            url,
            [],
            {},
            [ligacao('', url)],
        );

        expect(elemento.querySelector('a')).toBeNull();
        expect(elemento.textContent).toBe(url);
    });

    it('dispensa o carregamento para ligacoes comuns', () => {
        const carregar = vi.fn();

        for (const ligacoes of [
            [],
            null,
            {},
            [ligacao('', 'https://example.com/album')],
            [ligacao('', 'https://example.com/xn--a.example')],
            [ligacao('', 'www.example.org', 'https://www.example.org')],
        ]) {
            expect(
                apresentador.prepararValidadorIdna(ligacoes, carregar),
            ).toBeNull();
        }

        expect(carregar).not.toHaveBeenCalled();
    });

    it('carrega e aplica a validacao IDNA quando necessaria', async () => {
        for (const [url, valido] of [
            ['https://xn--msica-7ua.example/', true],
            ['https://XN--MSICA-7UA.EXAMPLE/', true],
            ['https://xn--a.example/', false],
            ['https://xn--abc.example/', false],
        ]) {
            const elemento = document.createElement('p');
            const ligacoes = [ligacao('', url)];

            const validador = await apresentador.prepararValidadorIdna(
                ligacoes,
            );

            expect(typeof validador).toBe('function');

            apresentador.apresentarTextoComMencoes(
                elemento,
                url,
                [],
                {},
                ligacoes,
                validador,
            );

            expect(Boolean(elemento.querySelector('a')), url)
                .toBe(valido);

            expect(elemento.textContent).toBe(url);
        }
    });

    it('preserva texto e mencoes quando a importacao falha', async () => {
        const carregar = vi.fn().mockRejectedValue(
            new Error('Falha no carregamento IDNA.'),
        );

        const prefixo = '@Nome ';
        const url = 'https://xn--msica-7ua.example/';
        const texto = prefixo + url;
        const ligacoes = [ligacao(prefixo, url)];

        const validador = await apresentador.prepararValidadorIdna(
            ligacoes,
            carregar,
        );

        expect(carregar).toHaveBeenCalledTimes(1);
        expect(validador).toBeNull();

        const elemento = document.createElement('p');

        apresentador.apresentarTextoComMencoes(
            elemento,
            texto,
            [{
                utilizador_id: 7,
                inicio: 0,
                comprimento: 5,
            }],
            {
                7: '/utilizadores/7/perfil',
            },
            ligacoes,
            validador,
        );

        expect(elemento.querySelectorAll('a')).toHaveLength(1);
        expect(elemento.querySelector('.mencao-utilizador')
            ?.getAttribute('href')).toBe('/utilizadores/7/perfil');

        expect(elemento.querySelector('.ligacao-comentario'))
            .toBeNull();

        expect(elemento.textContent).toBe(texto);
    });
});

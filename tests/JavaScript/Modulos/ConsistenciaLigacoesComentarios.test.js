import { describe, expect, it } from 'vitest';
import { apresentarTextoComMencoes } from '../../../resources/js/modulos/ApresentadorMencoes.js';

function apresentar(rotulo, url = rotulo) {
    const elemento = document.createElement('p');

    apresentarTextoComMencoes(elemento, rotulo, [], {}, [
        {
            inicio: 0,
            comprimento: Array.from(rotulo).length,
            url,
        },
    ]);

    expect(elemento.textContent).toBe(rotulo);

    return elemento.querySelector('a');
}

describe('ConsistenciaLigacoesComentarios', () => {
    it('rejeita portas explicitamente vazias', () => {
        for (const [rotulo, url] of [
            ['https://example.com:/album', 'https://example.com:/album'],
            ['https://[::1]:/album', 'https://[::1]:/album'],
            ['www.example.com:/album', 'https://www.example.com:/album'],
        ]) {
            expect(apresentar(rotulo, url), rotulo).toBeNull();
        }
    });

    it('rejeita portas com mais de cinco algarismos', () => {
        for (const [rotulo, url] of [
            ['https://example.com:000443/album', 'https://example.com:000443/album'],
            ['https://[::1]:000443/album', 'https://[::1]:000443/album'],
            ['www.example.com:000001/album', 'https://www.example.com:000001/album'],
        ]) {
            expect(apresentar(rotulo, url), rotulo).toBeNull();
        }
    });

    it('rejeita dominios demasiado compridos', () => {
        const dominio = `${'a'.repeat(63)}.`.repeat(3)
            + 'b'.repeat(62);

        expect(dominio).toHaveLength(254);

        for (const url of [
            `https://${dominio}/album`,
            `https://${dominio}./album`,
        ]) {
            expect(apresentar(url), url).toBeNull();
        }
    });

    it('preserva enderecos validos nos limites', () => {
        const dominio = `${'a'.repeat(63)}.`.repeat(3)
            + 'b'.repeat(61);

        expect(dominio).toHaveLength(253);

        for (const url of [
            `https://${dominio}/album`,
            `https://${dominio}./album`,
            'https://example.com:443/album',
            'https://example.com:00001/album',
            'https://[::1]:443/album',
            'https://[2001:0db8::1]/album',
        ]) {
            expect(apresentar(url)?.getAttribute('href'), url).toBe(url);
        }
    });
});

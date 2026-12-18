import { describe, expect, it, vi } from 'vitest';
import {
    apresentarTextoComMencoes,
    prepararValidadorIdna,
} from '../../../resources/js/modulos/ApresentadorMencoes.js';

const ligacao = (rotulo, url = rotulo, inicio = 0) => ({
    inicio,
    comprimento: Array.from(rotulo).length,
    url,
});

async function apresentarComIdna(elemento, rotulo, url = rotulo) {
    const ligacoes = [ligacao(rotulo, url)];
    const validador = await prepararValidadorIdna(ligacoes);

    apresentarTextoComMencoes(
        elemento,
        rotulo,
        [],
        {},
        ligacoes,
        validador,
    );
}

describe('SegurancaApresentadorLigacoesComentarios', () => {
    it('rejeita enderecos IPv4 em formatos nao convencionais', () => {
        const elemento = document.createElement('p');

        for (const url of [
            'http://127.1/',
            'http://0177.0.0.1/',
            'http://0x7f000001/',
            'http://2130706433/',
            'http://127.0.0.01/',
        ]) {
            apresentarTextoComMencoes(elemento, url, [], {}, [
                ligacao(url),
            ]);

            expect(elemento.querySelector('a'), url).toBeNull();
            expect(elemento.textContent).toBe(url);
        }
    });

    it('rejeita dominios malformados e prefixos www sem dominio', async () => {
        const elemento = document.createElement('p');

        for (const [rotulo, url] of [
            ['www./album', 'https://www./album'],
            ['www./?a=1', 'https://www./?a=1'],
            ['www.:443/album', 'https://www.:443/album'],
            ['https://www..example.com', 'https://www..example.com'],
            ['https://xn--a.example/', 'https://xn--a.example/'],
        ]) {
            await apresentarComIdna(elemento, rotulo, url);

            expect(elemento.querySelector('a'), rotulo).toBeNull();
            expect(elemento.textContent).toBe(rotulo);
        }
    });

    it('valida Punycode independentemente do interpretador de URLs', async () => {
        class URLPermissivo {
            constructor(endereco) {
                this.protocol = 'https:';
                this.hostname = endereco.split('/')[2].toLowerCase();
                this.username = '';
                this.password = '';
            }
        }

        vi.stubGlobal('URL', URLPermissivo);

        try {
            const elemento = document.createElement('p');

            for (const url of [
                'https://xn--msica-7ua.example/',
                'https://XN--MSICA-7UA.EXAMPLE/',
                'https://example.com/',
            ]) {
                await apresentarComIdna(elemento, url);

                expect(elemento.querySelector('a')?.getAttribute('href'), url)
                    .toBe(url);

                expect(elemento.textContent).toBe(url);
            }

            for (const url of [
                'https://xn--a.example/',
                'https://xn--abc.example/',
                'https://xn--.example/',
            ]) {
                await apresentarComIdna(elemento, url);

                expect(elemento.querySelector('a'), url).toBeNull();
                expect(elemento.textContent).toBe(url);
            }
        } finally {
            vi.unstubAllGlobals();
        }
    });

    it('rejeita caracteres literais e sequencias de codificacao invalidas', () => {
        const elemento = document.createElement('p');

        for (const url of [
            'https://example.com/álbum',
            'https://música.example/',
            'https://example.com/🤘',
            'https://example.com/\u200Balbum',
            'https://example.com/\u202Ealbum',
            'https://example.com/\u0000album',
            'https://example.com/%',
            'https://example.com/%GG',
            'https://example.com\\@outro.example',
            'https:///example.com',
        ]) {
            apresentarTextoComMencoes(elemento, url, [], {}, [
                ligacao(url),
            ]);

            expect(elemento.querySelector('a'), url).toBeNull();
            expect(elemento.textContent).toBe(url);
        }
    });

    it('preserva enderecos validos sem alterar o destino original', async () => {
        const elemento = document.createElement('p');

        for (const [rotulo, url] of [
            ['HTTPS://EXAMPLE.COM/album', 'HTTPS://EXAMPLE.COM/album'],
            ['WWW.example.com', 'https://WWW.example.com'],
            ['https://example.com:443/album', 'https://example.com:443/album'],
            ['https://192.0.2.1/album', 'https://192.0.2.1/album'],
            ['https://[2001:db8::1]/album', 'https://[2001:db8::1]/album'],
            ['https://[2001:0db8::1]/album', 'https://[2001:0db8::1]/album'],
            ['https://xn--msica-7ua.example/', 'https://xn--msica-7ua.example/'],
            ['https://example.com/%C3%A1lbum', 'https://example.com/%C3%A1lbum'],
            ['https://example.com./album', 'https://example.com./album'],
        ]) {
            await apresentarComIdna(elemento, rotulo, url);

            expect(elemento.querySelector('a')?.getAttribute('href'), rotulo)
                .toBe(url);
            expect(elemento.textContent).toBe(rotulo);
        }
    });

    it('ignora toda a lista de ligacoes quando apenas uma e invalida', () => {
        const elemento = document.createElement('p');
        const primeira = 'https://example.com/album';
        const segunda = 'https://example.org/musica';
        const prefixo = '@Álvaro ';
        const texto = `${prefixo}${primeira} ${segunda}`;

        apresentarTextoComMencoes(elemento, texto, [
            {
                utilizador_id: 7,
                inicio: 0,
                comprimento: 7,
            },
        ], {
            7: '/utilizadores/7/perfil',
        }, [
            ligacao(primeira, primeira, Array.from(prefixo).length),
            ligacao(
                segunda,
                'javascript:alert(1)',
                Array.from(`${prefixo}${primeira} `).length,
            ),
        ]);

        expect(elemento.querySelectorAll('a')).toHaveLength(1);
        expect(elemento.querySelector('a').getAttribute('href'))
            .toBe('/utilizadores/7/perfil');
        expect(elemento.querySelector('.ligacao-comentario')).toBeNull();
        expect(elemento.textContent).toBe(texto);
    });
});

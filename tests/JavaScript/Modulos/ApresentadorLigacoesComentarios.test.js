import { describe, expect, it } from 'vitest';
import { apresentarTextoComMencoes } from '../../../resources/js/modulos/ApresentadorMencoes.js';

const ligacao = (prefixo, rotulo, url = rotulo) => ({
    inicio: Array.from(prefixo).length,
    comprimento: Array.from(rotulo).length,
    url,
});

const mencao = (utilizador_id, inicio, comprimento = 7) => ({
    utilizador_id,
    inicio,
    comprimento,
});

describe('ApresentadorLigacoesComentarios', () => {
    it('apresenta varias ligacoes com atributos seguros e rotulos originais', () => {
        const elemento = document.createElement('p');
        const texto = 'Ouve https://example.com/album. Visita www.example.org';

        apresentarTextoComMencoes(elemento, texto, [], {}, [
            ligacao('Ouve ', 'https://example.com/album'),
            ligacao('Ouve https://example.com/album. Visita ', 'www.example.org', 'https://www.example.org'),
        ]);

        const apresentadas = [...elemento.querySelectorAll('a.ligacao-comentario')];

        expect(apresentadas).toHaveLength(2);
        expect(apresentadas.map((item) => item.textContent)).toEqual([
            'https://example.com/album',
            'www.example.org',
        ]);
        expect(apresentadas.map((item) => item.getAttribute('href'))).toEqual([
            'https://example.com/album',
            'https://www.example.org',
        ]);

        for (const item of apresentadas) {
            expect(item.getAttribute('target')).toBe('_blank');
            expect(item.getAttribute('rel')).toBe('noopener noreferrer ugc');
            expect(item.getAttribute('aria-label')).toBe(
                `${item.textContent} (abre num novo separador)`,
            );
        }

        expect(elemento.textContent).toBe(texto);
    });

    it('preserva mencoes, posicoes Unicode e quebras de linha', () => {
        const elemento = document.createElement('p');
        const texto = '🤘 @Álvaro\nwww.example.com';

        apresentarTextoComMencoes(elemento, texto, [
            mencao(7, 2),
        ], {
            7: '/utilizadores/7/perfil',
        }, [
            ligacao('🤘 @Álvaro\n', 'www.example.com', 'https://www.example.com'),
        ]);

        expect(elemento.querySelector('.mencao-utilizador').getAttribute('href'))
            .toBe('/utilizadores/7/perfil');
        expect(elemento.querySelector('.ligacao-comentario')?.getAttribute('href'))
            .toBe('https://www.example.com');
        expect(elemento.querySelectorAll('br')).toHaveLength(1);
        expect(elemento.textContent).toBe(texto.replace('\n', ''));
    });

    it('nao interpreta HTML e preserva parametros dos enderecos', () => {
        const elemento = document.createElement('p');
        const prefixo = '<img src=x onerror=alert(1)> ';
        const url = 'https://example.com/?a=1&b=2';
        const texto = prefixo + url;

        apresentarTextoComMencoes(elemento, texto, [], {}, [
            ligacao(prefixo, url),
        ]);

        expect(elemento.querySelector('img, script')).toBeNull();
        expect(elemento.querySelector('.ligacao-comentario')?.getAttribute('href'))
            .toBe(url);
        expect(elemento.textContent).toBe(texto);
    });

    it('substitui e remove ligacoes apos edicoes sucessivas', () => {
        const elemento = document.createElement('p');
        const anterior = 'https://example.com/antigo';
        const atual = 'https://example.org/novo';

        apresentarTextoComMencoes(elemento, anterior, [], {}, [
            ligacao('', anterior),
        ]);

        expect(elemento.querySelector('a')?.getAttribute('href')).toBe(anterior);

        apresentarTextoComMencoes(elemento, atual, [], {}, [
            ligacao('', atual),
        ]);

        expect(elemento.querySelectorAll('a')).toHaveLength(1);
        expect(elemento.querySelector('a').getAttribute('href')).toBe(atual);

        apresentarTextoComMencoes(elemento, 'Sem ligações.', [], {}, []);

        expect(elemento.querySelector('a')).toBeNull();
        expect(elemento.textContent).toBe('Sem ligações.');
    });

    it('da prioridade as mencoes sobrepostas sem perder outras ligacoes', () => {
        const elemento = document.createElement('p');
        const primeira = 'https://example.com/@Nome';
        const segunda = 'https://example.org/album';
        const texto = `${primeira} ${segunda}`;

        apresentarTextoComMencoes(elemento, texto, [
            mencao(7, 20, 5),
        ], {
            7: '/utilizadores/7/perfil',
        }, [
            ligacao('', primeira),
            ligacao(`${primeira} `, segunda),
        ]);

        expect(elemento.querySelector('.mencao-utilizador').getAttribute('href'))
            .toBe('/utilizadores/7/perfil');

        const externas = [...elemento.querySelectorAll('.ligacao-comentario')];

        expect(externas).toHaveLength(1);
        expect(externas[0].getAttribute('href')).toBe(segunda);
        expect(elemento.querySelector('a a')).toBeNull();
        expect(elemento.textContent).toBe(texto);
    });

    it('rejeita metadados invalidos, destinos inconsistentes e protocolos perigosos', () => {
        const elemento = document.createElement('p');
        const texto = 'https://example.com/album';
        const valida = ligacao('', texto);

        for (const dados of [
            null,
            {},
            [null],
            [{ ...valida, inicio: -1 }],
            [{ ...valida, inicio: '0' }],
            [{ ...valida, comprimento: 0 }],
            [{ ...valida, comprimento: 9999 }],
            [{ ...valida, url: 'javascript:alert(1)' }],
            [{ ...valida, url: 'data:text/html,teste' }],
            [{ ...valida, url: '//example.com/album' }],
            [{ ...valida, url: 'https://outro.example/album' }],
            [valida, valida],
        ]) {
            apresentarTextoComMencoes(elemento, texto, [], {}, dados);

            expect(elemento.querySelector('a')).toBeNull();
            expect(elemento.textContent).toBe(texto);
        }

        for (const endereco of [
            'javascript:alert(1)',
            'ftp://example.com',
            'https://utilizador:senha@example.com',
            'https://999.999.999.999/',
        ]) {
            apresentarTextoComMencoes(elemento, endereco, [], {}, [
                ligacao('', endereco),
            ]);

            expect(elemento.querySelector('a')).toBeNull();
            expect(elemento.textContent).toBe(endereco);
        }
    });

    it('mantem texto simples perante metadados de mencoes inconsistentes', () => {
        const elemento = document.createElement('p');
        const texto = 'https://example.com/album';

        apresentarTextoComMencoes(elemento, texto, [
            mencao(7, 999),
        ], {}, [
            ligacao('', texto),
        ]);

        expect(elemento.querySelector('a, span')).toBeNull();
        expect(elemento.textContent).toBe(texto);
    });

    it('nao reconhece automaticamente URLs sem metadados do servidor', () => {
        const elemento = document.createElement('p');
        const texto = 'https://example.com www.example.org';

        apresentarTextoComMencoes(elemento, texto, [], {});

        expect(elemento.querySelector('a')).toBeNull();
        expect(elemento.textContent).toBe(texto);
    });

    it('preserva mencoes validas quando os metadados das ligacoes sao invalidos', () => {
        const elemento = document.createElement('p');
        const texto = '@Álvaro https://example.com';

        apresentarTextoComMencoes(elemento, texto, [
            mencao(7, 0),
        ], {
            7: '/utilizadores/7/perfil',
        }, [
            ligacao('@Álvaro ', 'https://example.com', 'javascript:alert(1)'),
        ]);

        expect(elemento.querySelectorAll('a')).toHaveLength(1);
        expect(elemento.querySelector('a').getAttribute('href'))
            .toBe('/utilizadores/7/perfil');
        expect(elemento.querySelector('.ligacao-comentario')).toBeNull();
        expect(elemento.textContent).toBe(texto);
    });
});

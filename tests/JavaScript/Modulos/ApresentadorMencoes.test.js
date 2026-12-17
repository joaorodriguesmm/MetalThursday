import { describe, expect, it } from 'vitest';
import { apresentarTextoComMencoes } from '../../../resources/js/modulos/ApresentadorMencoes.js';

const mencao = (utilizador_id, inicio, comprimento = 7) => ({ utilizador_id, inicio, comprimento });

describe('ApresentadorMencoes', () => {
    it('distingue homónimos e preserva texto Unicode sem inferir associações', () => {
        const elemento = document.createElement('p');
        const texto = '🤘 @Álvaro e @Álvaro, @Álvaro.';
        apresentarTextoComMencoes(elemento, texto, [mencao(12, 12), mencao(7, 2)]);
        const destaques = [...elemento.querySelectorAll('[data-mencao-utilizador]')];
        expect(destaques.map((destaque) => destaque.dataset.mencaoUtilizador)).toEqual(['7', '12']);
        expect(elemento.textContent).toBe(texto);
    });

    it('não interpreta HTML e preserva quebras de linha', () => {
        const elemento = document.createElement('p');
        apresentarTextoComMencoes(elemento, '@<img>\n<script>alert(1)</script>', [mencao(7, 0, 6)]);
        expect(elemento.querySelector('img, script')).toBeNull();
        expect(elemento.querySelector('span').textContent).toBe('@<img>');

        apresentarTextoComMencoes(elemento, '@<img>', [mencao(7, 0, 6)], {
            7: '/utilizadores/7/perfil',
        });
        expect(elemento.querySelector('img')).toBeNull();
        expect(elemento.querySelector('a').textContent).toBe('@<img>');
        expect(elemento.querySelector('a').getAttribute('aria-label')).toBe('@<img> (abre num novo separador)');

        apresentarTextoComMencoes(elemento, '@<img>\n<script>alert(1)</script>', [mencao(7, 0, 6)]);
        expect(elemento.querySelectorAll('br')).toHaveLength(1);
    });

    it('remove destaques antigos após uma edição sem menções', () => {
        const elemento = document.createElement('p');
        apresentarTextoComMencoes(elemento, '@Álvaro', [mencao(7, 0)]);
        apresentarTextoComMencoes(elemento, '@Álvaro', []);
        expect(elemento.querySelector('span')).toBeNull();
        expect(elemento.textContent).toBe('@Álvaro');
    });

    it('recusa integralmente posições sobrepostas ou inválidas', () => {
        const elemento = document.createElement('p');
        const texto = '@Álvaro e @Álvaro';
        for (const dados of [[mencao(1, 0), mencao(2, 0)], [mencao(1, 0), mencao(2, 99)], [mencao('1', 0)], [null], null]) {
            apresentarTextoComMencoes(elemento, texto, dados);
            expect(elemento.querySelector('span')).toBeNull();
            expect(elemento.textContent).toBe(texto);
        }
    });

    it('não associa fragmentos de endereços de e-mail nem menções multilinha', () => {
        const elemento = document.createElement('p');
        apresentarTextoComMencoes(elemento, 'a@Álvaro', [mencao(1, 1)]);
        expect(elemento.querySelector('span')).toBeNull();
        apresentarTextoComMencoes(elemento, '@Ál\nvaro', [mencao(1, 0, 8)]);
        expect(elemento.querySelector('span')).toBeNull();
        expect(elemento.querySelectorAll('br')).toHaveLength(1);
    });
    it('liga apenas o perfil autorizado e conserva o rótulo original', () => {
        const elemento = document.createElement('p');
        apresentarTextoComMencoes(elemento, '@Álvaro e @Álvaro', [mencao(7, 0), mencao(8, 10)], {
            7: '/utilizadores/7/perfil',
        });
        expect(elemento.querySelector('a').getAttribute('href')).toBe('/utilizadores/7/perfil');
        expect(elemento.querySelector('a').getAttribute('target')).toBe('_blank');
        expect(elemento.querySelector('a').getAttribute('rel')).toBe('noopener noreferrer');
        expect(elemento.querySelector('a').getAttribute('aria-label')).toBe('@Álvaro (abre num novo separador)');
        expect(elemento.querySelector('span').hasAttribute('target')).toBe(false);
        expect(elemento.querySelector('span').hasAttribute('aria-label')).toBe(false);
        expect(elemento.querySelector('a').textContent).toBe('@Álvaro');
        expect(elemento.querySelector('span').dataset.mencaoUtilizador).toBe('8');
        apresentarTextoComMencoes(elemento, '@Álvaro', [mencao(7, 0)], []);
        expect(elemento.querySelector('a')).toBeNull();
        expect(elemento.querySelector('span').textContent).toBe('@Álvaro');
    });

    it('recusa endereços externos, perigosos ou de outro utilizador', () => {
        const elemento = document.createElement('p');
        for (const endereco of ['javascript:alert(1)', '//exemplo.pt/utilizadores/7/perfil', '/utilizadores/8/perfil', '/utilizadores/7/perfil?x=1']) {
            apresentarTextoComMencoes(elemento, '@Álvaro', [mencao(7, 0)], { 7: endereco });
            expect(elemento.querySelector('a')).toBeNull();
            expect(elemento.querySelector('span').textContent).toBe('@Álvaro');
        }
    });
});

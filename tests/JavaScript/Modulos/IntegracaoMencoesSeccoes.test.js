import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import axios from '../../../resources/js/modulos/ClienteHttp.js';
import IntegracaoMencoesSeccoes from '../../../resources/js/modulos/IntegracaoMencoesSeccoes.js';

vi.mock('../../../resources/js/modulos/ClienteHttp.js', () => ({ default: { get: vi.fn() } }));

const mencao = { utilizador_id: 7, inicio: 0, comprimento: 7 };

describe('Integração de menções nas secções', () => {
    let formulario;
    function secao(indice, texto, mencoes) {
        const elemento = document.createElement('section');
        const campo = document.createElement('textarea');
        campo.name = `seccoes[${indice}][descricao]`;
        campo.defaultValue = texto;
        campo.dataset.enderecoMencoes = '/utilizadores/mencoes';
        campo.dataset.mencoesOriginais = JSON.stringify(mencoes);
        elemento.append(campo);
        formulario.append(elemento);
        return campo;
    }
    function editar(campo, inicio, fim, texto) {
        campo.setSelectionRange(inicio, fim);
        campo.dispatchEvent(new InputEvent('beforeinput', { bubbles: true, inputType: 'insertText' }));
        campo.setRangeText(texto, inicio, fim, 'end');
        campo.dispatchEvent(new InputEvent('input', { bubbles: true, inputType: 'insertText' }));
    }
    const dados = () => [...new FormData(formulario).entries()].filter(([nome]) => nome.endsWith('[mencoes]'));
    beforeEach(() => {
        vi.useFakeTimers();
        vi.clearAllMocks();
        formulario = document.createElement('form');
        document.body.append(formulario);
    });
    afterEach(() => {
        formulario.replaceChildren();
        formulario.remove();
        vi.useRealTimers();
    });
    it('mantém as posições Unicode e as listas explícitas por secção', () => {
        const campo = secao(0, '@Álvaro', [mencao]);
        secao(1, 'Texto', []);
        const gestor = new IntegracaoMencoesSeccoes(formulario);
        expect(new IntegracaoMencoesSeccoes(formulario)).toBe(gestor);
        editar(campo, 0, 0, '  🤘 ');
        expect(dados()).toEqual([
            ['seccoes[0][mencoes]', JSON.stringify([{ ...mencao, inicio: 2 }])],
            ['seccoes[1][mencoes]', '[]'],
        ]);
    });
    it('inicializa uma secção dinâmica e seleciona o destinatário', async () => {
        const gestor = new IntegracaoMencoesSeccoes(formulario);
        const campo = secao(3, '@Á', []);
        gestor.inicializar(campo.parentElement);
        gestor.inicializar(campo.parentElement);
        axios.get.mockResolvedValue({ data: { utilizadores: [{ id: 7, nome: 'Álvaro' }] } });
        campo.setSelectionRange(2, 2);
        campo.focus();
        await vi.advanceTimersByTimeAsync(250);
        formulario.querySelector('[role="option"]').click();
        expect(dados()).toEqual([['seccoes[3][mencoes]', JSON.stringify([mencao])]]);
        expect(campo.value).toBe('@Álvaro ');
    });
    it('reordena sem trocar associações e elimina os campos removidos', async () => {
        const primeiro = secao(0, '@Álvaro', [mencao]);
        const segundo = secao(1, '@Álvaro', [{ ...mencao, utilizador_id: 8 }]);
        new IntegracaoMencoesSeccoes(formulario);
        formulario.prepend(segundo.parentElement);
        await Promise.resolve();
        expect(dados().map(([nome]) => nome)).toEqual(['seccoes[1][mencoes]', 'seccoes[0][mencoes]']);
        primeiro.parentElement.remove();
        await Promise.resolve();
        expect(primeiro.hasAttribute('aria-autocomplete')).toBe(false);
        expect(dados()).toEqual([['seccoes[1][mencoes]', JSON.stringify([{ ...mencao, utilizador_id: 8 }])]]);
    });
    it('preserva omissões e rejeita dados inválidos até à remoção explícita', () => {
        secao(0, '@Álvaro', null);
        secao(1, '@Álvaro', [{ ...mencao, inicio: 99 }]);
        new IntegracaoMencoesSeccoes(formulario);
        expect(dados()).toEqual([['seccoes[1][mencoes]', 'mencoes_por_recuperar']]);
        formulario.querySelector('button').click();
        expect(dados()[0]).toEqual(['seccoes[0][mencoes]', '[]']);
    });
    it('não reativa associações inválidas quando o texto passa a corresponder aos intervalos antigos', async () => {
        const campo = secao(0, '@Álvaro', [{ ...mencao, inicio: 2 }]);
        const gestor = new IntegracaoMencoesSeccoes(formulario);
        expect(dados()[0][1]).toBe('mencoes_por_recuperar');

        editar(campo, 0, 0, 'X ');
        expect(campo.value).toBe('X @Álvaro');
        gestor.sincronizar();
        expect(dados()[0][1]).toBe('mencoes_por_recuperar');

        formulario.querySelector('button').click();
        expect(dados()[0][1]).toBe('[]');
        expect(campo.value).toBe('X @Álvaro');

        formulario.reset();
        await Promise.resolve();
        expect(dados()[0][1]).toBe('mencoes_por_recuperar');
    });
    it('repõe as associações originais e continua a sincronizar depois de reset', async () => {
        const campo = secao(0, '@Álvaro', [mencao]);
        new IntegracaoMencoesSeccoes(formulario);
        editar(campo, 1, 2, 'A');
        expect(dados()[0][1]).toBe('[]');
        formulario.reset();
        await Promise.resolve();
        expect(dados()[0][1]).toBe(JSON.stringify([mencao]));
        editar(campo, 0, 0, '🤘 ');
        expect(dados()[0][1]).toBe(JSON.stringify([{ ...mencao, inicio: 2 }]));
    });
});

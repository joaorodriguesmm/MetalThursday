import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import EditorMencoes from '../../../resources/js/modulos/EditorMencoes.js';

const utilizadores = [{ id: 7, nome: 'Álvaro' }, { id: 8, nome: 'Álvaro' }];

describe('EditorMencoes', () => {
    let campo;
    let editor;
    let pesquisar;

    function criar(texto = '', mencoes = []) {
        campo.value = texto;
        editor = new EditorMencoes(campo, { pesquisar, mencoes, atraso: 10 });
        campo.setSelectionRange(texto.length, texto.length);
        campo.focus();
    }

    function editar(inicio, fim, insercao, tipo = 'insertText') {
        campo.setSelectionRange(inicio, fim);
        campo.dispatchEvent(new InputEvent('beforeinput', { bubbles: true, inputType: tipo }));
        campo.setRangeText(insercao, inicio, fim, 'end');
        campo.dispatchEvent(new InputEvent('input', { bubbles: true, inputType: tipo }));
    }

    const opcoes = () => [...document.querySelectorAll('[role="option"]')];
    const tecla = key => campo.dispatchEvent(new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true }));
    const aguardar = () => vi.advanceTimersByTimeAsync(10);

    beforeEach(() => {
        vi.useFakeTimers();
        campo = document.createElement('textarea');
        document.body.append(campo);
        pesquisar = vi.fn().mockResolvedValue(utilizadores);
    });

    afterEach(() => {
        editor?.destruir();
        campo.remove();
        editor = null;
        vi.useRealTimers();
    });

    it('pesquisa com atraso e seleciona homónimos pelo teclado', async () => {
        criar('🤘 @Á');
        expect(pesquisar).not.toHaveBeenCalled();
        await aguardar();
        expect(pesquisar).toHaveBeenCalledWith('Á', expect.any(AbortSignal));
        expect(opcoes().map(opcao => opcao.textContent)).toEqual(['Álvaro#7', 'Álvaro#8']);
        expect(tecla('ArrowDown')).toBe(false);
        expect(campo.getAttribute('aria-activedescendant')).toBe(opcoes()[1].id);
        expect(tecla('Enter')).toBe(false);
        expect(campo.value).toBe('🤘 @Álvaro ');
        expect(editor.obterDadosSubmissao()).toEqual({ texto: '🤘 @Álvaro', mencoes: [{ utilizador_id: 8, inicio: 2, comprimento: 7 }] });
        expect(opcoes()).toHaveLength(0);
    });

    it('seleciona com o rato e preserva o texto literal sem HTML', async () => {
        pesquisar.mockResolvedValue([{ id: 9, nome: '<img>' }]);
        criar('@');
        await aguardar();
        expect(opcoes()[0].querySelector('img')).toBeNull();
        expect(opcoes()[0].textContent).toBe('<img>');
        opcoes()[0].click();
        expect(campo.value).toBe('@<img> ');
        expect(editor.obterDadosSubmissao().mencoes[0].utilizador_id).toBe(9);
    });

    it('fecha com Escape sem inserir uma menção ou propagar a tecla', async () => {
        criar('@');
        await aguardar();
        const propagar = vi.fn();
        document.body.addEventListener('keydown', propagar);
        try {
            expect(tecla('Escape')).toBe(false);
            expect(propagar).not.toHaveBeenCalled();
            expect(opcoes()).toHaveLength(0);
            expect(campo.value).toBe('@');
            expect(tecla('Enter')).toBe(true);
        } finally {
            document.body.removeEventListener('keydown', propagar);
        }
    });

    it('preserva atalhos de seleção e navegação quando existem sugestões', async () => {
        criar('@');
        await aguardar();
        const ativo = campo.getAttribute('aria-activedescendant');
        for (const modificador of ['shiftKey', 'ctrlKey', 'altKey', 'metaKey']) {
            for (const key of ['ArrowDown', 'ArrowUp', 'Enter']) {
                expect(campo.dispatchEvent(new KeyboardEvent('keydown', {
                    key, [modificador]: true, bubbles: true, cancelable: true,
                }))).toBe(true);
            }
        }
        expect(campo.getAttribute('aria-activedescendant')).toBe(ativo);
        expect(campo.value).toBe('@');
    });

    it('não interceta Enter quando as sugestões deixaram de corresponder ao cursor', async () => {
        criar('@Á');
        await aguardar();
        campo.setSelectionRange(0, 0);
        expect(tecla('Enter')).toBe(true);
        expect(campo.value).toBe('@Á');
        expect(opcoes()).toHaveLength(0);
        expect(campo.hasAttribute('aria-activedescendant')).toBe(false);
    });

    it('mantém a região de estado disponível independentemente da lista', async () => {
        criar();
        const estado = document.querySelector('[role="status"]');
        expect(estado.getAttribute('aria-atomic')).toBe('true');
        expect(estado.closest('[hidden]')).toBeNull();
        editar(0, 0, '@');
        expect(estado.textContent).toBe('A pesquisar utilizadores…');
        await aguardar();
        expect(estado.textContent).toBe('2 sugestões disponíveis.');
        tecla('Escape');
        expect(estado.textContent).toBe('');
        expect(estado.closest('[hidden]')).toBeNull();
        editor.destruir();
        expect(estado.isConnected).toBe(false);
    });

    it('posiciona as sugestões num painel flutuante e mantém o anúncio separado', async () => {
        criar('@');
        const painel = document.querySelector('.painel-mencoes');
        const lista = painel.querySelector('[role="listbox"]');
        const mensagem = painel.querySelector('.painel-mencoes__mensagem');
        const estado = document.querySelector('[role="status"]');
        expect(painel.hidden).toBe(false);
        expect(lista.hidden).toBe(true);
        expect(mensagem.textContent).toBe('A pesquisar utilizadores…');
        await aguardar();
        expect(painel.style.position).toBe('fixed');
        expect(lista.hidden).toBe(false);
        expect(mensagem.hidden).toBe(true);
        expect(estado.classList.contains('visually-hidden')).toBe(true);
        expect(estado.textContent).toBe('2 sugestões disponíveis.');
        expect(estado.closest('.painel-mencoes')).toBeNull();
        tecla('Escape');
        expect(painel.hidden).toBe(true);
        expect(lista.hidden).toBe(true);
        expect(painel.hasAttribute('data-popper-placement')).toBe(false);
        editor.destruir();
        expect(painel.isConnected).toBe(false);
    });

    it('mostra um estado compacto quando não existem sugestões', async () => {
        pesquisar.mockResolvedValue([]);
        criar('@');
        await aguardar();
        const painel = document.querySelector('.painel-mencoes');
        expect(painel.hidden).toBe(false);
        expect(painel.querySelector('[role="listbox"]').hidden).toBe(true);
        const mensagem = painel.querySelector('.painel-mencoes__mensagem');
        expect(mensagem.hidden).toBe(false);
        expect(mensagem.textContent).toBe('Nenhum utilizador encontrado.');
        campo.blur();
        expect(painel.hidden).toBe(true);
    });

    it('ignora respostas tardias depois de alterar o termo e perder o foco', async () => {
        let resolver;
        pesquisar.mockImplementationOnce(() => new Promise(resolve => { resolver = resolve; }));
        criar('@A');
        await aguardar();
        editar(2, 2, 'l');
        await aguardar();
        expect(opcoes()).toHaveLength(2);
        resolver([{ id: 99, nome: 'Antigo' }]);
        await Promise.resolve();
        expect(opcoes().map(opcao => opcao.textContent)).toEqual(['Álvaro#7', 'Álvaro#8']);
        campo.blur();
        expect(opcoes()).toHaveLength(0);
    });

    it('apresenta estados de lista vazia e erro de pesquisa', async () => {
        pesquisar.mockResolvedValueOnce([]).mockRejectedValueOnce(new Error('Sem ligação'));
        criar('@A');
        await aguardar();
        expect(document.body.textContent).toContain('Nenhum utilizador encontrado.');
        editar(2, 2, 'b');
        await aguardar();
        expect(document.body.textContent).toContain('Não foi possível pesquisar utilizadores.');
    });

    it('desloca ocorrências e elimina a associação quando o interior é editado', () => {
        criar('@Álvaro', [{ utilizador_id: 7, inicio: 0, comprimento: 7 }]);
        editar(0, 0, '🤘 ');
        expect(editor.obterDadosSubmissao().mencoes[0].inicio).toBe(2);
        editar(4, 5, 'Á');
        expect(editor.obterDadosSubmissao().mencoes).toEqual([]);
    });

    it('preserva associações quando uma edição anunciada não acontece', () => {
        criar('@Álvaro', [{ utilizador_id: 7, inicio: 0, comprimento: 7 }]);
        campo.setSelectionRange(1, 2);
        campo.dispatchEvent(new InputEvent('beforeinput', { bubbles: true, inputType: 'insertText' }));
        expect(editor.obterDadosSubmissao().mencoes).toEqual([{ utilizador_id: 7, inicio: 0, comprimento: 7 }]);
    });

    it('não adivinha identidades numa alteração sem beforeinput', () => {
        criar('@Álvaro', [{ utilizador_id: 7, inicio: 0, comprimento: 7 }]);
        campo.value = 'Outro @Álvaro';
        campo.dispatchEvent(new Event('input', { bubbles: true }));
        expect(editor.obterDadosSubmissao().mencoes).toEqual([]);
        expect(document.body.textContent).toContain('Seleciona novamente os utilizadores.');
    });

    it('não pesquisa enquanto existe composição de texto', async () => {
        criar();
        campo.dispatchEvent(new Event('compositionstart'));
        editar(0, 0, '@Á');
        await aguardar();
        expect(pesquisar).not.toHaveBeenCalled();
        campo.dispatchEvent(new Event('compositionend'));
        await aguardar();
        expect(pesquisar).toHaveBeenCalledTimes(1);
    });

    it('repõe o conteúdo e destrói os elementos e os pedidos pendentes', async () => {
        criar('@');
        editor.repor('Novo');
        await aguardar();
        expect(pesquisar).not.toHaveBeenCalled();
        expect(editor.obterDadosSubmissao()).toEqual({ texto: 'Novo', mencoes: [] });
        editar(0, 4, '@');
        editor.destruir();
        await aguardar();
        expect(pesquisar).not.toHaveBeenCalled();
        expect(document.querySelector('[role="listbox"]')).toBeNull();
        expect(campo.hasAttribute('aria-controls')).toBe(false);
    });
});

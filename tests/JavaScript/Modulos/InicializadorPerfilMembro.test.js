import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
} from 'vitest';

import inicializarPerfilMembro
    from '../../../resources/js/modulos/InicializadorPerfilMembro.js';

function criarEditor(campo, limite) {
    return `
        <div
            data-editor-preferencias
            data-maximo-preferencias="${limite}"
            data-comprimento-maximo="120"
        >
            <input type="hidden" name="${campo}" value="">
            <input data-entrada-preferencia>

            <button type="button" data-adicionar-preferencia>
                Adicionar
            </button>

            <div data-lista-preferencias></div>
            <div data-estado-preferencias></div>
            <div data-erro-preferencia></div>

            <template data-modelo-preferencia>
                <span data-preferencia>
                    <span data-texto-preferencia></span>

                    <input
                        type="hidden"
                        name="${campo}[]"
                        data-valor-preferencia
                    >

                    <button type="button" data-remover-preferencia>
                        Remover
                    </button>
                </span>
            </template>
        </div>
    `;
}

describe('Inicialização do perfil de membro', () => {
    let formulario;
    let generos;
    let bandas;

    function adicionar(editor, valor) {
        editor.querySelector('[data-entrada-preferencia]').value = valor;

        editor.querySelector('[data-adicionar-preferencia]').click();
    }

    beforeEach(() => {
        document.body.innerHTML = `
            <form
                id="formulario-perfil-membro"
                data-formulario-perfil-membro
                data-maximo-ligacoes="2"
            >
                <textarea data-altura-automatica rows="2"></textarea>

                ${criarEditor('generos', 2)}
                ${criarEditor('bandas', 3)}

                <input type="hidden" name="ligacoes" value="">

                <button type="button" data-adicionar-ligacao>
                    Adicionar ligação
                </button>

                <div data-lista-ligacoes></div>

                <template data-modelo-ligacao>
                    <div data-ligacao>
                        <input data-campo-ligacao="titulo">
                        <input data-campo-ligacao="url">

                        <button type="button" data-remover-ligacao>
                            Remover
                        </button>
                    </div>
                </template>
            </form>
        `;

        formulario = document.querySelector('[data-formulario-perfil-membro]');

        [generos, bandas] = formulario.querySelectorAll(
            '[data-editor-preferencias]',
        );
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('permite introduzir nomes livres e normaliza os espacos', () => {
        inicializarPerfilMembro();

        adicionar(generos, '  Atmospheric   Black Metal  ');
        adicionar(bandas, 'Banda inexistente no catálogo');

        const dados = new FormData(formulario);

        expect(dados.getAll('generos[]')).toEqual(['Atmospheric Black Metal']);
        expect(dados.getAll('bandas[]')).toEqual(['Banda inexistente no catálogo']);
    });

    it('adiciona uma etiqueta atraves da tecla Enter', () => {
        inicializarPerfilMembro();

        const entrada = bandas.querySelector('[data-entrada-preferencia]');

        entrada.value = 'Opeth';

        const evento = new KeyboardEvent('keydown', {
            key: 'Enter',
            bubbles: true,
            cancelable: true,
        });

        entrada.dispatchEvent(evento);

        expect(evento.defaultPrevented).toBe(true);
        expect(new FormData(formulario).getAll('bandas[]')).toEqual(['Opeth']);
    });

    it('rejeita duplicados sem distinguir maiusculas e minusculas', () => {
        inicializarPerfilMembro();

        adicionar(bandas, 'Opeth');
        adicionar(bandas, 'OPETH');

        expect(new FormData(formulario).getAll('bandas[]')).toEqual(['Opeth']);

        expect(
            bandas.querySelector('[data-erro-preferencia]').textContent,
        ).toContain('já foi adicionada');
    });

    it('respeita os limites e atualiza o contador', () => {
        inicializarPerfilMembro();

        adicionar(generos, 'Death Metal');
        adicionar(generos, 'Thrash Metal');

        expect(
            generos.querySelector('[data-adicionar-preferencia]').disabled,
        ).toBe(true);

        expect(
            generos.querySelector('[data-estado-preferencias]').textContent,
        ).toBe('2 de 2 preferências.');

        generos.querySelector('[data-remover-preferencia]').click();

        expect(
            generos.querySelector('[data-adicionar-preferencia]').disabled,
        ).toBe(false);

        expect(
            new FormData(formulario).getAll('generos[]'),
        ).toEqual(['Thrash Metal']);
    });

    it('preserva a submissao de listas expressamente vazias', () => {
        inicializarPerfilMembro();

        adicionar(bandas, 'Opeth');

        bandas.querySelector('[data-remover-preferencia]').click();

        const dados = new FormData(formulario);

        expect(dados.get('generos')).toBe('');
        expect(dados.get('bandas')).toBe('');
        expect(dados.getAll('generos[]')).toEqual([]);
        expect(dados.getAll('bandas[]')).toEqual([]);
    });

    it('guarda a preferencia em edicao ao submeter o formulario', () => {
        inicializarPerfilMembro();

        bandas.querySelector('[data-entrada-preferencia]').value = 'Agalloch';

        const evento = new Event('submit', {
            bubbles: true,
            cancelable: true,
        });

        formulario.dispatchEvent(evento);

        expect(evento.defaultPrevented).toBe(false);
        expect(new FormData(formulario).getAll('bandas[]')).toEqual(['Agalloch']);
    });

    it('impede a submissao de uma preferencia invalida', () => {
        inicializarPerfilMembro();

        bandas.querySelector('[data-entrada-preferencia]').value = '<script>';

        const evento = new Event('submit', {
            bubbles: true,
            cancelable: true,
        });

        formulario.dispatchEvent(evento);

        expect(evento.defaultPrevented).toBe(true);
        expect(new FormData(formulario).getAll('bandas[]')).toEqual([]);
        expect(bandas.querySelector('script')).toBeNull();
    });

    it('preserva a adicao e remocao de ligacoes externas', () => {
        inicializarPerfilMembro();

        const botao = formulario.querySelector('[data-adicionar-ligacao]');

        botao.click();
        botao.click();
        botao.click();

        expect(formulario.querySelectorAll('[data-ligacao]')).toHaveLength(2);

        formulario.querySelectorAll('[data-remover-ligacao]')
            .forEach((remover) => remover.click());

        expect(formulario.querySelectorAll('[data-ligacao]')).toHaveLength(0);
    });

    it('ajusta a altura da biografia quando o texto muda', () => {
        const campo = formulario.querySelector('textarea');

        Object.defineProperty(campo, 'scrollHeight', {
            configurable: true,
            value: 100,
        });

        inicializarPerfilMembro();

        expect(campo.style.height).toBe('100px');

        Object.defineProperty(campo, 'scrollHeight', {
            configurable: true,
            value: 65,
        });

        campo.dispatchEvent(new Event('input'));

        expect(campo.style.height).toBe('65px');
    });

    it('nao interfere quando o formulario esta indisponivel', () => {
        document.body.replaceChildren();

        expect(() => inicializarPerfilMembro()).not.toThrow();
    });
});

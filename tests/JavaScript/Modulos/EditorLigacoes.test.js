import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
} from 'vitest';

import {
    inicializarEditorLigacoes,
} from '../../../resources/js/modulos/EditorLigacoes.js';

describe('Editor reutilizável de ligações', () => {
    let formulario;
    let adicionar;
    let lista;

    beforeEach(() => {
        document.body.innerHTML = `
            <form>
                <button type="button" data-adicionar-ligacao>
                    Adicionar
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

        formulario = document.querySelector('form');
        adicionar = formulario.querySelector('[data-adicionar-ligacao]');
        lista = formulario.querySelector('[data-lista-ligacoes]');
    });

    afterEach(() => {
        document.body.replaceChildren();
    });

    it('respeita o limite de ligacoes configurado', () => {
        inicializarEditorLigacoes(formulario, 2, false);

        adicionar.click();
        adicionar.click();
        adicionar.click();

        expect(lista.children).toHaveLength(2);
    });

    it('reindexa as ligacoes apos remover uma linha', () => {
        inicializarEditorLigacoes(formulario, 10, false);

        adicionar.click();
        adicionar.click();

        lista.children[1]
            .querySelector('[data-campo-ligacao="titulo"]')
            .value = 'Bandcamp';

        lista.children[0]
            .querySelector('[data-remover-ligacao]')
            .click();

        const campo = lista.querySelector(
            '[data-campo-ligacao="titulo"]',
        );

        expect(lista.children).toHaveLength(1);
        expect(campo.name).toBe('ligacoes[0][titulo]');
        expect(campo.value).toBe('Bandcamp');
    });

    it('permite remover todas as ligacoes do perfil de membro', () => {
        inicializarEditorLigacoes(formulario, 10, false);

        adicionar.click();

        lista.querySelector('[data-remover-ligacao]').click();

        expect(lista.children).toHaveLength(0);
    });

    it('preserva a ultima linha quando configurado para artistas', () => {
        inicializarEditorLigacoes(formulario, 50, true);

        adicionar.click();

        const campo = lista.querySelector(
            '[data-campo-ligacao="titulo"]',
        );

        campo.value = 'Site oficial';

        lista.querySelector('[data-remover-ligacao]').click();

        expect(lista.children).toHaveLength(1);
        expect(campo.value).toBe('');
    });

    it('permite voltar a adicionar ligacoes depois de limpar a lista', () => {
        inicializarEditorLigacoes(formulario, 10, false);

        adicionar.click();

        lista.querySelector('[data-remover-ligacao]').click();

        adicionar.click();

        expect(lista.children).toHaveLength(1);

        expect(
            lista.querySelector('[data-campo-ligacao="titulo"]').name,
        ).toBe('ligacoes[0][titulo]');

        expect(
            lista.querySelector('[data-campo-ligacao="url"]').name,
        ).toBe('ligacoes[0][url]');
    });

    it('coloca o foco no titulo da nova ligacao', () => {
        inicializarEditorLigacoes(formulario, 10, false);

        adicionar.click();

        expect(document.activeElement).toBe(
            lista.querySelector('[data-campo-ligacao="titulo"]'),
        );
    });
});

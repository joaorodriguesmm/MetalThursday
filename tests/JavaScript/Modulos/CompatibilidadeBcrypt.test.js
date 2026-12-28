// @vitest-environment jsdom

import { describe, expect, it } from 'vitest';

import ValidadorFormulario
    from '../../../resources/js/modulos/ValidadorFormulario';

describe('Compatibilidade das palavras-passe com o bcrypt', () => {
    it.each([
        ['Aa1#' + 'a'.repeat(68), true],
        ['Aa1#' + 'a'.repeat(69), false],
        ['Aa1#' + 'é'.repeat(34), true],
        ['Aa1#' + 'é'.repeat(35), false],
        [' MetalThursday#2026 ', true],
        ['Aa1#' + 'a'.repeat(68) + ' ', false],
        ['MetalThursday#2026\0', false],
    ])('valida a palavra-passe em bytes', (valor, esperado) => {
        document.body.innerHTML = `
            <form>
                <input type="password" name="palavra_passe">
            </form>
        `;

        const formulario = document.querySelector('form');
        const campo = formulario.querySelector('input');
        const regras = ['obrigatorio', 'compativel_bcrypt'];

        campo.value = valor;

        const validador = new ValidadorFormulario(formulario, {
            regras: {
                palavra_passe: regras,
            },
        });

        expect(validador.validarCampoPorNome(
            'palavra_passe',
            regras,
            {},
        )).toBe(esperado);

        expect(campo.value).toBe(valor);
    });
});

import { describe, expect, it } from 'vitest';
import inicializarValidacaoCriacaoConvite
    from '../../../resources/js/modulos/ValidacaoCriacaoConvite.js';
import inicializarValidacaoEmailRecuperacao
    from '../../../resources/js/modulos/ValidacaoEmailRecuperacao.js';

function submeter(formulario) {
    return formulario.dispatchEvent(new Event('submit', {
        bubbles: true,
        cancelable: true,
    }));
}

function alterar(campo, valor) {
    campo.value = valor;
    campo.dispatchEvent(new Event('input', { bubbles: true }));
}

function criarFormularioConvite() {
    document.body.innerHTML = `
        <form>
            <input id="nome" name="nome_convidado" maxlength="255">
            <div class="invalid-feedback" id="erro-nome"></div>
            <input id="email" name="email_destino" type="email" maxlength="255">
            <div class="invalid-feedback" id="erro-email"></div>
            <input id="expira" name="expira_em" type="datetime-local" min="2027-01-01T10:00">
            <div class="invalid-feedback" id="erro-expira"></div>
        </form>`;

    const formulario = document.querySelector('form');
    inicializarValidacaoCriacaoConvite(formulario);
    return formulario;
}

describe('Validação dos formulários de autenticação', () => {
    it('impede o reenvio sem e-mail ou com e-mail inválido', () => {
        document.body.innerHTML = `
            <form>
                <input id="email" name="email" type="email" maxlength="255">
                <div class="invalid-feedback" id="erro-email"></div>
            </form>`;
        const formulario = document.querySelector('form');
        const email = formulario.elements.namedItem('email');

        inicializarValidacaoEmailRecuperacao(formulario);
        expect(formulario.noValidate).toBe(true);
        expect(submeter(formulario)).toBe(false);
        expect(email.getAttribute('aria-invalid')).toBe('true');

        alterar(email, 'invalido');
        expect(submeter(formulario)).toBe(false);
        expect(document.getElementById('erro-email').textContent).toContain('válido');

        alterar(email, 'membro@example.com');
        expect(email.hasAttribute('aria-invalid')).toBe(false);
        expect(submeter(formulario)).toBe(true);
    });

    it('exige o nome, mas permite um convite sem destinatário específico ou expiração', () => {
        const formulario = criarFormularioConvite();
        const nome = formulario.elements.namedItem('nome_convidado');

        expect(submeter(formulario)).toBe(false);
        expect(nome.classList.contains('is-invalid')).toBe(true);

        alterar(nome, 'Pessoa convidada');
        expect(nome.hasAttribute('aria-invalid')).toBe(false);
        expect(submeter(formulario)).toBe(true);
    });

    it('valida o destinatário opcional quando preenchido', () => {
        const formulario = criarFormularioConvite();
        const email = formulario.elements.namedItem('email_destino');
        alterar(formulario.elements.namedItem('nome_convidado'), 'Pessoa convidada');

        alterar(email, 'invalido');
        expect(submeter(formulario)).toBe(false);
        expect(email.classList.contains('is-invalid')).toBe(true);

        alterar(email, 'membro@example.com');
        expect(email.hasAttribute('aria-invalid')).toBe(false);
        expect(submeter(formulario)).toBe(true);
    });

    it('impede uma expiração inferior ao mínimo apresentado pelo servidor', () => {
        const formulario = criarFormularioConvite();
        const expiracao = formulario.elements.namedItem('expira_em');
        alterar(formulario.elements.namedItem('nome_convidado'), 'Pessoa convidada');

        alterar(expiracao, '2027-01-01T09:59');
        expect(submeter(formulario)).toBe(false);
        expect(expiracao.classList.contains('is-invalid')).toBe(true);

        alterar(expiracao, '2027-01-01T10:00');
        expect(expiracao.hasAttribute('aria-invalid')).toBe(false);
        expect(submeter(formulario)).toBe(true);

        alterar(expiracao, '');
        expect(submeter(formulario)).toBe(true);
    });
});

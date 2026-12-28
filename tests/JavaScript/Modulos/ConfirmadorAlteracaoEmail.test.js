import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import Modal from 'bootstrap/js/dist/modal';

import inicializarConfirmadorAlteracaoEmail
    from '../../../resources/js/modulos/ConfirmadorAlteracaoEmail';

describe('Confirmação da alteração do endereço de e-mail', () => {
    let formulario;
    let email;
    let palavraPasse;
    let elementoModal;
    let guardar;
    let confirmar;

    function submeter(acionador = guardar) {
        const evento = new SubmitEvent('submit', {
            bubbles: true,
            cancelable: true,
            submitter: acionador,
        });

        formulario.dispatchEvent(evento);

        return evento.defaultPrevented;
    }

    beforeEach(() => {
        document.body.innerHTML = `
            <form id="formulario-atualizar-perfil">
                <input
                    id="email"
                    name="email"
                    value="membro@example.test"
                    data-email-atual="membro@example.test"
                >

                <button id="guardar" type="submit">
                    Guardar
                </button>

                <div
                    id="modal-confirmar-alteracao-email"
                    class="modal"
                    tabindex="-1"
                >
                    <div class="modal-dialog">
                        <div class="modal-content">
                            <input
                                id="palavra-passe-atual-email"
                                name="palavra_passe_atual"
                                type="password"
                            >

                            <div id="erro-palavra-passe-email"></div>

                            <button
                                type="submit"
                                data-confirmar-alteracao-email
                            >
                                Confirmar
                            </button>
                        </div>
                    </div>
                </div>
            </form>
        `;

        formulario = document.querySelector(
            '#formulario-atualizar-perfil',
        );

        email = document.querySelector('#email');

        palavraPasse = document.querySelector(
            '#palavra-passe-atual-email',
        );

        elementoModal = document.querySelector(
            '#modal-confirmar-alteracao-email',
        );

        guardar = document.querySelector('#guardar');

        confirmar = document.querySelector(
            '[data-confirmar-alteracao-email]',
        );
    });

    afterEach(() => {
        const modal = Modal.getInstance(elementoModal);

        modal?.hide();
        modal?.dispose();

        document.body.innerHTML = '';

        vi.restoreAllMocks();
    });

    it('permite guardar sem alterar o e-mail', () => {
        inicializarConfirmadorAlteracaoEmail();

        expect(submeter()).toBe(false);
        expect(palavraPasse.disabled).toBe(true);
        expect(elementoModal.classList.contains('show')).toBe(false);
    });

    it('ignora diferenças de capitalização e espaços exteriores', () => {
        inicializarConfirmadorAlteracaoEmail();

        email.value = ' MEMBRO@EXAMPLE.TEST ';

        expect(submeter()).toBe(false);
        expect(palavraPasse.disabled).toBe(true);
    });

    it('solicita a palavra-passe quando o e-mail muda', () => {
        inicializarConfirmadorAlteracaoEmail();

        email.value = 'novo@example.test';

        expect(submeter()).toBe(true);
        expect(elementoModal.classList.contains('show')).toBe(true);
        expect(palavraPasse.disabled).toBe(false);
        expect(document.activeElement).toBe(palavraPasse);
    });

    it('impede a confirmação sem palavra-passe', () => {
        inicializarConfirmadorAlteracaoEmail();

        email.value = 'novo@example.test';

        submeter();

        expect(submeter(confirmar)).toBe(true);
        expect(palavraPasse.classList.contains('is-invalid')).toBe(true);
    });

    it('permite a submissão após confirmação explícita', () => {
        inicializarConfirmadorAlteracaoEmail();

        email.value = 'novo@example.test';
        submeter();

        palavraPasse.value = 'palavra-passe-de-teste';

        expect(submeter(confirmar)).toBe(false);

        expect(
            new FormData(formulario).get('palavra_passe_atual'),
        ).toBe('palavra-passe-de-teste');
    });

    it('impede submissões repetidas após confirmação', () => {
        inicializarConfirmadorAlteracaoEmail();

        email.value = 'novo@example.test';
        submeter();

        palavraPasse.value = 'palavra-passe-de-teste';

        expect(submeter(confirmar)).toBe(false);
        expect(submeter(confirmar)).toBe(true);
    });

    it('limpa a palavra-passe ao cancelar sem perder o e-mail', () => {
        inicializarConfirmadorAlteracaoEmail();

        email.value = 'novo@example.test';
        submeter();

        palavraPasse.value = 'palavra-passe-de-teste';

        Modal.getInstance(elementoModal).hide();

        expect(email.value).toBe('novo@example.test');
        expect(palavraPasse.value).toBe('');
        expect(palavraPasse.disabled).toBe(true);
        expect(document.activeElement).toBe(guardar);

        expect(submeter()).toBe(true);
    });

    it('não solicita confirmação de um formulário inválido', () => {
        formulario.addEventListener('submit', (evento) => {
            evento.preventDefault();
        });

        inicializarConfirmadorAlteracaoEmail();

        email.value = 'novo@example.test';

        expect(submeter()).toBe(true);
        expect(elementoModal.classList.contains('show')).toBe(false);
    });

    it('reabre a janela quando o servidor devolve um erro', () => {
        email.value = 'novo@example.test';

        palavraPasse.classList.add('is-invalid');

        inicializarConfirmadorAlteracaoEmail();

        expect(elementoModal.classList.contains('show')).toBe(true);
        expect(palavraPasse.value).toBe('');
        expect(palavraPasse.disabled).toBe(false);
    });

    it('permite confirmar através da tecla Enter', () => {
        inicializarConfirmadorAlteracaoEmail();

        email.value = 'novo@example.test';
        submeter();

        const pedido = vi.spyOn(formulario, 'requestSubmit')
            .mockImplementation(() => {});

        palavraPasse.dispatchEvent(
            new KeyboardEvent('keydown', {
                key: 'Enter',
                bubbles: true,
                cancelable: true,
            }),
        );

        expect(pedido).toHaveBeenCalledWith(confirmar);
    });

    it('ignora páginas sem formulário de perfil', () => {
        document.body.innerHTML = '';

        expect(
            () => inicializarConfirmadorAlteracaoEmail(),
        ).not.toThrow();
    });
});

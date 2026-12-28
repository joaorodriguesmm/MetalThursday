import Modal from 'bootstrap/js/dist/modal';

/**
 * Solicita a confirmação da palavra-passe apenas quando
 * o endereço de e-mail foi alterado.
 *
 * A validação definitiva permanece no servidor.
 */
export default function inicializarConfirmadorAlteracaoEmail(
    raiz = document,
) {
    const formulario = raiz.querySelector(
        '#formulario-atualizar-perfil',
    );

    const elementoModal = raiz.querySelector(
        '#modal-confirmar-alteracao-email',
    );

    if (!formulario || !elementoModal) {
        return;
    }

    const email = formulario.querySelector('#email');

    const palavraPasse = elementoModal.querySelector(
        '#palavra-passe-atual-email',
    );

    const erro = elementoModal.querySelector(
        '#erro-palavra-passe-email',
    );

    const confirmar = elementoModal.querySelector(
        '[data-confirmar-alteracao-email]',
    );

    if (
        !email
        || !palavraPasse
        || !erro
        || !confirmar
        || email.dataset.emailAtual === undefined
    ) {
        return;
    }

    const normalizar = (valor) => valor.trim().toLowerCase();

    const emailAtual = normalizar(email.dataset.emailAtual);

    const modal = Modal.getOrCreateInstance(elementoModal);

    let aberto = false;
    let submetido = false;
    let acionador = null;

    function emailAlterado() {
        return normalizar(email.value) !== emailAtual;
    }

    function limparErro() {
        palavraPasse.classList.remove('is-invalid');
        palavraPasse.removeAttribute('aria-invalid');
        erro.classList.remove('d-block');
        erro.textContent = '';
    }

    function apresentarErro(mensagem) {
        palavraPasse.classList.add('is-invalid');
        palavraPasse.setAttribute('aria-invalid', 'true');
        erro.classList.add('d-block');
        erro.textContent = mensagem;
        palavraPasse.focus();
    }

    function abrirModal() {
        aberto = true;
        palavraPasse.disabled = false;
        modal.show();
    }

    palavraPasse.value = '';
    palavraPasse.disabled = true;

    elementoModal.addEventListener('shown.bs.modal', () => {
        palavraPasse.focus();
    });

    elementoModal.addEventListener('hidden.bs.modal', () => {
        aberto = false;
        submetido = false;
        palavraPasse.value = '';
        palavraPasse.disabled = true;

        limparErro();

        if (acionador?.isConnected) {
            acionador.focus();
        } else {
            email.focus();
        }
    });

    palavraPasse.addEventListener('input', limparErro);

    palavraPasse.addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter' && aberto) {
            evento.preventDefault();
            formulario.requestSubmit(confirmar);
        }
    });

    formulario.addEventListener('submit', (evento) => {
        if (evento.defaultPrevented) {
            return;
        }

        if (submetido) {
            evento.preventDefault();

            return;
        }

        if (!emailAlterado()) {
            palavraPasse.value = '';
            palavraPasse.disabled = true;

            return;
        }

        if (
            aberto
            && evento.submitter === confirmar
        ) {
            if (palavraPasse.value === '') {
                evento.preventDefault();

                apresentarErro(
                    'Por favor, insere a tua palavra-passe atual.',
                );

                return;
            }

            submetido = true;

            return;
        }

        evento.preventDefault();

        if (!aberto) {
            acionador = evento.submitter;
            limparErro();
            abrirModal();
        }
    });

    if (
        emailAlterado()
        && palavraPasse.classList.contains('is-invalid')
    ) {
        abrirModal();
    }
}

/**
 * Inicializa um editor de preferências musicais de introdução livre.
 *
 * Os nomes são enviados como uma lista de campos HTML.
 * A validação definitiva permanece no servidor.
 *
 * @param {HTMLElement} editor Editor das preferências.
 *
 * @returns {{confirmar: Function}} Operação de confirmação do valor em edição.
 *
 * @since 2.0.0
 */
export default function inicializarEditorPreferenciasMusicais(editor) {
    const lista = editor.querySelector('[data-lista-preferencias]');
    const entrada = editor.querySelector('[data-entrada-preferencia]');
    const adicionar = editor.querySelector('[data-adicionar-preferencia]');
    const modelo = editor.querySelector('[data-modelo-preferencia]');
    const estado = editor.querySelector('[data-estado-preferencias]');
    const erro = editor.querySelector('[data-erro-preferencia]');

    const limite = Number(editor.dataset.maximoPreferencias);
    const comprimentoMaximo = Number(editor.dataset.comprimentoMaximo);

    if (
        !(lista instanceof HTMLElement)
        || !(entrada instanceof HTMLInputElement)
        || !(adicionar instanceof HTMLButtonElement)
        || !(modelo instanceof HTMLTemplateElement)
        || !(estado instanceof HTMLElement)
        || !(erro instanceof HTMLElement)
        || !Number.isSafeInteger(limite)
        || limite < 1
        || !Number.isSafeInteger(comprimentoMaximo)
        || comprimentoMaximo < 1
    ) {
        throw new TypeError('O editor de preferências musicais não é válido.');
    }

    function obterValores() {
        return Array.from(
            lista.querySelectorAll('[data-valor-preferencia]'),
            (campo) => campo.value,
        );
    }

    function atualizarEstado() {
        const quantidade = obterValores().length;

        estado.textContent = `${quantidade} de ${limite} preferências.`;

        adicionar.disabled = quantidade >= limite;
    }

    function limparErro() {
        entrada.classList.remove('is-invalid');
        entrada.removeAttribute('aria-invalid');

        erro.textContent = '';
        erro.classList.remove('d-block');
    }

    function apresentarErro(mensagem) {
        erro.textContent = mensagem;
        erro.classList.add('d-block');
        erro.setAttribute('role', 'alert');

        entrada.classList.add('is-invalid');
        entrada.setAttribute('aria-invalid', 'true');
        entrada.focus();

        return false;
    }

    function confirmar() {
        const original = entrada.value;
        const valor = original.trim().replace(/\s+/gu, ' ');

        if (valor === '') {
            entrada.value = '';

            return true;
        }

        const invalido = Array.from(original).some((caractere) => {
            const codigo = caractere.charCodeAt(0);

            return codigo < 32
                || codigo === 127
                || caractere === '<'
                || caractere === '>';
        });

        if (invalido) {
            return apresentarErro('O nome contém caracteres inválidos.');
        }

        if (Array.from(valor).length > comprimentoMaximo) {
            return apresentarErro(
                `O nome não pode exceder ${comprimentoMaximo} caracteres.`,
            );
        }

        const valores = obterValores();

        if (valores.some(
            (existente) =>
                existente.toLocaleLowerCase('pt-PT')
                === valor.toLocaleLowerCase('pt-PT'),
        )) {
            return apresentarErro('Esta preferência já foi adicionada.');
        }

        if (valores.length >= limite) {
            return apresentarErro(`Podes adicionar até ${limite} preferências.`);
        }

        const fragmento = modelo.content.cloneNode(true);
        const linha = fragmento.querySelector('[data-preferencia]');
        const texto = fragmento.querySelector('[data-texto-preferencia]');
        const campo = fragmento.querySelector('[data-valor-preferencia]');
        const remover = fragmento.querySelector('[data-remover-preferencia]');

        if (
            !(linha instanceof HTMLElement)
            || !(texto instanceof HTMLElement)
            || !(campo instanceof HTMLInputElement)
            || !(remover instanceof HTMLButtonElement)
        ) {
            throw new TypeError('O modelo da etiqueta não é válido.');
        }

        texto.textContent = valor;
        campo.value = valor;
        remover.setAttribute('aria-label', `Remover ${valor}`);

        lista.append(linha);

        entrada.value = '';

        limparErro();
        atualizarEstado();

        return true;
    }

    adicionar.addEventListener('click', () => {
        if (confirmar()) {
            entrada.focus();
        }
    });

    entrada.addEventListener('keydown', (evento) => {
        if (evento.key === 'Enter' && !evento.isComposing) {
            evento.preventDefault();

            confirmar();
        }
    });

    entrada.addEventListener('input', limparErro);

    lista.addEventListener('click', (evento) => {
        if (!(evento.target instanceof Element)) {
            return;
        }

        const botao = evento.target.closest('[data-remover-preferencia]');
        const linha = botao?.closest('[data-preferencia]');

        if (
            botao instanceof HTMLButtonElement
            && linha instanceof HTMLElement
            && lista.contains(linha)
        ) {
            linha.remove();

            limparErro();
            atualizarEstado();

            entrada.focus();
        }
    });

    atualizarEstado();

    return {
        confirmar,
    };
}

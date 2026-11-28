/** Acrescenta texto simples, preservando as quebras de linha. */
function acrescentarTexto(elemento, texto) {
    texto.split(/\r\n|\r|\n/u).forEach((linha, indice) => {
        if (indice > 0) {
            elemento.append(document.createElement('br'));
        }
        elemento.append(document.createTextNode(linha));
    });
}

/**
 * Valida as posições Unicode e apresenta apenas as menções recebidas do servidor.
 * Nunca interpreta o conteúdo nem os metadados como HTML.
 * Uma lista inconsistente degrada-se integralmente para texto simples.
 */
export function apresentarTextoComMencoes(elemento, texto, mencoes = [], perfisMencionados = {}) {
    const simples = () => {
        elemento.replaceChildren();
        acrescentarTexto(elemento, texto);
    };
    if (!Array.isArray(mencoes) || mencoes.length === 0 || mencoes.length > 50
        || mencoes.some((mencao) => !mencao
            || !Number.isSafeInteger(mencao.utilizador_id) || mencao.utilizador_id < 1
            || !Number.isSafeInteger(mencao.inicio) || mencao.inicio < 0
            || !Number.isSafeInteger(mencao.comprimento) || mencao.comprimento < 2)) {
        simples();
        return;
    }

    const caracteres = Array.from(texto);
    const fragmento = document.createDocumentFragment();
    const limite = /[\p{L}\p{N}\p{M}_@]/u;
    let posicao = 0;

    for (const mencao of [...mencoes].sort((a, b) => a.inicio - b.inicio)) {
        const { utilizador_id: identificador, inicio, comprimento } = mencao;
        if (inicio < posicao || inicio > caracteres.length
            || comprimento > caracteres.length - inicio) {
            simples();
            return;
        }

        const fim = inicio + comprimento;
        const rotulo = caracteres.slice(inicio, fim).join('');
        if (!rotulo.startsWith('@') || /[\r\n]/u.test(rotulo)
            || limite.test(caracteres[inicio - 1] ?? '')
            || limite.test(caracteres[fim] ?? '')) {
            simples();
            return;
        }

        acrescentarTexto(fragmento, caracteres.slice(posicao, inicio).join(''));
        const endereco = perfisMencionados && typeof perfisMencionados === 'object'
            && Object.hasOwn(perfisMencionados, identificador)
            ? perfisMencionados[identificador] : null;
        const perfilDisponivel = typeof endereco === 'string'
            && /^\/(?!\/)(?:[A-Za-z0-9._%~/-]+\/)?utilizadores\/[1-9]\d*\/perfil$/u.test(endereco)
            && endereco.endsWith(`/utilizadores/${identificador}/perfil`);
        const destaque = document.createElement(perfilDisponivel ? 'a' : 'span');
        if (perfilDisponivel) {
            destaque.setAttribute('href', endereco);
        }
        destaque.className = 'fw-semibold mencao-utilizador';
        destaque.dataset.mencaoUtilizador = String(identificador);
        destaque.textContent = rotulo;
        fragmento.append(destaque);
        posicao = fim;
    }

    acrescentarTexto(fragmento, caracteres.slice(posicao).join(''));
    elemento.replaceChildren(fragmento);
}

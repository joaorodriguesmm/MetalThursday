/**
 * Coordena as escritas relacionadas com audições e conteúdos guardados.
 *
 * A coordenação abrange toda a página, uma vez que a mesma identidade
 * musical pode estar associada a diferentes MetalThursdays.
 *
 * Operações sobre conteúdos guardados distintos continuam permitidas.
 * A coordenação individual dessas identidades pertence ao respetivo gestor.
 *
 * @since 2.0.0
 */

let guardadosPendentes = 0;
let audicoesOuEliminacoesPendentes = 0;

const publicacoesPendentes = new Set();

/**
 * Identifica a publicação mesmo quando o cartão é substituído.
 *
 * @param {HTMLElement|null} cartao Cartão associado à operação.
 * @returns {string|HTMLElement|null} Identidade da publicação.
 */
function obterChavePublicacao(cartao) {
    if (!(cartao instanceof HTMLElement)) {
        return null;
    }

    return cartao.id.trim() || cartao;
}

/**
 * Reserva uma operação de escrita sobre conteúdos guardados.
 *
 * @returns {Function|null} Função de libertação ou null quando impedida.
 */
export function iniciarOperacaoGuardados() {
    if (audicoesOuEliminacoesPendentes > 0) {
        return null;
    }

    guardadosPendentes++;

    let libertada = false;

    return () => {
        if (!libertada) {
            libertada = true;
            guardadosPendentes--;
        }
    };
}

/**
 * Reserva uma audição, avaliação ou eliminação de MetalThursday.
 * @param {HTMLElement|null} cartao Cartão associado à operação.
 *
 * @returns {Function|null} Função de libertação ou null quando impedida.
 */
export function iniciarOperacaoAudicaoOuEliminacao(cartao = null) {
    const chave = obterChavePublicacao(cartao);

    if (
        guardadosPendentes > 0
        || cartao?.dataset.estadoAvaliacaoIncerto === 'true'
        || (chave !== null && publicacoesPendentes.has(chave))
    ) {
        return null;
    }

    if (chave !== null) {
        publicacoesPendentes.add(chave);
    }

    audicoesOuEliminacoesPendentes++;

    let libertada = false;

    return () => {
        if (!libertada) {
            libertada = true;
            audicoesOuEliminacoesPendentes--;

            if (chave !== null) {
                publicacoesPendentes.delete(chave);
            }
        }
    };
}

/**
 * Indica se existem escritas de audicoes, eliminacoes ou guardados em curso.
 *
 * @returns {boolean} Verdadeiro quando existem operacoes pendentes.
 */
export function existemOperacoesAudicaoPendentes() {
    return guardadosPendentes > 0
        || audicoesOuEliminacoesPendentes > 0;
}

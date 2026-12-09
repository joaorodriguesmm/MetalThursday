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
 * Reserva uma audição ou uma eliminação de MetalThursday.
 *
 * @returns {Function|null} Função de libertação ou null quando impedida.
 */
export function iniciarOperacaoAudicaoOuEliminacao() {
    if (guardadosPendentes > 0) {
        return null;
    }

    audicoesOuEliminacoesPendentes++;

    let libertada = false;

    return () => {
        if (!libertada) {
            libertada = true;
            audicoesOuEliminacoesPendentes--;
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

/**
 * Valida os estados dos conteúdos guardados devolvidos por audições
 * manuais e avaliações.
 *
 * @since 2.0.0
 */

export const TIPOS_CONTEUDO = Object.freeze([
    'metal_thursday',
    'lancamento',
    'musica',
]);

/**
 * Valida integralmente os estados antes de qualquer atualização.
 *
 * @param {unknown} estados Estados devolvidos pelo servidor.
 * @returns {Set<string>|null} Identidades validadas ou null.
 */
export function validarEstadosGuardados(estados) {
    if (!Array.isArray(estados)) {
        return null;
    }

    const chaves = new Set();

    for (const estado of estados) {
        if (
            estado === null
            || typeof estado !== 'object'
            || Array.isArray(estado)
            || !TIPOS_CONTEUDO.includes(estado.tipo_conteudo)
            || !Number.isSafeInteger(estado.identificador_conteudo)
            || estado.identificador_conteudo < 1
            || estado.guardado_para_ouvir_mais_tarde !== false
        ) {
            return null;
        }

        const chave = `${estado.tipo_conteudo}:${estado.identificador_conteudo}`;

        if (chaves.has(chave)) {
            return null;
        }

        chaves.add(chave);
    }

    return chaves;
}

/**
 * Abre apenas a lista de faixas que contém o destino e coloca-o em foco.
 * A navegação normal mantém o estado predefinido de todas as listas.
 *
 * @returns {void}
 */
export default function navegarParaMusicaFavorita() {
    const fragmento = window.location.hash;

    const correspondencia = /^#(?:musica-seccao-([1-9]\d*)|faixa-([1-9]\d*)-([1-9]\d*))$/u
        .exec(fragmento);

    if (correspondencia === null) {
        return;
    }

    const destino = document.getElementById(fragmento.slice(1));

    if (!(destino instanceof HTMLElement) || !destino.hasAttribute('data-destino-favorito')) {
        // A faixa pode ter sido alterada entretanto. Não destacar outra música.
        const seccao = document.getElementById(`seccao-${correspondencia[1] ?? correspondencia[2]}`);

        if (seccao instanceof HTMLElement) {
            seccao.focus({ preventScroll: true });
            seccao.scrollIntoView({ block: 'center' });
        }

        return;
    }

    const lista = destino.closest('details[data-lista-faixas]');

    if (lista instanceof HTMLDetailsElement) {
        lista.open = true;
    }

    destino.focus({ preventScroll: true });
    destino.scrollIntoView({ block: 'center' });
}

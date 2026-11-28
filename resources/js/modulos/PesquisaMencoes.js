/** Coordena pesquisas assíncronas sem aceitar resultados de pedidos obsoletos. */
export default class PesquisaMencoes {
    #pesquisar;
    #controlador = null;
    #versao = 0;

    constructor(pesquisar) {
        this.#pesquisar = pesquisar;
    }

    cancelar() {
        this.#versao += 1;
        this.#controlador?.abort();
        this.#controlador = null;
    }

    /**
     * Devolve null quando o pedido deixou de ser atual. Um erro do pedido
     * atual é propagado para a interface, que decide como o apresentar.
     */
    async obter(termo) {
        this.cancelar();
        const versao = this.#versao;
        const controlador = new AbortController();
        this.#controlador = controlador;

        try {
            const resultados = await this.#pesquisar(termo, controlador.signal);
            return versao === this.#versao ? resultados : null;
        } catch (erro) {
            if (versao !== this.#versao) {
                return null;
            }

            throw erro;
        } finally {
            if (versao === this.#versao) {
                this.#controlador = null;
            }
        }
    }
}

import axios from './ClienteHttp';
import GestorAlertas from './GestorAlertas';

const SELETOR_BOTAO = 'button[data-botao-favorito-musica]';

const MENSAGEM_ESTADO_INCERTO =
    'Não foi possível confirmar o estado dos favoritos desta música. '
    + 'Atualiza a página antes de tentares novamente.';

/**
 * Gere os favoritos pessoais pela identidade canónica da música.
 *
 * Cada pedido usa a secção que apresenta a música, mas bloqueia e
 * sincroniza todas as representações dessa música na página.
 *
 * @since 2.0.0
 */
export default class GestorFavoritosMusicas {
    constructor(contentor = document.body) {
        this.contentor = contentor;
        this.pedidos = new Set();
        this.estados = new Map();
        this.ativo = true;

        this.tratadorClique = (evento) => {
            if (!(evento.target instanceof Element)) {
                return;
            }

            const botao = evento.target.closest(SELETOR_BOTAO);

            if (!(botao instanceof HTMLButtonElement)
                || !this.contentor.contains(botao)) {
                return;
            }

            evento.preventDefault();

            void this.alternar(botao);
        };

        this.contentor.addEventListener('click', this.tratadorClique);

        this.observador = new MutationObserver((alteracoes) => {
            for (const alteracao of alteracoes) {
                for (const elemento of alteracao.addedNodes) {
                    if (!(elemento instanceof Element)) {
                        continue;
                    }

                    if (elemento.matches(SELETOR_BOTAO)) {
                        this.prepararBotao(elemento);
                    }

                    elemento.querySelectorAll(SELETOR_BOTAO)
                        .forEach((botao) => this.prepararBotao(botao));
                }
            }
        });

        this.observador.observe(this.contentor, {
            childList: true,
            subtree: true,
        });

        this.obterBotoes().forEach((botao) => this.prepararBotao(botao));
    }

    normalizarIdentificador(valor) {
        if (typeof valor !== 'string' || !/^[1-9]\d*$/.test(valor)) {
            return null;
        }

        const identificador = Number(valor);

        return Number.isSafeInteger(identificador) ? identificador : null;
    }

    /**
     * Valida a identidade da música, a origem e o endereço do pedido.
     */
    obterDados(botao) {
        if (!(botao instanceof HTMLButtonElement)) {
            return null;
        }

        const musica = this.normalizarIdentificador(
            botao.dataset.identificadorMusica,
        );

        const seccao = this.normalizarIdentificador(
            botao.dataset.identificadorSeccao,
        );

        const valorEndereco = botao.dataset.enderecoFavorito;

        if (musica === null || seccao === null
            || typeof valorEndereco !== 'string'
            || valorEndereco.trim() === '') {
            return null;
        }

        let endereco;

        try {
            endereco = new URL(valorEndereco, window.location.href);
        } catch {
            return null;
        }

        if (endereco.origin !== window.location.origin
            || endereco.username !== ''
            || endereco.password !== ''
            || endereco.search !== ''
            || endereco.hash !== ''
            || !endereco.pathname.endsWith(`/musicas-favoritas/seccoes/${seccao}`)) {
            return null;
        }

        return { musica, endereco: endereco.href };
    }

    obterBotoes(musica = null) {
        return Array.from(this.contentor.querySelectorAll(SELETOR_BOTAO))
            .filter((botao) => botao.isConnected
                && (musica === null || this.obterDados(botao)?.musica === musica));
    }

    prepararBotao(botao) {
        if (!this.ativo || !botao.isConnected
            || !this.contentor.contains(botao)) {
            return;
        }

        const dados = this.obterDados(botao);

        if (dados === null) {
            botao.disabled = true;

            return;
        }

        if (this.pedidos.has(dados.musica)) {
            this.definirOcupado(botao);

            return;
        }

        if (this.estados.has(dados.musica)) {
            this.apresentarEstado(botao, this.estados.get(dados.musica));

            return;
        }

        botao.disabled = !['true', 'false'].includes(botao.dataset.estadoFavorito);
        botao.removeAttribute('aria-busy');
    }

    definirOcupado(botao) {
        botao.disabled = true;
        botao.setAttribute('aria-busy', 'true');
    }

    /**
     * Um estado nulo representa uma operação cujo resultado é desconhecido.
     */
    apresentarEstado(botao, favorita) {
        const confirmado = typeof favorita === 'boolean';
        const ativa = favorita === true;
        const valor = confirmado ? String(favorita) : 'desconhecido';

        botao.dataset.estadoFavorito = valor;

        if (confirmado) {
            botao.setAttribute('aria-pressed', valor);
        } else {
            botao.removeAttribute('aria-pressed');
        }

        botao.classList.toggle('btn-primary', ativa);
        botao.classList.toggle('btn-secondary', !ativa);

        const mensagem = ativa
            ? 'Remover dos favoritos'
            : 'Adicionar aos favoritos';

        botao.title = confirmado
            ? mensagem
            : 'Atualiza a página para confirmar o estado.';

        const icone = botao.querySelector('[data-icone-favorito-musica]');

        if (icone !== null) {
            icone.classList.toggle('bi-star', confirmado && !ativa);
            icone.classList.toggle('bi-star-fill', ativa);
            icone.classList.toggle('bi-question-circle', !confirmado);
        }

        const texto = botao.querySelector('[data-texto-favorito-musica]');

        if (texto !== null) {
            texto.textContent = confirmado
                ? (ativa ? 'Nos favoritos' : 'Adicionar aos favoritos')
                : 'Por confirmar';
        }

        botao.removeAttribute('aria-busy');
        botao.disabled = !confirmado;
    }

    /**
     * Envia o estado desejado explicitamente e só apresenta o resultado
     * depois de validar a identidade e o estado devolvidos pelo servidor.
     */
    async alternar(botao) {
        if (!this.ativo
            || !(botao instanceof HTMLButtonElement)
            || !botao.isConnected
            || !this.contentor.contains(botao)
            || botao.disabled) {
            return;
        }

        const dados = this.obterDados(botao);
        const estado = botao.dataset.estadoFavorito;

        if (dados === null || this.pedidos.has(dados.musica)
            || !['true', 'false'].includes(estado)) {
            return;
        }

        const favorita = estado === 'false';

        this.pedidos.add(dados.musica);
        this.obterBotoes(dados.musica)
            .forEach((elemento) => this.definirOcupado(elemento));

        let confirmado = null;

        try {
            const resposta = await axios.post(
                dados.endereco,
                {
                    musica_id: dados.musica,
                    estado_desejado: favorita,
                },
                { timeout: 15000 },
            );

            if (resposta.data?.musica_id === dados.musica
                && resposta.data?.favorita === favorita) {
                confirmado = favorita;
            }
        } catch {
            // A escrita pode ter sido concluída antes da falha de comunicação.
        } finally {
            this.pedidos.delete(dados.musica);
        }

        if (!this.ativo) {
            return;
        }

        this.estados.set(dados.musica, confirmado);

        this.obterBotoes(dados.musica)
            .forEach((elemento) => this.apresentarEstado(elemento, confirmado));

        if (confirmado === null) {
            await GestorAlertas.mostrarErro(MENSAGEM_ESTADO_INCERTO);

            return;
        }

        await GestorAlertas.mostrarSucesso(
            confirmado
                ? 'Música adicionada aos favoritos.'
                : 'Música removida dos favoritos.',
        );
    }

    /**
     * Desativa o gestor sem presumir o cancelamento de escritas remotas.
     */
    destruir() {
        this.ativo = false;
        this.observador.disconnect();
        this.contentor.removeEventListener('click', this.tratadorClique);

        this.obterBotoes().forEach((botao) => {
            botao.disabled = true;
            botao.removeAttribute('aria-busy');
        });

        this.estados.clear();
    }
}

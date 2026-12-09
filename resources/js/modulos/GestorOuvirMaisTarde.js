import axios from './ClienteHttp';
import GestorAlertas from './GestorAlertas';
import { iniciarOperacaoGuardados } from './CoordenadorOperacoesAudicao';

const SELETOR_BOTAO = 'button[data-botao-ouvir-mais-tarde]';

const TIPOS_CONTEUDO = Object.freeze([
    'metal_thursday',
    'lancamento',
    'musica',
]);

const MENSAGEM_ESTADO_INCERTO =
    'Não foi possível confirmar o estado do conteúdo guardado. '
    + 'Atualiza a página antes de tentares novamente.';

/**
 * Gere a lista pessoal de conteúdos para ouvir mais tarde.
 *
 * Os pedidos são coordenados pela identidade canónica do conteúdo,
 * independentemente da MetalThursday ou secção que o apresenta.
 *
 * @since 2.0.0
 */
export default class GestorOuvirMaisTarde {
    constructor(contentor = document.body) {
        this.contentor = contentor;
        this.pedidos = new Map();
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

        this.contentor.addEventListener(
            'click',
            this.tratadorClique,
        );

        this.tratadorSincronizacao = (evento) => {
            if (evento instanceof CustomEvent) {
                this.sincronizarAposAudicao(evento.detail);
            }
        };

        document.addEventListener(
            'metalthursday:guardados-sincronizados',
            this.tratadorSincronizacao,
        );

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

        this.obterBotoes().forEach(
            (botao) => this.prepararBotao(botao),
        );
    }

    /**
     * Normaliza um identificador representavel sem perda de precisao.
     */
    normalizarIdentificador(valor) {
        if (typeof valor !== 'string'
            || !/^[1-9]\d*$/.test(valor)) {
            return null;
        }

        const identificador = Number(valor);

        return Number.isSafeInteger(identificador)
            ? identificador
            : null;
    }

    /**
     * Valida a identidade e o endereco fornecidos pelo servidor.
     */
    obterDados(botao) {
        if (!(botao instanceof HTMLButtonElement)) {
            return null;
        }

        const {
            tipoOrigem,
            identificadorOrigem,
            tipoConteudo,
            identificadorConteudo,
            enderecoOuvirMaisTarde,
        } = botao.dataset;

        const origem = this.normalizarIdentificador(
            identificadorOrigem,
        );

        const conteudo = this.normalizarIdentificador(
            identificadorConteudo,
        );

        if (origem === null
            || conteudo === null
            || !TIPOS_CONTEUDO.includes(tipoConteudo)
            || !['metal-thursday', 'seccao-metal-thursday'].includes(tipoOrigem)
            || typeof enderecoOuvirMaisTarde !== 'string'
            || enderecoOuvirMaisTarde.trim() === '') {
            return null;
        }

        if (tipoOrigem === 'metal-thursday') {
            if (tipoConteudo !== 'metal_thursday'
                || origem !== conteudo) {
                return null;
            }
        } else if (tipoConteudo === 'metal_thursday') {
            return null;
        }

        let endereco;

        try {
            endereco = new URL(
                enderecoOuvirMaisTarde,
                window.location.href,
            );
        } catch {
            return null;
        }

        const caminho = `/ouvir-mais-tarde/${tipoOrigem}/${origem}`;

        if (endereco.origin !== window.location.origin
            || endereco.username !== ''
            || endereco.password !== ''
            || endereco.search !== ''
            || endereco.hash !== ''
            || !endereco.pathname.endsWith(caminho)) {
            return null;
        }

        return {
            chave: `${tipoConteudo}:${conteudo}`,
            tipoConteudo,
            identificadorConteudo: conteudo,
            endereco: endereco.href,
        };
    }

    /**
     * Obtem os botoes atualmente ligados ao contentor.
     */
    obterBotoes(chave = null) {
        return Array.from(
            this.contentor.querySelectorAll(SELETOR_BOTAO),
        ).filter((botao) =>
            botao.isConnected
            && (chave === null
                || this.obterDados(botao)?.chave === chave),
        );
    }

    /**
     * Prepara botoes iniciais e elementos inseridos posteriormente.
     */
    prepararBotao(botao) {
        if (!(botao instanceof HTMLButtonElement)
            || !this.ativo
            || !botao.isConnected) {
            return;
        }

        const dados = this.obterDados(botao);

        if (dados === null) {
            botao.disabled = true;

            return;
        }

        if (this.pedidos.has(dados.chave)) {
            this.definirOcupado(botao);

            return;
        }

        botao.disabled = !['true', 'false'].includes(
            botao.dataset.estadoOuvirMaisTarde,
        );

        botao.removeAttribute('aria-busy');
    }

    definirOcupado(botao) {
        botao.disabled = true;
        botao.setAttribute('aria-busy', 'true');
    }

    /**
     * Apresenta exclusivamente estados confirmados pelo servidor.
     */
    apresentarEstado(botao, guardado) {
        const valor = guardado ? 'true' : 'false';

        botao.dataset.estadoOuvirMaisTarde = valor;
        botao.setAttribute('aria-pressed', valor);

        botao.title = guardado
            ? 'Remover dos guardados'
            : 'Ouvir mais tarde';

        botao.classList.toggle('btn-primary', guardado);
        botao.classList.toggle('btn-secondary', !guardado);

        const icone = botao.querySelector(
            '[data-icone-ouvir-mais-tarde]',
        );

        if (icone !== null) {
            icone.classList.remove('bi-question-circle');
            icone.classList.toggle('bi-bookmark-fill', guardado);
            icone.classList.toggle('bi-bookmark', !guardado);
        }

        const texto = botao.querySelector(
            '[data-texto-ouvir-mais-tarde]',
        );

        if (texto !== null) {
            texto.textContent = guardado
                ? 'Guardado'
                : 'Ouvir mais tarde';
        }

        botao.removeAttribute('aria-busy');
        botao.disabled = false;
    }

    /**
     * Evita apresentar um resultado como confirmado perante uma falha
     * de comunicacao ou uma resposta que nao respeita o contrato.
     */
    apresentarEstadoIncerto(botao) {
        botao.dataset.estadoOuvirMaisTarde = 'desconhecido';

        botao.removeAttribute('aria-pressed');
        botao.removeAttribute('aria-busy');

        botao.title = 'Atualiza a página para confirmar o estado.';

        botao.classList.remove('btn-primary');
        botao.classList.add('btn-secondary');

        const icone = botao.querySelector(
            '[data-icone-ouvir-mais-tarde]',
        );

        if (icone !== null) {
            icone.classList.remove(
                'bi-bookmark',
                'bi-bookmark-fill',
            );

            icone.classList.add('bi-question-circle');
        }

        const texto = botao.querySelector(
            '[data-texto-ouvir-mais-tarde]',
        );

        if (texto !== null) {
            texto.textContent = 'Por confirmar';
        }

        botao.disabled = true;
    }

    /**
     * Guarda ou remove um conteudo com estado desejado explicito.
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

        if (dados === null || this.pedidos.has(dados.chave)) {
            return;
        }

        const estadoAnterior = botao.dataset.estadoOuvirMaisTarde;

        if (!['true', 'false'].includes(estadoAnterior)) {
            return;
        }

        const guardar = estadoAnterior === 'false';

        let estadoConfirmado = null;

        const libertarOperacao = iniciarOperacaoGuardados();

        if (libertarOperacao === null) {
            void GestorAlertas.mostrarAviso(
                'Conclui a audição ou eliminação em curso antes de alterares os conteúdos guardados.',
            );

            return;
        }

        try {
            const pedido = {
                botoes: new Set(this.obterBotoes(dados.chave)),
            };

            this.pedidos.set(dados.chave, pedido);

            pedido.botoes.forEach(
                (elemento) => this.definirOcupado(elemento),
            );

            let confirmado;

            try {
                const resposta = await axios.post(
                    dados.endereco,
                    {
                        estado_desejado: guardar,
                        tipo_conteudo: dados.tipoConteudo,
                        identificador_conteudo: dados.identificadorConteudo,
                    },
                    {
                        timeout: 15000,
                    },
                );

                const resultado = resposta.data;

                if (resultado?.tipo_conteudo !== dados.tipoConteudo
                    || resultado.identificador_conteudo !== dados.identificadorConteudo
                    || resultado.guardado_para_ouvir_mais_tarde !== guardar) {
                    throw new Error('Resposta de guardados inválida.');
                }

                confirmado = true;
            } catch {
                confirmado = false;
            }

            if (!this.ativo
                || this.pedidos.get(dados.chave) !== pedido) {
                return;
            }

            this.pedidos.delete(dados.chave);

            if (confirmado && !pedido.invalidado) {
                estadoConfirmado = {
                    tipo_conteudo: dados.tipoConteudo,
                    identificador_conteudo: dados.identificadorConteudo,
                    guardado_para_ouvir_mais_tarde: guardar,
                };
            }

            const atuais = this.obterBotoes(dados.chave);

            let existemEstadosIncertos = false;

            for (const elemento of atuais) {
                if (confirmado && !pedido.invalidado && pedido.botoes.has(elemento)) {
                    this.apresentarEstado(elemento, guardar);
                } else {
                    this.apresentarEstadoIncerto(elemento);
                    existemEstadosIncertos = true;
                }
            }

            if (atuais.length === 0) {
                return;
            }

            if (existemEstadosIncertos) {
                await GestorAlertas.mostrarErro(
                    MENSAGEM_ESTADO_INCERTO,
                );

                return;
            }

            await GestorAlertas.mostrarSucesso(
                guardar
                    ? 'Conteúdo guardado para ouvir mais tarde.'
                    : 'Conteúdo removido da lista para ouvir mais tarde.',
            );
        } finally {
            libertarOperacao();

            if (this.ativo && estadoConfirmado !== null) {
                this.emitirAtualizacao([estadoConfirmado]);
            }
        }
    }

    /**
     * Valida integralmente os estados antes de alterar os botoes.
     */
    validarEstadosSincronizados(estados) {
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

    /**
     * Sincroniza as identidades canonicas confirmadas pela audicao.
     */
    sincronizarAposAudicao(detalhes) {
        if (!this.ativo) {
            return;
        }

        const chaves = this.validarEstadosSincronizados(
            detalhes?.estados,
        );

        const respostaValida = chaves !== null
            && detalhes?.falha === false;

        let existemEstadosIncertos = false;

        for (const botao of this.obterBotoes()) {
            const dados = this.obterDados(botao);

            if (dados === null) {
                continue;
            }

            if (respostaValida && !chaves.has(dados.chave)) {
                continue;
            }

            const pendente = this.pedidos.get(dados.chave);

            if (pendente !== undefined) {
                pendente.invalidado = true;
                existemEstadosIncertos = true;

                continue;
            }

            if (respostaValida) {
                this.apresentarEstado(botao, false);
            } else {
                this.apresentarEstadoIncerto(botao);
                existemEstadosIncertos = true;
            }
        }

        if (respostaValida && chaves.size > 0) {
            this.emitirAtualizacao(detalhes.estados);
        }

        if (existemEstadosIncertos && detalhes?.falha !== true) {
            void GestorAlertas.mostrarAviso(
                MENSAGEM_ESTADO_INCERTO,
            );
        }
    }


    /**
     * Comunica alteracoes confirmadas aos consumidores da listagem.
     */
    emitirAtualizacao(estados) {
        this.contentor.dispatchEvent(new CustomEvent(
            'metalthursday:guardados-atualizados',
            {
                bubbles: true,
                detail: {
                    estados: estados.map((estado) => ({
                        tipo_conteudo: estado.tipo_conteudo,
                        identificador_conteudo: estado.identificador_conteudo,
                        guardado_para_ouvir_mais_tarde:
                            estado.guardado_para_ouvir_mais_tarde,
                    })),
                },
            },
        ));
    }

    /**
     * Desativa o gestor sem assumir o cancelamento de escritas remotas.
     */
    destruir() {
        this.ativo = false;

        this.observador.disconnect();

        document.removeEventListener(
            'metalthursday:guardados-sincronizados',
            this.tratadorSincronizacao,
        );

        this.contentor.removeEventListener(
            'click',
            this.tratadorClique,
        );

        this.obterBotoes().forEach((botao) => {
            botao.disabled = true;
            botao.removeAttribute('aria-busy');
        });

        this.pedidos.clear();
    }
}

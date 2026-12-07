import axios from './ClienteHttp';

const instancias = new WeakMap();
const SELETOR = '[data-pesquisa-identidade-musical]';

/**
 * Gere a pesquisa e seleção explícita de músicas do catálogo.
 *
 * O estado pertence ao elemento da secção e não ao respetivo índice,
 * permitindo reordenar secções sem perder a identidade selecionada.
 */
export default class GestorIdentidadeMusical {
    constructor(formulario) {
        const anterior = instancias.get(formulario);

        if (anterior) {
            return anterior;
        }

        this.formulario = formulario;
        this.seccoes = new Map();

        this.inicializar(formulario);

        this.observador = new MutationObserver(() => {
            for (const [seccao, estado] of this.seccoes) {
                if (!formulario.contains(seccao)) {
                    estado.pedido?.abort();
                    estado.eventos.abort();
                    this.seccoes.delete(seccao);
                }
            }
        });

        this.observador.observe(formulario, {
            childList: true,
            subtree: true,
        });

        formulario.addEventListener('reset', (evento) => {
            queueMicrotask(() => {
                if (evento.defaultPrevented) {
                    return;
                }

                for (const estado of this.seccoes.values()) {
                    this.cancelarPesquisa(estado);
                    estado.assinatura = this.obterAssinatura(estado);
                    estado.selecaoAnteriorCriacao = '';
                    this.definirSelecao(
                        estado,
                        estado.selecaoOriginal,
                        estado.criacaoOriginal,
                    );
                    this.atualizarInterface(estado);
                }
            });
        });

        instancias.set(formulario, this);
    }

    inicializar(contentor) {
        for (const area of contentor.querySelectorAll(SELETOR)) {
            const seccao = area.closest('.item-seccao');

            if (!(seccao instanceof HTMLElement) || this.seccoes.has(seccao)) {
                continue;
            }

            const endereco = new URL(
                area.dataset.enderecoPesquisaMusica,
                document.baseURI,
            );

            if (endereco.origin !== window.location.origin) {
                throw new TypeError('Endereço de pesquisa musical inválido.');
            }

            const estado = {
                seccao,
                area,
                endereco,
                tipo: seccao.querySelector('.seletor-tipo-seccao'),
                artista: seccao.querySelector('[name$="[artista_id]"]'),
                titulo: seccao.querySelector('[data-campo-titulo-seccao]'),
                campo: area.querySelector('[data-campo-identidade-musical]'),
                criacao: area.querySelector('[data-campo-criar-musica-nova]'),
                criar: area.querySelector('[data-acao-criar-musica-nova]'),
                pesquisar: area.querySelector('[data-acao-pesquisar-musicas]'),
                remover: area.querySelector('[data-acao-remover-selecao-musical]'),
                mensagem: area.querySelector('[data-estado-identidade-musical]'),
                resultados: area.querySelector('[data-resultados-identidade-musical]'),
                eventos: new AbortController(),
                pedido: null,
                assinatura: '',
                selecaoOriginal: '',
                criacaoOriginal: '0',
                selecaoAnteriorCriacao: '',
            };

            if (
                !(estado.tipo instanceof HTMLSelectElement)
                || !(estado.artista instanceof HTMLSelectElement)
                || !(estado.titulo instanceof HTMLInputElement)
                || !(estado.campo instanceof HTMLInputElement)
                || !(estado.criacao instanceof HTMLInputElement)
                || !(estado.criar instanceof HTMLButtonElement)
                || !(estado.pesquisar instanceof HTMLButtonElement)
                || !(estado.remover instanceof HTMLButtonElement)
                || !(estado.mensagem instanceof HTMLElement)
                || !(estado.resultados instanceof HTMLElement)
            ) {
                throw new TypeError('Controlos de identidade musical incompletos.');
            }

            estado.assinatura = this.obterAssinatura(estado);
            estado.selecaoOriginal = estado.campo.value;
            estado.criacaoOriginal = estado.criacao.value;

            this.seccoes.set(seccao, estado);

            const opcoes = { signal: estado.eventos.signal };
            const atualizar = () => this.sincronizarDados(estado);

            estado.tipo.addEventListener('change', atualizar, opcoes);
            estado.artista.addEventListener('change', atualizar, opcoes);
            estado.artista.addEventListener('input', atualizar, opcoes);
            estado.titulo.addEventListener('input', atualizar, opcoes);
            estado.titulo.addEventListener('change', atualizar, opcoes);

            seccao.addEventListener(
                'metal-thursday:estado-seccao-atualizado',
                atualizar,
                opcoes,
            );

            estado.pesquisar.addEventListener(
                'click',
                () => this.pesquisar(estado),
                opcoes,
            );

            estado.criar.addEventListener('click', () => {
                this.sincronizarDados(estado);

                if (!this.podePesquisar(estado) || estado.criacao.value === '1') {
                    return;
                }

                this.cancelarPesquisa(estado);
                estado.selecaoAnteriorCriacao = estado.campo.value;

                this.definirSelecao(estado, '', '1');
                this.atualizarInterface(estado);
                estado.remover.focus();
            }, opcoes);

            estado.remover.addEventListener('click', () => {
                this.sincronizarDados(estado);

                if (estado.criacao.value !== '1') {
                    return;
                }

                this.cancelarPesquisa(estado);
                this.definirSelecao(estado, estado.selecaoAnteriorCriacao);
                estado.selecaoAnteriorCriacao = '';
                this.atualizarInterface(estado);
                estado.criar.focus();
            }, opcoes);

            this.atualizarInterface(estado);
        }
    }

    tipoMusicalAtivo(estado) {
        const opcao = estado.tipo.selectedOptions.item(0);

        return opcao?.dataset.identificadorTipoSeccao === 'musica'
            && opcao?.dataset.exigeDetalhes === 'true';
    }

    obterAssinatura(estado) {
        return JSON.stringify([
            estado.tipo.value,
            estado.artista.value,
            estado.titulo.value.trim(),
        ]);
    }

    podePesquisar(estado) {
        return this.tipoMusicalAtivo(estado)
            && /^[1-9][0-9]*$/.test(estado.artista.value)
            && estado.titulo.value.trim() !== '';
    }

    cancelarPesquisa(estado) {
        estado.pedido?.abort();
        estado.pedido = null;
        estado.resultados.replaceChildren();
        estado.area.removeAttribute('aria-busy');
    }

    definirSelecao(estado, identificador, criarNova = '0') {
        const camposAlterados = [];

        for (const [campo, valor] of [
            [estado.campo, identificador],
            [estado.criacao, criarNova],
        ]) {
            if (campo.value !== valor) {
                campo.value = valor;
                camposAlterados.push(campo);
            }
        }

        if (camposAlterados.length === 0) {
            return;
        }

        estado.area
            .querySelectorAll('[data-erro-identidade-musical]')
            .forEach((erro) => erro.remove());

        // Ambos os valores são atualizados antes de notificar os listeners.
        for (const campo of camposAlterados) {
            campo.dispatchEvent(new Event('input', { bubbles: true }));
            campo.dispatchEvent(new Event('change', { bubbles: true }));
        }
    }

    sincronizarDados(estado) {
        const assinatura = this.obterAssinatura(estado);

        if (assinatura !== estado.assinatura) {
            estado.assinatura = assinatura;
            estado.selecaoAnteriorCriacao = '';
            this.cancelarPesquisa(estado);
            this.definirSelecao(estado, '');
        }

        this.atualizarInterface(estado);
    }

    atualizarInterface(estado) {
        const ativo = this.tipoMusicalAtivo(estado);

        const criarNova = estado.criacao.value === '1';
        const possuiErro = estado.area.querySelector(
            '[data-erro-identidade-musical]',
        ) !== null;

        estado.area.hidden = !ativo && !possuiErro;
        estado.campo.disabled = !ativo;
        estado.criacao.disabled = !ativo;
        estado.pesquisar.hidden = !ativo;
        estado.pesquisar.disabled = !this.podePesquisar(estado)
            || estado.pedido !== null;

        estado.criar.hidden = !ativo || criarNova;
        estado.criar.disabled = !this.podePesquisar(estado)
            || estado.pedido !== null;
        estado.remover.hidden = !ativo || !criarNova;
        estado.remover.disabled = !ativo || !criarNova;

        if (!ativo) {
            estado.mensagem.textContent = '';
            return;
        }

        if (estado.pedido !== null) {
            return;
        }

        if (criarNova) {
            estado.mensagem.textContent =
                'Será criada uma nova identidade musical ao guardar a MetalThursday.';
        } else if (estado.campo.value !== '') {
            estado.mensagem.textContent =
                'Música existente selecionada.';
        } else if (this.podePesquisar(estado)) {
            estado.mensagem.textContent =
                'Pesquisa uma música existente ou escolhe criar uma nova identidade.';
        } else {
            estado.mensagem.textContent =
                'Seleciona o artista e indica o título da música.';
        }
    }

    pedidoAtual(estado, pedido, assinatura) {
        return this.formulario.isConnected
            && this.formulario.contains(estado.seccao)
            && estado.pedido === pedido
            && !pedido.signal.aborted
            && this.tipoMusicalAtivo(estado)
            && this.obterAssinatura(estado) === assinatura;
    }

    async pesquisar(estado) {
        this.sincronizarDados(estado);

        if (!this.podePesquisar(estado)) {
            return;
        }

        this.cancelarPesquisa(estado);

        const pedido = new AbortController();
        const assinatura = this.obterAssinatura(estado);

        estado.pedido = pedido;
        estado.area.setAttribute('aria-busy', 'true');
        estado.pesquisar.disabled = true;
        estado.criar.disabled = true;
        estado.mensagem.textContent = 'A pesquisar músicas existentes…';

        const parametros = {
            artista_id: estado.artista.value,
            titulo: estado.titulo.value.trim(),
        };

        const identificadorMetalThursday =
            this.formulario.dataset.metalThursdayId?.trim() ?? '';

        if (identificadorMetalThursday !== '') {
            parametros.metal_thursday_id = identificadorMetalThursday;
        }

        let mensagemFinal = '';

        try {
            const resposta = await axios.get(estado.endereco.href, {
                params: parametros,
                signal: pedido.signal,
            });

            if (!this.pedidoAtual(estado, pedido, assinatura)) {
                return;
            }

            const resultados = resposta.data?.resultados;

            if (!Array.isArray(resultados)) {
                throw new TypeError('Resposta de pesquisa inválida.');
            }

            const identificadores = new Set();

            for (const musica of resultados) {
                if (
                    !musica
                    || !Number.isSafeInteger(musica.id)
                    || musica.id < 1
                    || typeof musica.titulo !== 'string'
                    || !Array.isArray(musica.lancamentos)
                    || !Array.isArray(musica.aparicoes)
                    || identificadores.has(musica.id)
                ) {
                    throw new TypeError('Resultado musical inválido.');
                }

                identificadores.add(musica.id);
            }

            for (const musica of resultados) {
                estado.resultados.append(
                    this.criarResultado(estado, musica, assinatura, resultados.length > 1),
                );
            }

            if (resultados.length === 0) {
                mensagemFinal = 'Não foram encontradas músicas correspondentes.';
            } else if (resultados.length === 1) {
                mensagemFinal = '1 música encontrada. Seleciona a música pretendida.';
            } else {
                mensagemFinal = `${resultados.length} músicas encontradas. Seleciona a versão pretendida.`;
            }
        } catch {
            if (this.pedidoAtual(estado, pedido, assinatura)) {
                estado.resultados.replaceChildren();
                mensagemFinal = 'Não foi possível pesquisar músicas. Tenta novamente.';
            }
        } finally {
            if (estado.pedido === pedido) {
                const atual = this.pedidoAtual(estado, pedido, assinatura);

                estado.pedido = null;
                estado.area.removeAttribute('aria-busy');

                if (atual) {
                    this.atualizarInterface(estado);
                    estado.mensagem.textContent = mensagemFinal;
                }
            }
        }
    }

    criarResultado(estado, musica, assinatura, apresentarReferencia) {
        const resultado = document.createElement('div');
        resultado.className = 'border rounded p-2';

        const titulo = document.createElement('div');
        titulo.className = 'fw-semibold';
        titulo.textContent = apresentarReferencia
            ? `${musica.titulo} — referência #${musica.id}`
            : musica.titulo;

        resultado.append(titulo);

        for (const lancamento of musica.lancamentos) {
            const referencia = document.createElement('div');
            referencia.className = 'small text-muted';
            referencia.textContent = lancamento.ano === null
                ? lancamento.titulo
                : `${lancamento.titulo} (${lancamento.ano})`;

            resultado.append(referencia);
        }

        for (const aparicao of musica.aparicoes) {
            const referencia = document.createElement('div');
            referencia.className = 'small text-muted';

            const data = String(aparicao.data).split('-').reverse().join('/');

            referencia.textContent = aparicao.ano === null
                ? `MetalThursday de ${data}`
                : `MetalThursday de ${data} — música de ${aparicao.ano}`;

            resultado.append(referencia);
        }

        const botao = document.createElement('button');
        botao.type = 'button';
        botao.className = 'btn btn-primary btn-sm mt-2';
        botao.textContent = 'Selecionar música';

        botao.addEventListener('click', () => {
            if (
                !this.formulario.contains(estado.seccao)
                || !estado.resultados.contains(resultado)
                || !this.tipoMusicalAtivo(estado)
                || this.obterAssinatura(estado) !== assinatura
            ) {
                return;
            }

            this.cancelarPesquisa(estado);
            estado.selecaoAnteriorCriacao = '';
            this.definirSelecao(estado, String(musica.id));
            this.atualizarInterface(estado);
            estado.pesquisar.focus();
        });

        resultado.append(botao);

        return resultado;
    }
}

import Dropdown from 'bootstrap/js/dist/dropdown';
import Modal from 'bootstrap/js/dist/modal';
import EditorMencoes from '../modulos/EditorMencoes.js';
import GestorAlertas from '../modulos/GestorAlertas.js';
import { integrarMensagens, ordenarMensagens } from '../modulos/EstadoMensagensChat';

/**
 * Interface de chat baseada nos endpoints autenticados da aplicação.
 * O cursor de sincronização é independente da sequência das mensagens.
 */
const INTERVALO_MENSAGENS = 3000;
const INTERVALO_CONVERSAS = 10000;

function chaveSubmissao() {
    if (globalThis.crypto?.randomUUID) {
        return globalThis.crypto.randomUUID();
    }
    const bytes = globalThis.crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6] & 15) | 64;
    bytes[8] = (bytes[8] & 63) | 128;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
    return [hex.slice(0, 8), hex.slice(8, 12), hex.slice(12, 16), hex.slice(16, 20), hex.slice(20)].join('-');
}

function elemento(tipo, classe = '', texto = '') {
    const novo = document.createElement(tipo);
    novo.className = classe;
    novo.textContent = texto;
    return novo;
}

function botao(texto, classe = 'btn btn-secondary btn-sm') {
    const novo = elemento('button', classe, texto);
    novo.type = 'button';
    return novo;
}

function configurarBotaoIcone(controlo, icone, descricao) {
    const simbolo = elemento('i', 'bi ' + icone);
    simbolo.setAttribute('aria-hidden', 'true');
    controlo.replaceChildren(simbolo);
    controlo.setAttribute('aria-label', descricao);
    controlo.title = descricao;
}

/**
 * Apresenta as opções de uma mensagem num único menu contextual.
 * O posicionamento fixo do Popper evita que o histórico com deslocamento
 * recorte o menu junto aos limites da área de mensagens.
 */
function menuAcoesMensagem(mensagem, opcoes) {
    const grupo = elemento('div', 'chat-acoes-mensagem ' + (mensagem.propria ? 'dropstart' : 'dropend'));
    const acionador = botao('', 'btn btn-secondary btn-sm chat-menu-acionador');
    const identificadorMenu = 'chat-opcoes-mensagem-' + mensagem.id;
    configurarBotaoIcone(acionador, 'bi-three-dots', 'Opções da mensagem');
    acionador.dataset.acaoMensagem = 'opcoes';
    acionador.dataset.bsToggle = 'dropdown';
    acionador.dataset.bsPopperConfig = JSON.stringify({ strategy: 'fixed' });
    acionador.setAttribute('aria-haspopup', 'menu');
    acionador.setAttribute('aria-expanded', 'false');
    acionador.setAttribute('aria-controls', identificadorMenu);

    const menu = elemento('div', 'dropdown-menu chat-menu-acoes shadow');
    menu.id = identificadorMenu;
    menu.setAttribute('role', 'menu');
    menu.setAttribute('aria-label', 'Opções da mensagem');

    for (const opcao of opcoes) {
        const item = botao('', 'dropdown-item btn btn-sm chat-menu-item ' + (opcao.perigo ? 'btn-danger' : 'btn-secondary'));
        const icone = elemento('i', 'bi ' + opcao.icone);
        icone.setAttribute('aria-hidden', 'true');
        item.append(icone, document.createTextNode(opcao.texto));
        item.setAttribute('role', 'menuitem');
        item.dataset.acaoMensagem = opcao.texto;
        item.addEventListener('click', () => {
            Dropdown.getInstance(acionador)?.hide();
            acionador.focus({ preventScroll: true });
            opcao.executar();
        });
        menu.append(item);
    }

    acionador.addEventListener('shown.bs.dropdown', () => {
        menu.querySelector('button')?.focus({ preventScroll: true });
    });

    grupo.append(acionador, menu);
    return grupo;
}

function dataMensagem(valor) {
    const data = valor ? new Date(valor) : null;
    return data && !Number.isNaN(data.getTime()) ? data : null;
}

function horaMensagem(data) {
    return data ? data.toLocaleTimeString('pt-PT', { hour: '2-digit', minute: '2-digit' }) : '';
}

function designacaoDia(data) {
    const hoje = new Date();
    const ontem = new Date(hoje);
    ontem.setDate(hoje.getDate() - 1);

    if (data.toDateString() === hoje.toDateString()) {
        return 'Hoje';
    }
    if (data.toDateString() === ontem.toDateString()) {
        return 'Ontem';
    }

    return data.toLocaleDateString('pt-PT', { dateStyle: 'long' });
}

function descreverQuantidade(quantidade) {
    return quantidade + (quantidade === 1 ? ' mensagem por ler' : ' mensagens por ler');
}

/**
 * Apresenta apenas ocorrências confirmadas pelo servidor, sem interpretar HTML.
 */
function corpoMensagem(mensagem) {
    const corpo = elemento('p', 'chat-corpo-mensagem');
    if (mensagem.conteudo === null) {
        corpo.textContent = 'Mensagem eliminada';
        return corpo;
    }

    const caracteres = Array.from(mensagem.conteudo);
    let posicao = 0;
    for (const mencao of mensagem.mencoes ?? []) {
        const { inicio, comprimento } = mencao;
        if (!Number.isSafeInteger(inicio) || !Number.isSafeInteger(comprimento)
            || inicio < posicao || comprimento < 2 || inicio + comprimento > caracteres.length
            || caracteres[inicio] !== '@') {
            continue;
        }
        corpo.append(document.createTextNode(caracteres.slice(posicao, inicio).join('')));
        corpo.append(elemento('span', 'mencao-utilizador fw-semibold', caracteres.slice(inicio, inicio + comprimento).join('')));
        posicao = inicio + comprimento;
    }
    corpo.append(document.createTextNode(caracteres.slice(posicao).join('')));
    return corpo;
}

function avatar(membro) {
    const nome = membro?.nome ?? 'Membro';
    const iniciais = nome.trim().split(/\s+/).slice(0, 2).map((parte) => Array.from(parte)[0] ?? '').join('').toUpperCase();
    const alternativa = elemento('span', 'avatar-utilizador avatar-utilizador--tamanho-32 avatar-utilizador--iniciais', iniciais);
    alternativa.setAttribute('aria-hidden', 'true');

    if (!membro?.url_fotografia) {
        return alternativa;
    }

    try {
        const url = new URL(membro.url_fotografia, window.location.href);
        if (url.origin !== window.location.origin) {
            return alternativa;
        }
        const imagem = elemento('img', 'avatar-utilizador avatar-utilizador--tamanho-32 avatar-utilizador--fotografia');
        imagem.alt = '';
        imagem.src = url.href;
        imagem.addEventListener('error', () => imagem.replaceWith(alternativa), { once: true });
        return imagem;
    } catch {
        return alternativa;
    }
}

class ErroChat extends Error {
    constructor(estado, mensagem) {
        super(mensagem);
        this.estado = estado;
    }
}

class GestorChat {
    constructor(raiz) {
        this.raiz = raiz;
        this.campos = Object.fromEntries([...raiz.querySelectorAll('[id]')].map((no) => [no.id.replace('chat-', ''), no]));
        this.conversas = new Map();
        this.rascunhos = new Map();
        this.pagina = 1;
        const alvo = Number(new URLSearchParams(window.location.search).get('conversa'));
        this.conversaSolicitada = Number.isSafeInteger(alvo) && alvo > 0 ? alvo : null;
        this.paginaMembros = null;
        this.termo = '';
        this.ativo = null;
        this.terminado = false;
        this.aguardarAte = 0;
        this.listaPedido = null;
        this.pesquisaPedido = null;
        this.privacidade = null;
        this.privacidadePendente = false;
        this.denuncia = null;
        this.denunciaPendente = false;
        this.editorMencoes = new EditorMencoes(this.campos.texto, {
            pesquisar: async (pesquisa, sinal) => {
                const estado = this.ativo;
                if (!estado?.inicializado || !estado.conversa.pode_enviar) {
                    return [];
                }
                const resultado = await this.pedir('mencoes', {
                    id: estado.conversa.id,
                    parametros: { pesquisa },
                    sinal,
                });
                return estado === this.ativo ? resultado.utilizadores : [];
            },
        });
        this.iniciar();
    }

    url(operacao, id = null, parametros = {}, mensagem = null) {
        const origem = this.raiz.dataset[operacao];
        const endereco = id === null ? origem : origem.replace('CONVERSA', String(id)).replace('MEMBRO', String(id));
        const url = new URL(mensagem === null ? endereco : endereco.replace('MENSAGEM', String(mensagem)), window.location.href);
        if (url.origin !== window.location.origin) {
            throw new ErroChat(0, 'Endereço de chat inválido.');
        }
        for (const [chave, valor] of Object.entries(parametros)) {
            url.searchParams.set(chave, String(valor));
        }
        return url;
    }

    async pedir(operacao, { id = null, mensagem = null, parametros = {}, metodo = 'GET', dados, sinal } = {}) {
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        const resposta = await fetch(this.url(operacao, id, parametros, mensagem), {
            method: metodo,
            credentials: 'same-origin',
            cache: 'no-store',
            headers: {
                Accept: 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(dados === undefined ? {} : { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token ?? '' }),
            },
            body: dados === undefined ? undefined : JSON.stringify(dados),
            signal: sinal,
        });
        if (resposta.status === 401 || resposta.status === 419 || resposta.redirected) {
            this.terminar('A sessão terminou. Atualiza a página e inicia sessão novamente.');
            throw new ErroChat(401, 'A sessão terminou.');
        }

        if (resposta.status === 429) {
            const segundos = Number(resposta.headers.get('Retry-After'));
            this.aguardarAte = Date.now() + Math.max(10000, Number.isFinite(segundos) ? segundos * 1000 : 30000);
            throw new ErroChat(429, 'Demasiados pedidos. Aguarda alguns instantes.');
        }

        if (!resposta.ok) {
            const mensagens = {
                403: 'Esta operação já não está disponível.',
                404: 'A conversa ou o membro já não está disponível.',
                409: 'Existe uma alteração mais recente ou um conflito na submissão. Atualiza a conversa e tenta novamente.',
                422: 'Verifica os dados introduzidos.',
            };
            throw new ErroChat(resposta.status, mensagens[resposta.status] ?? 'Não foi possível concluir o pedido.');
        }
        return resposta.json();
    }

    avisar(mensagem = '') {
        this.campos.aviso.textContent = mensagem;
        this.campos.aviso.hidden = mensagem === '';
    }

    falha(erro, estado = null) {
        if (this.terminado || erro.name === 'AbortError' || (estado && this.ativo !== estado)) {
            return;
        }
        this.avisar(erro instanceof ErroChat ? erro.message : 'Ligação indisponível. Tenta novamente.');
    }

    terminar(mensagem) {
        this.terminado = true;
        Modal.getInstance(this.campos['modal-denuncia'])?.hide();
        this.denuncia = null;
        this.descartarMenusMensagens();
        this.ativo?.pedido.abort();
        this.listaPedido?.abort();
        this.pesquisaPedido?.abort();
        this.conversas.clear();
        this.rascunhos.clear();
        this.ativo = null;
        this.campos.lista.replaceChildren();
        this.campos.resultados.replaceChildren();
        this.campos.bloqueados.replaceChildren();
        this.campos.mensagens.replaceChildren();
        this.editorMencoes.repor();
        this.campos['resposta-texto'].textContent = '';
        this.campos.titulo.textContent = 'Chat indisponível';
        this.raiz.querySelectorAll('button, input, textarea').forEach((controlo) => { controlo.disabled = true; });
        this.avisar(mensagem);
        window.clearInterval(this.intervaloMensagens);
        window.clearInterval(this.intervaloConversas);
    }

    iniciar() {
        const c = this.campos;
        c['voltar-conversas'].addEventListener('click', () => {
            this.raiz.classList.remove('chat-conversa-aberta');
            const selecionada = c.lista.querySelector('[aria-pressed="true"]');
            (selecionada ?? c.nova).focus({ preventScroll: true });
        });
        c['motivo-denuncia'].addEventListener('change', () => {
            const obrigatorio = c['motivo-denuncia'].value === 'outro';
            c['detalhes-denuncia'].required = obrigatorio;
            c['detalhes-obrigatorios'].hidden = !obrigatorio;
        });
        c['formulario-denuncia'].addEventListener('submit', (evento) => {
            evento.preventDefault();
            void this.submeterDenuncia();
        });
        c['modal-denuncia'].addEventListener('hide.bs.modal', (evento) => {
            if (this.denunciaPendente && !this.terminado) {
                evento.preventDefault();
            }
        });
        c['modal-denuncia'].addEventListener('shown.bs.modal', () => {
            c['motivo-denuncia'].focus();
        });
        c['modal-denuncia'].addEventListener('hidden.bs.modal', () => {
            this.denuncia = null;
            c['formulario-denuncia'].reset();
            c['detalhes-denuncia'].required = false;
            c['detalhes-obrigatorios'].hidden = true;
            c['erro-denuncia'].hidden = true;
            c['erro-denuncia'].textContent = '';
        });
        c.nova.addEventListener('click', () => {
            c.pesquisa.hidden = !c.pesquisa.hidden;
            c.nova.setAttribute('aria-expanded', String(!c.pesquisa.hidden));
            if (!c.pesquisa.hidden) {
                c.termo.focus();
                void this.pesquisar();
            } else {
                this.pesquisaPedido?.abort();
            }
        });
        c['formulario-pesquisa'].addEventListener('submit', (evento) => {
            evento.preventDefault();
            void this.pesquisar();
        });
        c['mais-membros'].addEventListener('click', () => {
            if (this.paginaMembros !== null) {
                void this.pesquisar(true);
            }
        });
        c.arquivadas.addEventListener('change', () => { this.pagina = 1; void this.listar(); });
        c.anterior.addEventListener('click', () => { this.pagina = Math.max(1, this.pagina - 1); void this.listar(); });
        c.seguinte.addEventListener('click', () => { this.pagina++; void this.listar(); });
        c['mais-antigas'].addEventListener('click', () => { void this.carregarAntigas(); });
        c.atualizar.addEventListener('click', () => {
            if (this.ativo && !this.ativo.inicializado) {
                void this.abrir(this.ativo.conversa);
            } else {
                void this.sincronizar();
                void this.listar();
            }
        });
        c.atualizar.disabled = false;
        c.texto.addEventListener('keydown', (evento) => {
            // O editor de menções deve ter oportunidade de tratar a tecla Enter.
            if (evento.key === 'Enter' && (evento.ctrlKey || evento.metaKey) && !evento.isComposing
                && !evento.defaultPrevented && !c.enviar.disabled) {
                evento.preventDefault();
                c['formulario-mensagem'].requestSubmit();
            }
        });
        c['formulario-mensagem'].addEventListener('submit', (evento) => {
            evento.preventDefault();
            void this.enviar();
        });
        c.texto.addEventListener('input', () => { this.atualizarControlos(); });
        c['cancelar-resposta'].addEventListener('click', () => {
            if (this.ativo) {
                this.ativo.resposta = null;
                this.atualizarControlos();
            }
        });
        c['cancelar-edicao'].addEventListener('click', () => { this.cancelarEdicao(); });
        c['permitir-privadas'].addEventListener('change', () => {
            void this.alterarPrivacidade('privacidade', { permitir_mensagens_privadas: c['permitir-privadas'].checked });
        });
        c.bloquear.addEventListener('click', () => {
            const membro = this.ativo?.conversa.interlocutor;
            if (membro && this.privacidade) {
                void this.alterarBloqueio(membro, !this.privacidade.bloqueados.some((registo) => registo.id === membro.id));
            }
        });
        c.silenciar.addEventListener('click', () => { void this.alterarEstado('silencio'); });
        c.arquivar.addEventListener('click', () => { void this.alterarEstado('arquivo'); });
        c.historico.addEventListener('scroll', () => {
            const aberto = c.mensagens.querySelector('.chat-menu-acionador.show');
            if (aberto) {
                const tinhaFoco = aberto.parentElement.contains(document.activeElement);
                Dropdown.getInstance(aberto)?.hide();
                if (tinhaFoco) {
                    aberto.focus({ preventScroll: true });
                }
            }
            void this.registarLeitura();
        });
        document.addEventListener('visibilitychange', () => {
            if (!document.hidden && !this.terminado) {
                void this.sincronizar();
                void this.listar();
            }
        });
        this.intervaloMensagens = window.setInterval(() => { void this.sincronizar(); }, INTERVALO_MENSAGENS);
        this.intervaloConversas = window.setInterval(() => {
            if (!document.hidden && !this.listaPedido) {
                void this.listar();
            }
        }, INTERVALO_CONVERSAS);
        void this.listar();
        void this.obterPrivacidade();
    }

    async listar() {
        if (this.terminado || Date.now() < this.aguardarAte) {
            return;
        }
        this.listaPedido?.abort();
        const pedido = new AbortController();
        this.listaPedido = pedido;
        const pagina = this.pagina;
        const arquivadas = this.campos.arquivadas.checked;
        try {
            const dados = await this.pedir('listagem', {
                parametros: { arquivadas: arquivadas ? 1 : 0, pagina },
                sinal: pedido.signal,
            });
            if (pedido !== this.listaPedido || this.terminado) {
                return;
            }

            const registos = [dados.geral, ...dados.privadas];
            let selecionada = this.conversaSolicitada
                ? registos.find((conversa) => conversa.id === this.conversaSolicitada)
                : null;
            if (this.conversaSolicitada && !selecionada) {
                try {
                    const resumo = await this.pedir('resumo', { id: this.conversaSolicitada, sinal: pedido.signal });
                    if (pedido !== this.listaPedido || this.terminado) {
                        return;
                    }
                    selecionada = resumo.conversa;
                    if (Boolean(selecionada.estado.arquivada_em) !== arquivadas) {
                        this.campos.arquivadas.checked = Boolean(selecionada.estado.arquivada_em);
                        this.pagina = 1;
                        void this.listar();
                        return;
                    }
                    registos.splice(1, 0, selecionada);
                } catch (erro) {
                    if (pedido !== this.listaPedido || this.terminado) {
                        return;
                    }
                    if (![403, 404].includes(erro.estado)) {
                        throw erro;
                    }
                    this.conversaSolicitada = null;
                }
            }

            this.conversas = new Map(registos.map((conversa) => [conversa.id, conversa]));
            if (this.ativo && this.conversas.has(this.ativo.conversa.id)) {
                const conversa = this.conversas.get(this.ativo.conversa.id);
                conversa.estado.ultima_sequencia_lida = Math.max(conversa.estado.ultima_sequencia_lida, this.ativo.lida);
                const mudouEnvio = this.ativo.conversa.pode_enviar !== conversa.pode_enviar;
                this.ativo.conversa = conversa;
                if (mudouEnvio && this.ativo.inicializado) {
                    this.renderizarMensagens();
                }
                this.ativo.lida = conversa.estado.ultima_sequencia_lida;
                this.atualizarControlos();
            }
            this.renderizarLista();
            this.campos.anterior.disabled = pagina === 1;
            this.campos.seguinte.disabled = dados.proxima_pagina === null;
            this.campos.paginacao.hidden = this.campos.anterior.disabled && this.campos.seguinte.disabled;
            if (!this.ativo) {
                void this.abrir(selecionada ?? dados.geral, Boolean(selecionada));
            }
            this.conversaSolicitada = null;
        } catch (erro) {
            if (pedido === this.listaPedido && erro.estado === 403) {
                this.terminar('Já não tens acesso ao chat.');
            } else if (pedido === this.listaPedido) {
                this.falha(erro);
            }
        } finally {
            if (pedido === this.listaPedido) {
                this.listaPedido = null;
            }
        }
    }

    renderizarLista() {
        const anterior = document.activeElement?.dataset.conversaId;
        const fragmento = document.createDocumentFragment();

        for (const conversa of this.conversas.values()) {
            const selecionada = this.ativo?.conversa.id === conversa.id;
            const item = botao('', 'chat-item btn ' + (selecionada ? 'btn-primary chat-item-ativo' : 'btn-secondary') + (conversa.nao_lidas > 0 ? ' chat-item-nao-lido' : ''));
            item.dataset.conversaId = String(conversa.id);
            item.setAttribute('aria-pressed', String(selecionada));
            if (conversa.interlocutor) {
                item.append(avatar(conversa.interlocutor));
            } else {
                const grupo = elemento('span', 'chat-avatar-geral');
                const icone = elemento('i', 'bi bi-people-fill');
                icone.setAttribute('aria-hidden', 'true');
                grupo.append(icone);
                item.append(grupo);
            }
            const textos = elemento('span', 'chat-item-texto');
            const ultima = conversa.ultima_mensagem;
            const nome = elemento('span', 'chat-item-nome');
            nome.append(elemento('span', 'chat-item-designacao', conversa.nome));
            const data = dataMensagem(ultima?.criado_em);
            if (data) {
                const hoje = new Date();
                const dataVisivel = data.toDateString() === hoje.toDateString()
                    ? horaMensagem(data)
                    : data.toLocaleDateString('pt-PT', { day: '2-digit', month: '2-digit' });
                const instante = elemento('time', 'chat-item-hora', dataVisivel);
                instante.dateTime = data.toISOString();
                nome.append(instante);
            }
            textos.append(nome);
            textos.append(elemento('span', 'chat-item-resumo small', ultima ? (ultima.conteudo ?? 'Mensagem eliminada') : 'Sem mensagens'));
            item.append(textos);
            if (conversa.estado?.silenciada) {
                const icone = elemento('i', 'bi bi-bell-slash');
                icone.setAttribute('aria-label', 'Silenciada');
                item.append(icone);
            }
            if (conversa.nao_lidas > 0) {
                const contador = elemento('span', 'badge rounded-pill bg-danger text-white chat-contador', conversa.nao_lidas > 99 ? '99+' : String(conversa.nao_lidas));
                contador.setAttribute('aria-label', descreverQuantidade(conversa.nao_lidas));
                item.append(contador);
            }
            item.addEventListener('click', () => { void this.abrir(conversa); });
            fragmento.append(item);
        }

        this.campos.lista.replaceChildren(fragmento);
        if (anterior) {
            [...this.campos.lista.querySelectorAll('button')].find((item) => item.dataset.conversaId === anterior)?.focus({ preventScroll: true });
        }
    }

    async pesquisar(mais = false) {
        if (this.terminado) {
            return;
        }
        this.pesquisaPedido?.abort();
        const pedido = new AbortController();
        this.pesquisaPedido = pedido;
        if (!mais) {
            this.termo = this.campos.termo.value;
            this.paginaMembros = 1;
            this.campos.resultados.replaceChildren(elemento('p', 'small mb-0', 'A pesquisar…'));
        }
        const pagina = this.paginaMembros;
        this.campos['mais-membros'].hidden = true;
        try {
            const dados = await this.pedir('membros', {
                parametros: { pesquisa: this.termo, pagina },
                sinal: pedido.signal,
            });
            if (pedido !== this.pesquisaPedido || this.campos.pesquisa.hidden || this.terminado) {
                return;
            }
            if (!mais) {
                this.campos.resultados.replaceChildren();
            }
            const existentes = new Set([...this.campos.resultados.querySelectorAll('button')].map((item) => item.dataset.membroId));
            for (const membro of dados.membros) {
                if (existentes.has(String(membro.id))) {
                    continue;
                }
                const item = botao('', 'chat-item btn btn-secondary');
                item.dataset.membroId = String(membro.id);
                item.append(avatar(membro), elemento('span', 'chat-item-texto', membro.nome));
                item.addEventListener('click', () => { void this.abrirPrivada(membro, item); });
                this.campos.resultados.append(item);
            }
            if (dados.membros.length === 0 && !mais) {
                this.campos.resultados.append(elemento('p', 'small mb-0', 'Nenhum membro disponível.'));
            }
            this.paginaMembros = dados.proxima_pagina;
            this.campos['mais-membros'].hidden = this.paginaMembros === null;
        } catch (erro) {
            if (pedido === this.pesquisaPedido) {
                this.falha(erro);
            }
        }
    }

    async abrirPrivada(membro, item) {
        if (this.aberturaPendente || this.terminado || this.ativo?.aEnviar) {
            return;
        }
        this.aberturaPendente = true;
        item.disabled = true;
        try {
            const dados = await this.pedir('privada', { metodo: 'POST', dados: { destinatario_id: membro.id } });
            if (this.terminado) {
                return;
            }
            this.campos.pesquisa.hidden = true;
            this.campos.nova.setAttribute('aria-expanded', 'false');
            this.campos.arquivadas.checked = false;
            this.pagina = 1;
            await this.abrir(this.conversas.get(dados.conversa.id) ?? {
                ...dados.conversa,
                interlocutor: membro,
                pode_enviar: true,
                estado: { ultima_sequencia_lida: 0, silenciada: false, arquivada_em: null },
            });
            void this.listar();
        } catch (erro) {
            this.falha(erro);
        } finally {
            this.aberturaPendente = false;
            item.disabled = false;
        }
    }

    async abrir(conversa, apresentar = true) {
        if (this.terminado || this.ativo?.aEnviar) {
            return;
        }
        const estavaOculta = this.campos.historico.clientHeight === 0;
        if (apresentar) {
            this.raiz.classList.add('chat-conversa-aberta');
        }
        if (this.ativo?.conversa.id === conversa.id && this.ativo.inicializado) {
            if (apresentar && estavaOculta) {
                this.campos.historico.scrollTop = this.campos.historico.scrollHeight;
                this.campos.historico.focus({ preventScroll: true });
                void this.registarLeitura();
            }
            return;
        }
        this.campos.confirmacao.hidden = true;
        if (this.ativo) {
            this.cancelarEdicao();
            this.rascunhos.set(this.ativo.conversa.id, {
                ...this.editorMencoes.obterDadosSubmissao(),
                resposta: this.ativo.resposta,
                submissao: this.ativo.submissao,
            });
            this.ativo.pedido.abort();
        }
        const rascunho = this.rascunhos.get(conversa.id);
        const estado = {
            conversa,
            pedido: new AbortController(),
            mensagens: new Map(),
            versao: 0,
            antes: null,
            lida: conversa.estado?.ultima_sequencia_lida ?? 0,
            resposta: rascunho?.resposta ?? null,
            submissao: rascunho?.submissao ?? null,
            inicializado: false,
        };
        this.descartarMenusMensagens();
        this.ativo = estado;
        this.editorMencoes.repor(rascunho?.texto ?? '', rascunho?.mencoes ?? []);
        this.campos.mensagens.replaceChildren(elemento('p', 'text-muted text-center', 'A carregar mensagens…'));
        this.campos['mais-antigas'].hidden = true;
        this.campos['acesso-antigas'].hidden = true;
        this.campos['mais-antigas'].disabled = false;
        this.atualizarControlos();
        this.renderizarLista();
        try {
            const dados = await this.pedir('historico', { id: conversa.id, sinal: estado.pedido.signal });
            if (this.ativo !== estado) {
                return;
            }
            integrarMensagens(estado.mensagens, dados.mensagens);
            estado.versao = dados.versao_conversa;
            estado.antes = dados.proxima_sequencia;
            estado.inicializado = true;
            this.renderizarMensagens(true);
            if (apresentar && estavaOculta) {
                this.campos.historico.focus({ preventScroll: true });
            }
            this.atualizarControlos();
            this.avisar();
            void this.registarLeitura();
        } catch (erro) {
            this.falha(erro, estado);
            if (this.ativo === estado) {
                this.campos.mensagens.replaceChildren(elemento('p', 'text-center', 'Não foi possível carregar a conversa.'));
                this.atualizarControlos();
            }
        }
    }

    juntoAoFim() {
        const historico = this.campos.historico;
        return historico.clientHeight > 0 && historico.scrollHeight - historico.scrollTop - historico.clientHeight < 60;
    }

    descartarMenusMensagens() {
        for (const acionador of this.campos.mensagens.querySelectorAll('.chat-menu-acionador')) {
            const menu = Dropdown.getInstance(acionador);
            menu?.hide();
            menu?.dispose();
        }
    }

    renderizarMensagens(fim = false, preservar = false) {
        const estado = this.ativo;
        const historico = this.campos.historico;
        const altura = historico.scrollHeight;
        const posicao = historico.scrollTop;
        const junto = fim || this.juntoAoFim();
        const fragmento = document.createDocumentFragment();

        const focoMensagem = document.activeElement?.closest('[data-mensagem-id]')?.dataset.mensagemId;
        const focoAcao = document.activeElement?.dataset.acaoMensagem;
        let anterior = null;
        let diaAnterior = null;

        for (const mensagem of ordenarMensagens(estado.mensagens)) {
            const data = dataMensagem(mensagem.criado_em);
            const dia = data?.toDateString() ?? null;
            if (dia && dia !== diaAnterior) {
                const separador = elemento('div', 'chat-separador-data');
                const designacao = elemento('span', '', designacaoDia(data));
                designacao.title = data.toLocaleDateString('pt-PT', { dateStyle: 'long' });
                separador.append(designacao);
                fragmento.append(separador);
            }
            const dataAnterior = dataMensagem(anterior?.criado_em);
            const agrupada = Boolean(anterior && dia && dia === diaAnterior && data && dataAnterior
                && mensagem.propria === anterior.propria
                && (mensagem.propria || mensagem.autor?.id === anterior.autor?.id)
                && data.getTime() - dataAnterior.getTime() < 300000);
            const linha = elemento('article', 'chat-mensagem' + (mensagem.propria ? ' chat-mensagem-propria' : '')
                + (agrupada ? ' chat-mensagem-agrupada' : ''));
            linha.dataset.mensagemId = String(mensagem.id);
            linha.setAttribute('aria-label', mensagem.propria ? 'Tu' : (mensagem.autor?.nome ?? 'Membro'));
            if (!mensagem.propria && !agrupada) {
                linha.append(avatar(mensagem.autor));
            }

            const balao = elemento('div', 'chat-balao');
            if (!mensagem.propria && !agrupada) {
                balao.append(elemento('div', 'chat-autor fw-semibold small', mensagem.autor?.nome ?? 'Membro'));
            }
            if (mensagem.mensagem_resposta_id) {
                const original = estado.mensagens.get(mensagem.mensagem_resposta_id);
                const referencia = elemento('div', 'chat-referencia small');
                if (original) {
                    referencia.append(elemento('span', 'fw-semibold d-block', original.propria ? 'Tu' : (original.autor?.nome ?? 'Membro')));
                }
                referencia.append(elemento('span', 'chat-referencia-texto', original ? (original.conteudo ?? 'Mensagem eliminada') : 'Resposta a uma mensagem anterior'));
                balao.append(referencia);
            }
            balao.append(corpoMensagem(mensagem));
            const hora = horaMensagem(data);
            const rodape = elemento('div', 'chat-metadados', hora + (mensagem.editado_em ? ' · Editada' : ''));
            if (data) {
                rodape.title = data.toLocaleString('pt-PT', { dateStyle: 'long', timeStyle: 'short' });
            }
            balao.append(rodape);
            linha.append(balao);

            const opcoes = [];
            if (mensagem.conteudo !== null && estado.conversa.pode_enviar) {
                opcoes.push({
                    texto: 'Responder',
                    icone: 'bi-reply',
                    executar: () => {
                        if (this.ativo !== estado || estado.aEnviar) {
                            return;
                        }
                        this.cancelarEdicao();
                        estado.resposta = mensagem;
                        this.atualizarControlos();
                        this.campos.texto.focus();
                    },
                });
            }
            if (mensagem.propria && mensagem.conteudo !== null) {
                if (estado.conversa.pode_enviar) {
                    opcoes.push({
                        texto: 'Editar',
                        icone: 'bi-pencil',
                        executar: () => { this.iniciarEdicao(mensagem); },
                    });
                }
                opcoes.push({
                    texto: 'Eliminar',
                    icone: 'bi-trash',
                    perigo: true,
                    executar: () => { void this.eliminarMensagem(mensagem); },
                });
            }
            if (!mensagem.propria && mensagem.conteudo !== null) {
                opcoes.push({
                    texto: 'Denunciar',
                    icone: 'bi-flag',
                    executar: () => { this.iniciarDenuncia(estado, mensagem); },
                });
            }
            if (opcoes.length > 0) {
                linha.append(menuAcoesMensagem(mensagem, opcoes));
            }
            fragmento.append(linha);
            anterior = mensagem;
            diaAnterior = dia;
        }
        if (estado.mensagens.size === 0) {
            fragmento.append(elemento('p', 'text-center text-muted', 'Ainda não existem mensagens. Inicia a conversa!'));
        }
        this.descartarMenusMensagens();
        this.campos.mensagens.replaceChildren(fragmento);
        this.campos['mais-antigas'].hidden = estado.antes === null;
        this.campos['acesso-antigas'].hidden = estado.antes === null;
        if (focoMensagem && focoAcao) {
            const mensagemFocada = [...this.campos.mensagens.children].find((no) => no.dataset.mensagemId === focoMensagem);
            // Os menus são fechados ao reconstruir o histórico; o foco
            // regressa ao acionador em vez de uma opção entretanto ocultada.
            mensagemFocada?.querySelector('.chat-menu-acionador')?.focus({ preventScroll: true });
        }
        if (preservar) {
            historico.scrollTop = posicao + historico.scrollHeight - altura;
        } else if (junto) {
            historico.scrollTop = historico.scrollHeight;
        } else {
            historico.scrollTop = posicao;
        }
    }

    atualizarControlos() {
        const c = this.campos;
        const estado = this.ativo;
        if (!estado || this.terminado) {
            return;
        }
        const conversa = estado.conversa;
        const permite = estado.inicializado && conversa.pode_enviar && !estado.aEnviar;
        c.titulo.textContent = conversa.nome;
        c.subtitulo.textContent = conversa.tipo === 'coletiva' ? 'Conversa da comunidade' : 'Conversa privada';
        c.atualizar.disabled = false;
        c.texto.disabled = !permite;
        c.enviar.disabled = !permite || c.texto.value.trim() === '';
        c['estado-envio'].hidden = !estado.inicializado || conversa.pode_enviar;
        c['estado-envio'].textContent = 'O envio de mensagens não está disponível nesta conversa.';
        c.silenciar.disabled = !estado.inicializado || Boolean(estado.aAlterar || estado.aEnviar);
        configurarBotaoIcone(c.silenciar, conversa.estado?.silenciada ? 'bi-bell' : 'bi-bell-slash',
            conversa.estado?.silenciada ? 'Reativar notificações da conversa' : 'Silenciar conversa');
        c.arquivar.hidden = conversa.tipo !== 'privada';
        c.arquivar.disabled = !estado.inicializado || Boolean(estado.aAlterar || estado.aEnviar);
        configurarBotaoIcone(c.arquivar, conversa.estado?.arquivada_em ? 'bi-folder2-open' : 'bi-archive',
            conversa.estado?.arquivada_em ? 'Desarquivar conversa' : 'Arquivar conversa');
        c.edicao.hidden = !estado.edicao;
        c['cancelar-edicao'].disabled = Boolean(estado.aEnviar);
        c['acao-envio'].textContent = estado.edicao ? 'Guardar' : 'Enviar';
        const membro = conversa.interlocutor;
        const bloqueado = this.privacidade?.bloqueados.some((registo) => registo.id === membro?.id);
        c.bloquear.hidden = !membro || !this.privacidade;
        c.bloquear.disabled = !estado.inicializado || this.privacidadePendente;
        configurarBotaoIcone(c.bloquear, bloqueado ? 'bi-person-check' : 'bi-person-x',
            bloqueado ? 'Desbloquear membro' : 'Bloquear membro');
        c.bloquear.classList.toggle('btn-secondary', Boolean(bloqueado));
        c.bloquear.classList.toggle('btn-danger', !bloqueado);
        c.resposta.hidden = !estado.resposta || Boolean(estado.edicao);
        c['resposta-texto'].textContent = estado.resposta ? 'A responder: ' + (estado.resposta.conteudo ?? 'Mensagem eliminada') : '';
        c['cancelar-resposta'].disabled = Boolean(estado.aEnviar);
    }

    async carregarAntigas() {
        const estado = this.ativo;
        if (!estado?.inicializado || estado.antes === null || estado.aConsultar || estado.aSincronizar) {
            return;
        }
        estado.aConsultar = true;
        this.campos['mais-antigas'].disabled = true;
        try {
            const dados = await this.pedir('historico', {
                id: estado.conversa.id,
                parametros: { antes_de: estado.antes },
                sinal: estado.pedido.signal,
            });
            if (this.ativo === estado) {
                integrarMensagens(estado.mensagens, dados.mensagens);
                estado.antes = dados.proxima_sequencia;
                this.renderizarMensagens(false, true);
            }
        } catch (erro) {
            this.falha(erro, estado);
        } finally {
            estado.aConsultar = false;
            if (this.ativo === estado) {
                this.campos['mais-antigas'].disabled = false;
            }
        }
    }

    async sincronizar() {
        const estado = this.ativo;
        if (!estado?.inicializado || estado.aSincronizar || estado.aConsultar || document.hidden
            || this.terminado || Date.now() < this.aguardarAte) {
            return;
        }
        estado.aSincronizar = true;
        try {
            // Limita o trabalho por ciclo; as páginas restantes são obtidas no próximo.
            for (let pagina = 0; pagina < 3; pagina++) {
                const dados = await this.pedir('sincronizar', {
                    id: estado.conversa.id,
                    parametros: { apos_versao: estado.versao },
                    sinal: estado.pedido.signal,
                });
                if (this.ativo !== estado) {
                    return;
                }
                const alterado = integrarMensagens(estado.mensagens, dados.mensagens, true);
                estado.versao = dados.proxima_versao;
                if (alterado) {
                    this.renderizarMensagens();
                }
                if (!dados.tem_mais) {
                    void this.registarLeitura();
                    break;
                }
            }
        } catch (erro) {
            if (this.ativo === estado && [403, 404].includes(erro.estado)) {
                estado.mensagens.clear();
                estado.resposta = null;
                estado.submissao = null;
                this.rascunhos.delete(estado.conversa.id);
                this.editorMencoes.repor();
                estado.inicializado = false;
                this.descartarMenusMensagens();
                this.campos.mensagens.replaceChildren(elemento('p', '', 'A conversa já não está disponível.'));
                this.atualizarControlos();
            }
            this.falha(erro, estado);
        } finally {
            estado.aSincronizar = false;
        }
    }

    iniciarDenuncia(estado, mensagem) {
        if (this.terminado || this.denunciaPendente || estado !== this.ativo) {
            return;
        }
        this.denuncia = { conversa: estado.conversa.id, mensagem: mensagem.id, versao: mensagem.versao };
        this.campos.confirmacao.hidden = true;
        Modal.getOrCreateInstance(this.campos['modal-denuncia']).show();
    }

    async submeterDenuncia() {
        const c = this.campos;
        const alvo = this.denuncia;
        if (!alvo || this.denunciaPendente || this.terminado) {
            return;
        }
        this.denunciaPendente = true;
        c['enviar-denuncia'].disabled = true;
        c['motivo-denuncia'].disabled = true;
        c['detalhes-denuncia'].disabled = true;
        c['erro-denuncia'].hidden = true;
        const dados = {
            versao: alvo.versao,
            motivo: c['motivo-denuncia'].value,
            detalhes: c['detalhes-denuncia'].value.trim() || null,
        };
        try {
            const resultado = await this.pedir('denunciar', {
                id: alvo.conversa, mensagem: alvo.mensagem, metodo: 'POST', dados,
            });
            this.denunciaPendente = false;
            Modal.getInstance(c['modal-denuncia'])?.hide();
            c.confirmacao.textContent = resultado.criada
                ? 'Denúncia enviada para moderação.'
                : 'Já apresentaste uma denúncia desta mensagem.';
            c.confirmacao.hidden = false;
            c.confirmacao.scrollIntoView({ block: 'nearest' });
        } catch (erro) {
            if (!this.terminado) {
                c['erro-denuncia'].textContent = erro instanceof ErroChat ? erro.message : 'Não foi possível enviar a denúncia. Tenta novamente.';
                c['erro-denuncia'].hidden = false;
            }
        } finally {
            this.denunciaPendente = false;
            if (!this.terminado) {
                c['enviar-denuncia'].disabled = false;
                c['motivo-denuncia'].disabled = false;
                c['detalhes-denuncia'].disabled = false;
            }
        }
    }

    async registarLeitura() {
        const estado = this.ativo;
        if (!estado?.inicializado || estado.aLer || document.hidden || !this.juntoAoFim()
            || Date.now() < this.aguardarAte) {
            return;
        }
        let sequencia = 0;
        for (const mensagem of estado.mensagens.values()) {
            sequencia = Math.max(sequencia, mensagem.sequencia);
        }
        if (sequencia <= estado.lida) {
            return;
        }
        estado.aLer = true;
        try {
            const dados = await this.pedir('leitura', { id: estado.conversa.id, metodo: 'PATCH', dados: { sequencia }, sinal: estado.pedido.signal });
            if (estado === this.ativo) {
                estado.lida = Math.max(estado.lida, dados.estado.ultima_sequencia_lida);
                estado.conversa.estado.ultima_sequencia_lida = estado.lida;
                if (this.conversas.has(estado.conversa.id)) {
                    estado.conversa.nao_lidas = 0;
                    this.renderizarLista();
                }
            }
            window.dispatchEvent(new Event('chat:indicadores-alterados'));
            void this.listar();
        } catch (erro) {
            this.falha(erro, estado);
        } finally {
            estado.aLer = false;
        }
    }

    async enviar() {
        const estado = this.ativo;
        const dadosEditor = this.editorMencoes.obterDadosSubmissao();
        const prefixo = dadosEditor.texto.match(/^[\p{Z}\s]*/u)[0];
        const deslocamento = Array.from(prefixo).length;
        const texto = dadosEditor.texto.trim();
        const mencoes = dadosEditor.mencoes.map((mencao) => ({ ...mencao, inicio: mencao.inicio - deslocamento }));
        if (!estado?.inicializado || !estado.conversa.pode_enviar || estado.aEnviar || texto === '') {
            return;
        }
        if (estado.edicao) {
            await this.guardarEdicao(estado, texto, mencoes);
            return;
        }
        const resposta = estado.resposta?.id ?? null;
        if (!estado.submissao || estado.submissao.conteudo !== texto || estado.submissao.mensagem_resposta_id !== resposta
            || JSON.stringify(estado.submissao.mencoes ?? []) !== JSON.stringify(mencoes)) {
            if (!globalThis.crypto?.getRandomValues) {
                this.avisar('O navegador não permite gerar uma chave de submissão segura.');
                return;
            }
            estado.submissao = { conteudo: texto, mensagem_resposta_id: resposta, mencoes, chave_submissao: chaveSubmissao() };
        }
        estado.aEnviar = true;
        this.atualizarControlos();
        try {
            const dados = await this.pedir('enviar', { id: estado.conversa.id, metodo: 'POST', dados: estado.submissao });
            estado.submissao = null;
            estado.resposta = null;
            if (this.ativo === estado && !this.terminado) {
                integrarMensagens(estado.mensagens, [dados.mensagem]);
                this.editorMencoes.repor();
                this.renderizarMensagens(true);
                this.avisar();
                void this.listar();
                // Não avançar a revisão para a resposta de envio: podem existir revisões anteriores por receber.
                void this.sincronizar();
            } else {
                this.rascunhos.delete(estado.conversa.id);
            }
        } catch (erro) {
            if (estado === this.ativo && erro.estado === 403) {
                estado.conversa.pode_enviar = false;
            }
            this.falha(erro, estado);
        } finally {
            estado.aEnviar = false;
            if (this.ativo === estado) {
                this.atualizarControlos();
                this.campos.texto.focus();
            }
        }
    }

    iniciarEdicao(mensagem) {
        const estado = this.ativo;
        if (!estado?.inicializado || estado.aEnviar || !estado.conversa.pode_enviar || mensagem.conteudo === null) {
            return;
        }
        this.cancelarEdicao();
        estado.edicao = {
            mensagem,
            rascunho: this.editorMencoes.obterDadosSubmissao(),
            resposta: estado.resposta,
        };
        estado.resposta = null;
        this.editorMencoes.repor(mensagem.conteudo, mensagem.mencoes ?? []);
        this.atualizarControlos();
        this.campos.texto.focus();
    }

    cancelarEdicao() {
        const estado = this.ativo;
        if (!estado?.edicao || estado.aEnviar) {
            return;
        }
        const { rascunho, resposta } = estado.edicao;
        estado.edicao = null;
        estado.resposta = resposta;
        this.editorMencoes.repor(rascunho.texto, rascunho.mencoes);
        this.atualizarControlos();
    }

    async guardarEdicao(estado, texto, mencoes) {
        estado.aEnviar = true;
        this.atualizarControlos();
        const original = estado.edicao.mensagem;
        try {
            const dados = await this.pedir('editar', {
                id: estado.conversa.id,
                mensagem: original.id,
                metodo: 'PATCH',
                dados: { versao: original.versao, conteudo: texto, mencoes },
                sinal: estado.pedido.signal,
            });
            if (this.ativo === estado) {
                integrarMensagens(estado.mensagens, [dados.mensagem]);
                estado.aEnviar = false;
                this.cancelarEdicao();
                this.renderizarMensagens();
                this.avisar();
                void this.listar();
                void this.sincronizar();
            }
        } catch (erro) {
            this.falha(erro, estado);
            if (erro.estado === 409) {
                void this.sincronizar();
            }
        } finally {
            estado.aEnviar = false;
            if (this.ativo === estado) {
                this.atualizarControlos();
            }
        }
    }

    async eliminarMensagem(mensagem) {
        const estado = this.ativo;
        if (!estado?.inicializado || estado.aEnviar || estado.aEliminar) {
            return;
        }
        estado.aEliminar = true;
        try {
            const confirmado = await GestorAlertas.confirmar({
                titulo: 'Eliminar mensagem',
                mensagem: 'O conteúdo será eliminado para todos os participantes.',
                textoConfirmar: 'Eliminar',
            });
            if (!confirmado || this.ativo !== estado) {
                return;
            }
            const dados = await this.pedir('eliminar', {
                id: estado.conversa.id,
                mensagem: mensagem.id,
                metodo: 'DELETE',
                dados: { versao: mensagem.versao },
                sinal: estado.pedido.signal,
            });
            if (this.ativo === estado) {
                integrarMensagens(estado.mensagens, [dados.mensagem]);
                if (estado.edicao?.mensagem.id === mensagem.id) {
                    this.cancelarEdicao();
                }
                if (estado.resposta?.id === mensagem.id) {
                    estado.resposta = null;
                    this.atualizarControlos();
                }
                this.renderizarMensagens();
                void this.listar();
                void this.sincronizar();
            }
        } catch (erro) {
            this.falha(erro, estado);
        } finally {
            estado.aEliminar = false;
        }
    }

    async obterPrivacidade() {
        try {
            this.privacidade = await this.pedir('privacidade');
            if (!this.terminado) {
                this.renderizarPrivacidade();
            }
        } catch (erro) {
            this.falha(erro);
        }
    }

    renderizarPrivacidade() {
        if (!this.privacidade || this.terminado) {
            return;
        }
        this.campos['permitir-privadas'].checked = this.privacidade.permitir_mensagens_privadas;
        this.campos['permitir-privadas'].disabled = this.privacidadePendente;
        const lista = this.campos.bloqueados;
        lista.replaceChildren();
        for (const membro of this.privacidade.bloqueados) {
            const linha = elemento('div', 'd-flex align-items-center justify-content-between gap-2 small');
            const desbloquear = botao('Desbloquear');
            desbloquear.disabled = this.privacidadePendente;
            desbloquear.addEventListener('click', () => { void this.alterarBloqueio(membro, false); });
            linha.append(elemento('span', 'text-break', membro.nome), desbloquear);
            lista.append(linha);
        }
        if (this.privacidade.bloqueados.length === 0) {
            lista.append(elemento('p', 'form-text mb-0', 'Nenhum membro bloqueado.'));
        }
        this.atualizarControlos();
    }

    async alterarBloqueio(membro, bloquear) {
        if (bloquear && !await GestorAlertas.confirmar({
            titulo: 'Bloquear membro',
            mensagem: 'As mensagens privadas entre os dois membros serão impedidas. O histórico é preservado.',
            textoConfirmar: 'Bloquear',
        })) {
            return;
        }
        await this.alterarPrivacidade('bloqueio', { bloqueado: bloquear }, membro.id);
    }

    async alterarPrivacidade(operacao, dados, id = null) {
        if (this.terminado || this.privacidadePendente || !this.privacidade) {
            return;
        }
        this.privacidadePendente = true;
        this.campos['permitir-privadas'].disabled = true;
        this.atualizarControlos();
        try {
            this.privacidade = await this.pedir(operacao, { id, metodo: 'PATCH', dados });
            if (this.terminado) {
                return;
            }
            const estado = this.ativo;
            if (estado?.conversa.tipo === 'privada'
                && (!this.privacidade.permitir_mensagens_privadas
                    || this.privacidade.bloqueados.some((membro) => membro.id === estado.conversa.interlocutor?.id))) {
                estado.conversa.pode_enviar = false;
                this.renderizarMensagens();
            }
            this.renderizarPrivacidade();
            void this.listar();
        } catch (erro) {
            this.falha(erro);
        } finally {
            this.privacidadePendente = false;
            this.renderizarPrivacidade();
        }
    }

    async alterarEstado(operacao) {
        const estado = this.ativo;
        if (!estado?.inicializado || estado.aAlterar || estado.aEnviar) {
            return;
        }
        estado.aAlterar = true;
        this.atualizarControlos();
        const dados = operacao === 'silencio'
            ? { silenciada: !estado.conversa.estado.silenciada }
            : { arquivada: !estado.conversa.estado.arquivada_em };
        try {
            const resultado = await this.pedir(operacao, { id: estado.conversa.id, metodo: 'PATCH', dados, sinal: estado.pedido.signal });
            if (this.ativo === estado) {
                if (operacao === 'silencio') {
                    estado.conversa.estado.silenciada = resultado.estado.silenciada;
                } else {
                    estado.conversa.estado.arquivada_em = resultado.estado.arquivada_em;
                }
                this.atualizarControlos();
                if (operacao === 'arquivo' && resultado.estado.arquivada_em) {
                    const geral = [...this.conversas.values()].find((conversa) => conversa.tipo === 'coletiva');
                    if (geral) {
                        void this.abrir(geral);
                    }
                }
                void this.listar();
            }
        } catch (erro) {
            this.falha(erro, estado);
        } finally {
            estado.aAlterar = false;
            if (this.ativo === estado) {
                this.atualizarControlos();
            }
        }
    }
}

function iniciarChat() {
    const raiz = document.getElementById('chat-comunidade');
    if (raiz) {
        new GestorChat(raiz);
    }
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', iniciarChat, { once: true });
} else {
    iniciarChat();
}

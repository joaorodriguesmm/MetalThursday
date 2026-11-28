import { createPopper } from '@popperjs/core';
import EstadoMencoes from './EstadoMencoes.js';
import PesquisaMencoes from './PesquisaMencoes.js';

let contador = 0;

/**
 * Componente de menções para um textarea. O transporte e a submissão são
 * injetados pelo consumidor; não depende do formulário nem altera o seu envio.
 */
export default class EditorMencoes {
    #campo;
    #estado;
    #pesquisa;
    #painel;
    #lista;
    #estadoPesquisa;
    #mensagemPesquisa;
    #posicionador = null;
    #aviso;
    #eventos = new AbortController();
    #atributos = new Map();
    #atraso;
    #temporizador = null;
    #consulta = null;
    #resultados = [];
    #indice = -1;
    #edicao = null;
    #composicao = false;
    #destruido = false;

    constructor(campo, { pesquisar, mencoes = [], atraso = 250 } = {}) {
        if (!(campo instanceof HTMLTextAreaElement) || typeof pesquisar !== 'function') {
            throw new TypeError('O editor de menções exige um textarea e uma função de pesquisa.');
        }

        this.#campo = campo;
        this.#estado = new EstadoMencoes(campo.value, mencoes);
        this.#pesquisa = new PesquisaMencoes(pesquisar);
        this.#atraso = atraso;
        const id = `sugestoes-mencoes-${++contador}`;
        this.#painel = document.createElement('div');
        this.#painel.className = 'painel-mencoes';
        this.#painel.hidden = true;
        this.#estadoPesquisa = document.createElement('div');
        this.#estadoPesquisa.className = 'visually-hidden';
        this.#estadoPesquisa.setAttribute('role', 'status');
        this.#estadoPesquisa.setAttribute('aria-atomic', 'true');
        this.#mensagemPesquisa = document.createElement('div');
        this.#mensagemPesquisa.className = 'painel-mencoes__mensagem small text-body-secondary';
        this.#mensagemPesquisa.setAttribute('aria-hidden', 'true');
        this.#lista = document.createElement('div');
        this.#lista.id = id;
        this.#lista.className = 'list-group overflow-auto';
        this.#lista.hidden = true;
        this.#lista.setAttribute('role', 'listbox');
        this.#lista.setAttribute('aria-label', 'Sugestões de utilizadores');
        this.#painel.append(this.#mensagemPesquisa, this.#lista);
        this.#aviso = document.createElement('div');
        this.#aviso.className = 'small text-warning-emphasis';
        this.#aviso.setAttribute('role', 'status');
        campo.after(this.#estadoPesquisa, this.#painel, this.#aviso);

        for (const atributo of ['aria-autocomplete', 'aria-controls', 'aria-activedescendant']) {
            this.#atributos.set(atributo, campo.getAttribute(atributo));
        }
        campo.setAttribute('aria-autocomplete', 'list');
        campo.setAttribute('aria-controls', id);
        campo.removeAttribute('aria-activedescendant');

        const opcoes = { signal: this.#eventos.signal };
        campo.addEventListener('beforeinput', evento => this.#antesDeEditar(evento), opcoes);
        campo.addEventListener('input', () => this.#aoEditar(), opcoes);
        campo.addEventListener('compositionstart', () => {
            this.#composicao = true;
            this.#fechar();
        }, opcoes);
        campo.addEventListener('compositionend', () => {
            this.#composicao = false;
            this.#aoEditar();
        }, opcoes);
        campo.addEventListener('keydown', evento => this.#aoPremirTecla(evento), opcoes);
        campo.addEventListener('keyup', evento => {
            if (['ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'].includes(evento.key)) {
                this.#agendarPesquisa();
            }
        }, opcoes);
        campo.addEventListener('click', () => this.#agendarPesquisa(), opcoes);
        campo.addEventListener('focus', () => this.#agendarPesquisa(), opcoes);
        campo.addEventListener('blur', () => this.#fechar(), opcoes);
        this.#lista.addEventListener('pointerdown', evento => {
            if (evento.target instanceof Element && evento.target.closest('[role="option"]')) {
                evento.preventDefault();
            }
        }, opcoes);
        this.#lista.addEventListener('click', evento => {
            const opcao = evento.target instanceof Element
                ? evento.target.closest('[data-indice-mencao]') : null;
            if (opcao) {
                this.#selecionar(Number(opcao.dataset.indiceMencao));
            }
        }, opcoes);
    }

    #antesDeEditar(evento) {
        this.#edicao = {
            inicio: this.#campo.selectionStart,
            fim: this.#campo.selectionEnd,
            tipo: evento.inputType,
        };
    }

    /**
     * Reconstrói uma edição apenas quando as fronteiras anteriores a comprovam.
     * Não procura fragmentos iguais para transferir identidades entre menções.
     */
    #sincronizar(edicaoConfirmada = false) {
        const anterior = this.#estado.texto;
        const atual = this.#campo.value;
        const edicao = edicaoConfirmada ? this.#edicao : null;
        this.#edicao = null;
        if (atual === anterior && edicao === null) {
            return;
        }

        if (edicao && !['historyUndo', 'historyRedo'].includes(edicao.tipo)) {
            let { inicio, fim } = edicao;
            if (inicio === fim && atual.length < anterior.length) {
                if (edicao.tipo?.endsWith('Backward')) {
                    inicio = this.#campo.selectionStart;
                } else if (edicao.tipo?.endsWith('Forward')) {
                    fim += anterior.length - atual.length;
                }
            }
            const fimInsercao = atual.length - (anterior.length - fim);
            if (inicio >= 0 && fim >= inicio && fim <= anterior.length && fimInsercao >= inicio
                && atual.slice(0, inicio) === anterior.slice(0, inicio)
                && atual.slice(fimInsercao) === anterior.slice(fim)) {
                try {
                    this.#estado.substituir(inicio, fim, atual.slice(inicio, fimInsercao));
                    return;
                } catch (erro) {
                    if (!(erro instanceof RangeError || erro instanceof TypeError)) {
                        throw erro;
                    }
                }
            }
        }

        // Sem informação suficiente sobre a edição, nunca adivinhar destinatários.
        const tinhaMencoes = this.#estado.obterMencoes().length > 0;
        this.#estado = new EstadoMencoes(atual);
        if (tinhaMencoes) {
            this.#aviso.textContent = 'As associações das menções foram removidas. Seleciona novamente os utilizadores.';
        }
    }

    #aoEditar() {
        this.#sincronizar(true);
        this.#agendarPesquisa();
    }

    #consultaAtual() {
        if (this.#destruido || this.#composicao || !this.#campo.isConnected
            || this.#campo.disabled || this.#campo.readOnly || document.activeElement !== this.#campo
            || this.#campo.selectionStart !== this.#campo.selectionEnd) {
            return null;
        }
        try {
            return this.#estado.obterPesquisa(this.#campo.selectionEnd);
        } catch (erro) {
            if (!(erro instanceof RangeError)) {
                throw erro;
            }
            return null;
        }
    }

    #agendarPesquisa() {
        const consulta = this.#consultaAtual();
        if (consulta && this.#consulta && this.#consulta.inicio === consulta.inicio
            && this.#consulta.fim === consulta.fim && this.#consulta.pesquisa === consulta.pesquisa) {
            return;
        }
        this.#fechar();
        if (!consulta) {
            return;
        }
        this.#consulta = consulta;
        this.#painel.hidden = false;
        this.#apresentarEstadoPesquisa('A pesquisar utilizadores…');
        this.#posicionador = createPopper(this.#campo, this.#painel, {
            placement: 'bottom-start',
            strategy: 'fixed',
            modifiers: [
                { name: 'offset', options: { offset: [0, 4] } },
                { name: 'flip', options: { fallbackPlacements: ['top-start'], padding: 8 } },
                { name: 'preventOverflow', options: { padding: 8, altAxis: true } },
            ],
        });
        this.#temporizador = setTimeout(() => {
            this.#temporizador = null;
            void this.#obterResultados(consulta);
        }, this.#atraso);
    }

    async #obterResultados(consulta) {
        try {
            const resultados = await this.#pesquisa.obter(consulta.pesquisa);
            const atual = this.#consultaAtual();
            if (this.#consulta !== consulta || !atual || atual.inicio !== consulta.inicio
                || atual.fim !== consulta.fim || atual.pesquisa !== consulta.pesquisa || resultados === null) {
                return;
            }
            if (!Array.isArray(resultados)) {
                throw new TypeError('Resposta de pesquisa inválida.');
            }
            this.#resultados = resultados.filter(utilizador => utilizador
                && Number.isSafeInteger(utilizador.id) && utilizador.id > 0
                && typeof utilizador.nome === 'string' && utilizador.nome.trim() !== '').slice(0, 10);
            this.#renderizar();
        } catch {
            if (this.#consulta === consulta) {
                this.#apresentarEstadoPesquisa('Não foi possível pesquisar utilizadores.');
                this.#consulta = null;
            }
        }
    }

    #apresentarEstadoPesquisa(mensagem, mostrar = true) {
        this.#estadoPesquisa.textContent = mensagem;
        this.#mensagemPesquisa.textContent = mostrar ? mensagem : '';
        this.#mensagemPesquisa.hidden = !mostrar;
        this.#lista.hidden = mostrar;
        void this.#posicionador?.update();
    }

    #renderizar() {
        this.#lista.replaceChildren();
        const vazio = this.#resultados.length === 0;
        this.#apresentarEstadoPesquisa(vazio
            ? 'Nenhum utilizador encontrado.' : `${this.#resultados.length} sugestões disponíveis.`, vazio);
        this.#resultados.forEach((utilizador, indice) => {
            const opcao = document.createElement('div');
            opcao.className = 'list-group-item list-group-item-action py-1 px-2';
            opcao.id = `${this.#lista.id}-${indice}`;
            opcao.dataset.indiceMencao = String(indice);
            opcao.setAttribute('role', 'option');
            const nome = document.createElement('span');
            nome.textContent = utilizador.nome;
            opcao.append(nome);
            if (this.#resultados.some(outro => outro.id !== utilizador.id && outro.nome === utilizador.nome)) {
                const identificador = document.createElement('small');
                identificador.className = 'ms-2';
                identificador.textContent = `#${utilizador.id}`;
                opcao.append(identificador);
            }
            this.#lista.append(opcao);
        });
        this.#lista.scrollTop = 0;
        this.#destacar(this.#resultados.length > 0 ? 0 : -1);
        void this.#posicionador?.update();
    }

    #destacar(indice) {
        this.#indice = indice;
        Array.from(this.#lista.children).forEach((opcao, atual) => {
            opcao.classList.toggle('active', atual === indice);
            opcao.setAttribute('aria-selected', String(atual === indice));
        });
        const opcao = this.#lista.children[indice];
        if (opcao) {
            this.#campo.setAttribute('aria-activedescendant', opcao.id);
            // Deslocar apenas a lista, sem alterar a posição da página.
            const limites = this.#lista.getBoundingClientRect();
            const item = opcao.getBoundingClientRect();
            if (item.top < limites.top) {
                this.#lista.scrollTop += item.top - limites.top;
            } else if (item.bottom > limites.bottom) {
                this.#lista.scrollTop += item.bottom - limites.bottom;
            }
        } else {
            this.#campo.removeAttribute('aria-activedescendant');
        }
    }

    #aoPremirTecla(evento) {
        if (evento.isComposing || this.#composicao || this.#painel.hidden) {
            return;
        }
        // Não intercetar atalhos de seleção, navegação ou edição de texto.
        if (evento.shiftKey || evento.ctrlKey || evento.altKey || evento.metaKey) {
            return;
        }
        const atual = this.#consultaAtual();
        if (this.#campo.value !== this.#estado.texto || !atual || !this.#consulta
            || atual.inicio !== this.#consulta.inicio || atual.fim !== this.#consulta.fim
            || atual.pesquisa !== this.#consulta.pesquisa) {
            this.#fechar();
            return;
        }
        if (evento.key === 'Escape') {
            evento.preventDefault();
            evento.stopPropagation();
            this.#fechar();
        } else if (this.#resultados.length > 0 && ['ArrowDown', 'ArrowUp'].includes(evento.key)) {
            evento.preventDefault();
            const passo = evento.key === 'ArrowDown' ? 1 : -1;
            this.#destacar((this.#indice + passo + this.#resultados.length) % this.#resultados.length);
        } else if (evento.key === 'Enter' && this.#indice >= 0) {
            evento.preventDefault();
            this.#selecionar(this.#indice);
        }
    }

    #selecionar(indice) {
        this.#sincronizar();
        const atual = this.#consultaAtual();
        const consulta = this.#consulta;
        const utilizador = this.#resultados[indice];
        if (!atual || !consulta || !utilizador || atual.inicio !== consulta.inicio
            || atual.fim !== consulta.fim || atual.pesquisa !== consulta.pesquisa) {
            this.#fechar();
            return;
        }
        const posicao = this.#estado.selecionar(consulta, utilizador,
            this.#campo.maxLength >= 0 ? this.#campo.maxLength : Infinity);
        if (posicao === null) {
            this.#aviso.textContent = 'Não foi possível inserir a menção. Verifica o limite do texto e das menções.';
            this.#fechar();
            return;
        }
        this.#fechar();
        this.#campo.value = this.#estado.texto;
        this.#campo.setSelectionRange(posicao, posicao);
        this.#campo.dispatchEvent(new Event('input', { bubbles: true }));
    }

    #fechar() {
        clearTimeout(this.#temporizador);
        this.#temporizador = null;
        this.#pesquisa.cancelar();
        this.#consulta = null;
        this.#resultados = [];
        this.#indice = -1;
        this.#posicionador?.destroy();
        this.#posicionador = null;
        this.#painel.hidden = true;
        this.#lista.hidden = true;
        this.#lista.replaceChildren();
        this.#mensagemPesquisa.textContent = '';
        this.#mensagemPesquisa.hidden = true;
        this.#estadoPesquisa.textContent = '';
        this.#campo.removeAttribute('aria-activedescendant');
    }

    obterDadosSubmissao() {
        this.#sincronizar();
        return this.#estado.obterDadosSubmissao();
    }

    /** Reposição explícita, por exemplo após uma submissão ou abertura da edição. */
    repor(texto = '', mencoes = []) {
        const estado = new EstadoMencoes(texto, mencoes);
        this.#fechar();
        this.#edicao = null;
        this.#estado = estado;
        this.#campo.value = texto;
        this.#aviso.textContent = '';
    }

    destruir() {
        if (this.#destruido) {
            return;
        }
        this.#destruido = true;
        this.#fechar();
        this.#eventos.abort();
        this.#estadoPesquisa.remove();
        this.#painel.remove();
        this.#aviso.remove();
        for (const [atributo, valor] of this.#atributos) {
            if (valor === null) {
                this.#campo.removeAttribute(atributo);
            } else {
                this.#campo.setAttribute(atributo, valor);
            }
        }
    }
}

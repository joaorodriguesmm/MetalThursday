import axios from './ClienteHttp';
import EditorMencoes from './EditorMencoes.js';

const SELETOR = 'textarea[data-endereco-mencoes][name$="[descricao]"]';
const instancias = new WeakMap();
// Valor deliberadamente inválido para as regras de validação do servidor.
const MENCOES_POR_RECUPERAR = 'mencoes_por_recuperar';

/** Mantém os metadados junto do textarea, independentemente da ordem das secções. */
export default class IntegracaoMencoesSeccoes {
    constructor(formulario) {
        const anterior = instancias.get(formulario);
        if (anterior) {
            return anterior;
        }
        this.formulario = formulario;
        this.campos = new Map();
        this.inicializar(formulario);
        formulario.addEventListener('input', evento => {
            const entrada = this.campos.get(evento.target);
            if (entrada) {
                this.sincronizarCampo(evento.target, entrada);
            }
        });
        formulario.addEventListener('submit', () => this.sincronizar(), true);
        formulario.addEventListener('reset', evento => {
            queueMicrotask(() => {
                if (!evento.defaultPrevented) {
                    for (const [campo, entrada] of this.campos) {
                        this.repor(campo, entrada);
                    }
                }
            });
        });
        this.observador = new MutationObserver(() => {
            // Uma mudança de ordem move os mesmos elementos; não destrói editores.
            for (const [campo, entrada] of this.campos) {
                if (!formulario.contains(campo)) {
                    entrada.editor?.destruir();
                    entrada.eventos.abort();
                    entrada.oculto.remove();
                    entrada.aviso.remove();
                    this.campos.delete(campo);
                }
            }
        });
        this.observador.observe(formulario, { childList: true, subtree: true });
        instancias.set(formulario, this);
    }

    inicializar(contentor) {
        for (const campo of contentor.querySelectorAll(SELETOR)) {
            if (!(campo instanceof HTMLTextAreaElement) || this.campos.has(campo)) {
                continue;
            }
            const endereco = new URL(campo.dataset.enderecoMencoes, document.baseURI);
            if (endereco.origin !== window.location.origin) {
                throw new TypeError('Endereço de pesquisa de menções inválido.');
            }
            const oculto = document.createElement('input');
            oculto.type = 'hidden';
            const aviso = document.createElement('div');
            aviso.className = 'small text-warning-emphasis mt-1';
            const mensagem = document.createElement('span');
            mensagem.setAttribute('role', 'status');
            mensagem.textContent = 'Não foi possível recuperar as menções. Reabre o formulário ou limpa explicitamente as associações.';
            const limpar = document.createElement('button');
            limpar.type = 'button';
            limpar.className = 'btn btn-sm btn-warning ms-2';
            limpar.textContent = 'Limpar associações de menções';
            aviso.append(mensagem, limpar);
            campo.after(oculto, aviso);
            const entrada = { oculto, aviso, editor: null, eventos: new AbortController(), endereco,
                original: campo.dataset.mencoesOriginais ?? 'null' };
            this.campos.set(campo, entrada);
            limpar.addEventListener('click', () => {
                this.ativar(campo, entrada, []);
                campo.dispatchEvent(new Event('input', { bubbles: true }));
                campo.focus();
            }, { signal: entrada.eventos.signal });
            this.repor(campo, entrada);
        }
    }

    ativar(campo, entrada, mencoes) {
        entrada.editor?.destruir();
        entrada.editor = null;
        entrada.editor = new EditorMencoes(campo, {
            mencoes,
            pesquisar: async (pesquisa, signal) => {
                const resposta = await axios.get(entrada.endereco.href, { params: { pesquisa }, signal });
                return resposta.data?.utilizadores;
            },
        });
        entrada.aviso.hidden = true;
        this.sincronizarCampo(campo, entrada);
    }

    repor(campo, entrada) {
        entrada.editor?.destruir();
        entrada.editor = null;
        try {
            const mencoes = JSON.parse(entrada.original);
            if (Array.isArray(mencoes)) {
                this.ativar(campo, entrada, mencoes);
                return;
            }
        } catch (erro) {
            if (!(erro instanceof SyntaxError || erro instanceof TypeError || erro instanceof RangeError)) {
                throw erro;
            }
        }
        // Não converter dados desconhecidos ou inválidos numa remoção explícita.
        entrada.aviso.hidden = false;
        // Nunca reenviar intervalos que o editor não conseguiu validar. Uma
        // alteração do texto poderia torná-los válidos para outro destinatário.
        entrada.oculto.value = MENCOES_POR_RECUPERAR;
        this.sincronizarCampo(campo, entrada);
    }

    sincronizarCampo(campo, entrada) {
        entrada.oculto.name = campo.name.replace(/\[descricao\]$/, '[mencoes]');
        entrada.oculto.disabled = campo.matches(':disabled')
            || (entrada.editor === null && entrada.original === 'null');
        if (entrada.editor) {
            entrada.oculto.value = JSON.stringify(entrada.editor.obterDadosSubmissao().mencoes);
        }
    }

    sincronizar() {
        for (const [campo, entrada] of this.campos) {
            if (this.formulario.contains(campo)) {
                this.sincronizarCampo(campo, entrada);
            }
        }
    }
}

import axios from './ClienteHttp';
import EditorMencoes from './EditorMencoes.js';

const editores = new WeakMap();

/** Ativa apenas os campos que declaram explicitamente o endereço de pesquisa. */
export function obterEditorMencoes(campo) {
    if (!(campo instanceof HTMLTextAreaElement) || !campo.dataset.enderecoMencoes) {
        return null;
    }
    if (editores.has(campo)) {
        return editores.get(campo);
    }

    const endereco = new URL(campo.dataset.enderecoMencoes, document.baseURI);
    if (endereco.origin !== window.location.origin) {
        throw new TypeError('Endereço de pesquisa de menções inválido.');
    }
    const mencoes = JSON.parse(campo.dataset.mencoesOriginais ?? '[]');
    const editor = new EditorMencoes(campo, {
        mencoes,
        pesquisar: async (pesquisa, signal) => {
            const resposta = await axios.get(endereco.href, { params: { pesquisa }, signal });
            return resposta.data?.utilizadores;
        },
    });
    editores.set(campo, editor);
    campo.form?.addEventListener('reset', evento => {
        queueMicrotask(() => {
            if (!evento.defaultPrevented && campo.value === campo.defaultValue) {
                editor.repor(campo.value, JSON.parse(campo.dataset.mencoesOriginais ?? '[]'));
            }
        });
    });
    return editor;
}

/** Acrescenta as menções ao FormData sem alterar os restantes formulários. */
export function obterDadosFormularioComMencoes(formulario) {
    const dados = new FormData(formulario);
    const campo = formulario.elements.namedItem('conteudo');
    if (!(campo instanceof HTMLTextAreaElement) || !dados.has('conteudo')) {
        return dados;
    }
    const editor = obterEditorMencoes(campo);
    if (editor !== null) {
        const { mencoes } = editor.obterDadosSubmissao();
        dados.set('mencoes', JSON.stringify(mencoes));
    }
    return dados;
}

/** Repõe o conteúdo confirmado pelo servidor ou o original ao cancelar. */
export function reporEditorMencoes(campo, texto, mencoes) {
    if (!campo.dataset.enderecoMencoes) {
        return;
    }
    const editor = editores.get(campo);
    if (editor) {
        editor.repor(texto, mencoes);
    }
    campo.dataset.mencoesOriginais = JSON.stringify(mencoes);
}

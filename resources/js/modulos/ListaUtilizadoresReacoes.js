import Dropdown from 'bootstrap/js/dist/dropdown';
import axios from './ClienteHttp.js';
import { obterGrupoReacoes } from './ApresentadorReacoes.js';

const estados = new WeakMap();

/**
 * Constrói a lista de utilizadores sem interpretar HTML.
 */
function construirLista(grupo, dados) {
    const indicadores = Array.from(
        grupo.querySelectorAll('[data-contagem-reacao]'),
    );

    const tipos = indicadores.map(
        (elemento) => elemento.dataset.contagemReacao,
    );

    if (
        !dados
        || typeof dados !== 'object'
        || Array.isArray(dados)
        || tipos.length === 0
        || Object.keys(dados).length !== tipos.length
        || tipos.some((tipo) =>
            !Object.hasOwn(dados, tipo)
            || !Array.isArray(dados[tipo])
            || dados[tipo].some((nome) => typeof nome !== 'string')
        )
    ) {
        throw new TypeError('Lista de reações inválida.');
    }

    const opcoes = new Map(
        Array.from(grupo.querySelectorAll('[data-reacao]'))
            .map((elemento) => [elemento.dataset.reacao, elemento]),
    );

    const fragmento = document.createDocumentFragment();

    for (const indicador of indicadores) {
        const tipo = indicador.dataset.contagemReacao;
        const nomes = dados[tipo];

        if (nomes.length === 0) {
            continue;
        }

        const opcao = opcoes.get(tipo);
        const titulo = document.createElement('p');

        titulo.className = 'fw-semibold mb-1';

        const designacao = opcao?.dataset.designacaoReacao
            ?? indicador.querySelector('.visually-hidden')?.textContent.trim()
            ?? tipo;

        titulo.textContent = [
            opcao?.dataset.emojiReacao,
            designacao,
        ].filter(Boolean).join(' ');

        const lista = document.createElement('ul');
        lista.className = 'list-unstyled mb-2';

        for (const nome of nomes) {
            const item = document.createElement('li');
            item.className = 'text-break';
            item.textContent = nome;
            lista.append(item);
        }

        fragmento.append(titulo, lista);
    }

    if (!fragmento.hasChildNodes()) {
        fragmento.append('Ainda não existem reações.');
    }

    return fragmento;
}

/**
 * Carrega os utilizadores apenas quando a lista é solicitada.
 */
export async function carregarLista(botao, endereco) {
    const grupo = obterGrupoReacoes(botao);
    const lista = grupo?.querySelector('[data-lista-utilizadores-reacoes]');

    if (!lista || !botao.isConnected || estados.has(botao)) {
        return;
    }

    const estado = {};
    estados.set(botao, estado);

    const continuaAtual = () =>
        botao.isConnected
        && lista.isConnected
        && estados.get(botao) === estado;

    lista.textContent = 'A carregar...';
    lista.setAttribute('aria-busy', 'true');

    try {
        if (endereco === null) {
            throw new TypeError('Endereço de reações inválido.');
        }

        const resposta = await axios.get(endereco);

        if (!continuaAtual()) {
            return;
        }

        const conteudo = construirLista(
            grupo,
            resposta.data?.utilizadores_por_reacao,
        );

        lista.replaceChildren(conteudo);
    } catch {
        if (continuaAtual()) {
            lista.textContent =
                'Não foi possível carregar as reações. Tenta novamente.';

            estados.delete(botao);
        }
    } finally {
        if (
            continuaAtual()
            || (botao.isConnected && !estados.has(botao))
        ) {
            lista.removeAttribute('aria-busy');

            if (
                lista.isConnected
                && botao.getAttribute('aria-expanded') === 'true'
            ) {
                Dropdown.getInstance(botao)?.update();
            }
        }
    }
}

/**
 * Invalida resultados anteriores após uma alteração da reação.
 */
export function invalidarLista(botaoReacao) {
    const grupo = obterGrupoReacoes(botaoReacao);
    const botao = grupo?.querySelector('[data-abrir-utilizadores-reacoes]');
    const lista = grupo?.querySelector('[data-lista-utilizadores-reacoes]');

    if (!botao || !lista) {
        return;
    }

    estados.delete(botao);

    lista.textContent = 'A carregar...';
    lista.removeAttribute('aria-busy');
}

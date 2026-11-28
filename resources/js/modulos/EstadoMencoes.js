/**
 * Gere as ocorrências selecionadas sem inferir destinatários a partir do nome.
 * As posições internas seguem os pontos de código Unicode usados pelo PHP.
 * A interface converte as seleções UTF-16 do textarea nas fronteiras do módulo.
 */
const MAXIMO_OCORRENCIAS = 50;
const MAXIMO_PESQUISA = 100;
const CARACTERE_PALAVRA = /[\p{L}\p{N}\p{M}_@]/u;

function posicaoUnicode(texto, posicao) {
    if (!Number.isInteger(posicao) || posicao < 0 || posicao > texto.length) {
        throw new RangeError('Posição inválida no texto.');
    }

    const anterior = texto.charCodeAt(posicao - 1);
    const seguinte = texto.charCodeAt(posicao);

    if (anterior >= 0xD800 && anterior <= 0xDBFF
        && seguinte >= 0xDC00 && seguinte <= 0xDFFF) {
        throw new RangeError('A posição divide um carácter Unicode.');
    }

    return Array.from(texto.slice(0, posicao)).length;
}

function fronteirasValidas(caracteres, inicio, comprimento) {
    return caracteres[inicio] === '@'
        && !CARACTERE_PALAVRA.test(caracteres[inicio - 1] ?? '')
        && !CARACTERE_PALAVRA.test(caracteres[inicio + comprimento] ?? '');
}

export default class EstadoMencoes {
    #texto;
    #mencoes;

    constructor(texto = '', mencoes = []) {
        if (typeof texto !== 'string' || texto.includes('\r') || !Array.isArray(mencoes)
            || mencoes.length > MAXIMO_OCORRENCIAS) {
            throw new TypeError('Estado inicial de menções inválido.');
        }

        this.#texto = texto;
        const caracteres = Array.from(texto);
        this.#mencoes = mencoes.map(({ utilizador_id, inicio, comprimento }) => {
            if (!Number.isSafeInteger(utilizador_id) || utilizador_id < 1
                || !Number.isSafeInteger(inicio) || inicio < 0
                || !Number.isSafeInteger(comprimento) || comprimento < 2
                || inicio + comprimento > caracteres.length
                || !fronteirasValidas(caracteres, inicio, comprimento)) {
                throw new TypeError('Ocorrência de menção inválida.');
            }

            return { utilizador_id, inicio, comprimento };
        }).sort((a, b) => a.inicio - b.inicio);

        if (this.#mencoes.some((mencao, indice, lista) => indice > 0
            && lista[indice - 1].inicio + lista[indice - 1].comprimento > mencao.inicio)) {
            throw new TypeError('As ocorrências de menções não podem sobrepor-se.');
        }
    }

    get texto() {
        return this.#texto;
    }

    /** Devolve uma cópia independente dos dados utilizados durante a edição. */
    obterMencoes() {
        return this.#mencoes.map(mencao => ({ ...mencao }));
    }

    /**
     * Aplica uma substituição conhecida, com posições UTF-16 do textarea.
     * Alterar o interior de uma menção remove a associação, mesmo que o texto
     * introduzido seja igual. Nunca se procura outra ocorrência pelo nome.
     */
    substituir(inicio, fim, textoInserido) {
        if (typeof textoInserido !== 'string' || textoInserido.includes('\r') || fim < inicio) {
            throw new TypeError('Substituição inválida.');
        }

        const primeiro = posicaoUnicode(this.#texto, inicio);
        const ultimo = posicaoUnicode(this.#texto, fim);
        const diferenca = Array.from(textoInserido).length - (ultimo - primeiro);
        const texto = this.#texto.slice(0, inicio) + textoInserido + this.#texto.slice(fim);
        const caracteres = Array.from(texto);

        this.#mencoes = this.#mencoes.flatMap(mencao => {
            const termina = mencao.inicio + mencao.comprimento;
            let posicao = mencao.inicio;

            if (termina <= primeiro) {
                // A ocorrência encontra-se antes da edição.
            } else if (posicao >= ultimo) {
                posicao += diferenca;
            } else {
                return [];
            }

            if (!fronteirasValidas(caracteres, posicao, mencao.comprimento)) {
                return [];
            }

            return [{ ...mencao, inicio: posicao }];
        });
        this.#texto = texto;
    }

    /** Identifica o termo @ em edição, sem confundir endereços de e-mail. */
    obterPesquisa(posicao) {
        const fim = posicaoUnicode(this.#texto, posicao);
        const inicio = this.#texto.lastIndexOf('@', posicao - 1);

        if (posicao === 0 || inicio < 0 || inicio >= posicao) {
            return null;
        }

        const caracteres = Array.from(this.#texto);
        const inicioUnicode = posicaoUnicode(this.#texto, inicio);
        const pesquisa = this.#texto.slice(inicio + 1, posicao);

        if (CARACTERE_PALAVRA.test(caracteres[inicioUnicode - 1] ?? '')
            || /[\r\n\t@]/u.test(pesquisa) || Array.from(pesquisa).length > MAXIMO_PESQUISA
            || this.#mencoes.some(mencao => mencao.inicio < fim
                && mencao.inicio + mencao.comprimento > inicioUnicode)) {
            return null;
        }

        return { inicio, fim: posicao, pesquisa };
    }

    /** Insere apenas a sugestão selecionada e devolve a posição do cursor. */
    selecionar(pesquisa, utilizador, maximoTexto = Infinity) {
        const atual = this.obterPesquisa(pesquisa.fim);

        if (atual === null || atual.inicio !== pesquisa.inicio || atual.pesquisa !== pesquisa.pesquisa
            || !Number.isSafeInteger(utilizador.id) || utilizador.id < 1
            || typeof utilizador.nome !== 'string' || utilizador.nome.trim() === ''
            || /[\r\n\t]/u.test(utilizador.nome) || this.#mencoes.length >= MAXIMO_OCORRENCIAS) {
            return null;
        }

        const fragmento = `@${utilizador.nome}`;
        const insercao = `${fragmento} `;
        const novoTexto = this.#texto.slice(0, atual.inicio) + insercao + this.#texto.slice(atual.fim);

        if (novoTexto.length > maximoTexto) {
            return null;
        }

        const inicio = posicaoUnicode(this.#texto, atual.inicio);
        this.substituir(atual.inicio, atual.fim, insercao);
        this.#mencoes.push({ utilizador_id: utilizador.id, inicio, comprimento: Array.from(fragmento).length });
        this.#mencoes.sort((a, b) => a.inicio - b.inicio);

        return atual.inicio + insercao.length;
    }

    /** Adapta as posições ao texto normalizado pelos pedidos Laravel. */
    obterDadosSubmissao() {
        const prefixo = this.#texto.match(/^[ \t\n]*/u)[0];
        const deslocamento = Array.from(prefixo).length;
        const texto = this.#texto.replace(/^[ \t\n]+|[ \t\n]+$/gu, '');

        return {
            texto,
            mencoes: this.#mencoes.map(mencao => ({ ...mencao, inicio: mencao.inicio - deslocamento })),
        };
    }
}

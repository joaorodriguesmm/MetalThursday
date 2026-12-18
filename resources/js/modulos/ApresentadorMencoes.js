/**
 * Prepara a validacao IDNA apenas quando existem dominios Punycode.
 * Uma falha de carregamento nunca autoriza ligacoes nao validadas.
 */
export function prepararValidadorIdna(
    ligacoes,
    carregar = () => import('tr46'),
) {
    const necessario = Array.isArray(ligacoes)
        && ligacoes.some((ligacao) => {
            if (typeof ligacao?.url !== 'string') {
                return false;
            }

            const autoridade = /^https?:\/\/([^/?#]+)/iu
                .exec(ligacao.url)?.[1];

            return typeof autoridade === 'string'
                && !autoridade.includes('@')
                && !autoridade.startsWith('[')
                && /(?:^|\.)xn--/iu.test(autoridade);
        });

    if (!necessario) {
        return null;
    }

    return Promise.resolve()
        .then(() => carregar())
        .then(({ default: biblioteca }) => {
            if (typeof biblioteca?.toASCII !== 'function') {
                return null;
            }

            return (dominio) => biblioteca.toASCII(dominio, {
                checkHyphens: true,
                checkBidi: true,
                checkJoiners: true,
                useSTD3ASCIIRules: true,
                verifyDNSLength: true,
                transitionalProcessing: false,
                ignoreInvalidPunycode: false,
            }) === dominio;
        })
        .catch(() => null);
}

/** Acrescenta texto simples, preservando as quebras de linha. */
function acrescentarTexto(elemento, texto) {
    texto.split(/\r\n|\r|\n/u).forEach((linha, indice) => {
        if (indice > 0) {
            elemento.append(document.createElement('br'));
        }
        elemento.append(document.createTextNode(linha));
    });
}

/** Valida defensivamente um endereço recebido do servidor. */
function enderecoLigacaoValido(url, rotulo, validadorIdna) {
    if (typeof url !== 'string'
        || !/^https?:\/\//iu.test(url)
        || /[^\x21-\x7e]/u.test(url)
        || /[\\<>"]/u.test(url)
        || /%(?![0-9a-f]{2})/iu.test(url)) {
        return false;
    }

    const esperado = /^www\./iu.test(rotulo)
        ? `https://${rotulo}`
        : rotulo;

    if (url !== esperado) {
        return false;
    }

    const autoridade = url.split('://')[1]?.split(/[/?#]/u)[0];

    if (!autoridade
        || autoridade.includes('@')
        || /:(?:[0-9]{6,})?$/u.test(autoridade)) {
        return false;
    }

    try {
        const endereco = new URL(url);

        // A normalização de IPv6 é legítima e não altera o destino.
        // Nos restantes domínios, rejeitam-se interpretações ambíguas.
        if (!autoridade.startsWith('[')) {
            const hostOriginal = autoridade
                .replace(/:[0-9]+$/u, '')
                .toLowerCase()
                .replace(/\.$/u, '');

            const hostInterpretado = endereco.hostname
                .toLowerCase()
                .replace(/\.$/u, '');

            const partesValidas = hostOriginal.split('.').every(
                (parte) => /^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/u.test(parte),
            );

            if (hostOriginal !== hostInterpretado
                || hostOriginal.length > 253
                || !partesValidas
                || (/^www\./iu.test(rotulo) && hostOriginal === 'www')) {
                return false;
            }

            // Dominios Punycode exigem validacao IDNA explicita.
            if (/(?:^|\.)xn--/u.test(hostOriginal)
                && (typeof validadorIdna !== 'function'
                    || !validadorIdna(hostOriginal))) {
                return false;
            }
        }

        return ['http:', 'https:'].includes(endereco.protocol)
            && endereco.hostname !== ''
            && endereco.username === ''
            && endereco.password === '';
    } catch {
        return false;
    }
}

/**
 * Valida os metadados das ligações sem reconhecer novos endereços.
 * Uma lista inconsistente é integralmente ignorada.
 */
function validarLigacoes(caracteres, ligacoes, validadorIdna) {
    if (!Array.isArray(ligacoes) || ligacoes.length > caracteres.length) {
        return [];
    }

    const validadas = [];

    for (const ligacao of ligacoes) {
        if (!ligacao
            || !Number.isSafeInteger(ligacao.inicio)
            || !Number.isSafeInteger(ligacao.comprimento)
            || ligacao.inicio < 0
            || ligacao.inicio >= caracteres.length
            || ligacao.comprimento < 1
            || ligacao.comprimento > caracteres.length - ligacao.inicio) {
            return [];
        }

        const fim = ligacao.inicio + ligacao.comprimento;
        const rotulo = caracteres.slice(ligacao.inicio, fim).join('');

        if (!enderecoLigacaoValido(ligacao.url, rotulo, validadorIdna)) {
            return [];
        }

        validadas.push({
            inicio: ligacao.inicio,
            fim,
            rotulo,
            url: ligacao.url,
        });
    }

    validadas.sort((a, b) => a.inicio - b.inicio);

    let posicao = 0;

    for (const ligacao of validadas) {
        if (ligacao.inicio < posicao) {
            return [];
        }

        posicao = ligacao.fim;
    }

    return validadas;
}

/** Apresenta ligações integralmente contidas num segmento sem menções. */
function acrescentarSegmento(elemento, caracteres, inicio, fim, ligacoes) {
    let posicao = inicio;

    for (const ligacao of ligacoes) {
        if (ligacao.inicio >= fim) {
            break;
        }

        if (ligacao.inicio < posicao || ligacao.fim > fim) {
            continue;
        }

        acrescentarTexto(
            elemento,
            caracteres.slice(posicao, ligacao.inicio).join(''),
        );

        const ancora = document.createElement('a');

        ancora.className = 'ligacao-comentario';
        ancora.setAttribute('href', ligacao.url);
        ancora.setAttribute('target', '_blank');
        ancora.setAttribute('rel', 'noopener noreferrer ugc');
        ancora.setAttribute(
            'aria-label',
            `${ligacao.rotulo} (abre num novo separador)`,
        );
        ancora.textContent = ligacao.rotulo;

        elemento.append(ancora);

        posicao = ligacao.fim;
    }

    acrescentarTexto(elemento, caracteres.slice(posicao, fim).join(''));
}

/**
 * Apresenta menções e ligações recebidas do servidor.
 * Nunca interpreta o conteúdo nem os metadados como HTML.
 * Menções inconsistentes degradam toda a apresentação para texto simples.
 */
export function apresentarTextoComMencoes(
    elemento,
    texto,
    mencoes = [],
    perfisMencionados = {},
    ligacoes = [],
    validadorIdna = null,
) {
    const simples = () => {
        elemento.replaceChildren();
        acrescentarTexto(elemento, texto);
    };

    if (!Array.isArray(mencoes) || mencoes.length > 50
        || mencoes.some((mencao) => !mencao
            || !Number.isSafeInteger(mencao.utilizador_id) || mencao.utilizador_id < 1
            || !Number.isSafeInteger(mencao.inicio) || mencao.inicio < 0
            || !Number.isSafeInteger(mencao.comprimento) || mencao.comprimento < 2)) {
        simples();
        return;
    }

    const caracteres = Array.from(texto);
    const ligacoesValidadas = validarLigacoes(
        caracteres,
        ligacoes,
        validadorIdna,
    );
    const fragmento = document.createDocumentFragment();
    const limite = /[\p{L}\p{N}\p{M}_@]/u;
    let posicao = 0;

    for (const mencao of [...mencoes].sort((a, b) => a.inicio - b.inicio)) {
        const { utilizador_id: identificador, inicio, comprimento } = mencao;

        if (inicio < posicao || inicio > caracteres.length
            || comprimento > caracteres.length - inicio) {
            simples();
            return;
        }

        const fim = inicio + comprimento;
        const rotulo = caracteres.slice(inicio, fim).join('');

        if (!rotulo.startsWith('@') || /[\r\n]/u.test(rotulo)
            || limite.test(caracteres[inicio - 1] ?? '')
            || limite.test(caracteres[fim] ?? '')) {
            simples();
            return;
        }

        acrescentarSegmento(
            fragmento,
            caracteres,
            posicao,
            inicio,
            ligacoesValidadas,
        );

        const endereco = perfisMencionados && typeof perfisMencionados === 'object'
            && Object.hasOwn(perfisMencionados, identificador)
            ? perfisMencionados[identificador] : null;

        const perfilDisponivel = typeof endereco === 'string'
            && /^\/(?!\/)(?:[A-Za-z0-9._%~/-]+\/)?utilizadores\/[1-9]\d*\/perfil$/u.test(endereco)
            && endereco.endsWith(`/utilizadores/${identificador}/perfil`);

        const destaque = document.createElement(perfilDisponivel ? 'a' : 'span');

        if (perfilDisponivel) {
            destaque.setAttribute('href', endereco);
            destaque.setAttribute('target', '_blank');
            destaque.setAttribute('rel', 'noopener noreferrer');
            destaque.setAttribute('aria-label', `${rotulo} (abre num novo separador)`);
        }

        destaque.className = 'fw-semibold mencao-utilizador';
        destaque.dataset.mencaoUtilizador = String(identificador);
        destaque.textContent = rotulo;
        fragmento.append(destaque);

        posicao = fim;
    }

    acrescentarSegmento(
        fragmento,
        caracteres,
        posicao,
        caracteres.length,
        ligacoesValidadas,
    );

    elemento.replaceChildren(fragmento);
}

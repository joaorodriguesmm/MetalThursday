/**
 * Atualiza os indicadores do chat e das notificações em páginas autenticadas.
 */
const INTERVALO = 10000;
const CLASSE_INDICADOR = 'position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger text-white indicador-notificacoes';

function apresentar(ligacao, quantidade, chat) {
    const descricao = chat
        ? (quantidade === 0 ? 'Chat da comunidade. Não existem mensagens por ler.'
            : 'Chat da comunidade. ' + quantidade + (quantidade === 1 ? ' mensagem por ler.' : ' mensagens por ler.'))
        : (quantidade === 0 ? 'Notificações. Não existem notificações por ler.'
            : quantidade === 1 ? 'Notificações. Existe uma notificação por ler.'
                : 'Notificações. Existem ' + quantidade + ' notificações por ler.');

    ligacao.setAttribute('aria-label', descricao);
    if (chat) {
        ligacao.title = descricao;
    }

    let indicador = ligacao.querySelector('.indicador-notificacoes');
    if (quantidade === 0) {
        indicador?.remove();
        return;
    }
    if (!indicador) {
        indicador = document.createElement('span');
        indicador.className = CLASSE_INDICADOR;
        indicador.setAttribute('aria-hidden', 'true');
        ligacao.append(indicador);
    }
    indicador.textContent = quantidade > 99 ? '99+' : String(quantidade);
}

export default function iniciarIndicadorChat() {
    const ligacoes = [...document.querySelectorAll('[data-chat-indicadores]')];
    if (ligacoes.length === 0) {
        return;
    }

    const endereco = new URL(ligacoes[0].dataset.chatIndicadores, window.location.href);
    if (endereco.origin !== window.location.origin) {
        return;
    }

    let pedido = null;
    let pendente = false;
    let suspenso = false;
    let aguardarAte = 0;

    async function atualizar() {
        if (document.hidden || suspenso || Date.now() < aguardarAte) {
            return;
        }
        if (pedido !== null) {
            pendente = true;
            return;
        }
        pedido = new AbortController();
        try {
            const resposta = await fetch(endereco, {
                credentials: 'same-origin',
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                signal: pedido.signal,
            });
            if (resposta.redirected || [401, 403, 419].includes(resposta.status)) {
                suspenso = true;
                ligacoes.forEach((ligacao) => apresentar(ligacao, 0, true));
                return;
            }
            if (resposta.status === 429) {
                const segundos = Number(resposta.headers.get('Retry-After'));
                aguardarAte = Date.now() + Math.max(INTERVALO, Number.isFinite(segundos) ? segundos * 1000 : 30000);
                return;
            }
            if (!resposta.ok) {
                return;
            }
            const dados = await resposta.json();
            if (!Number.isSafeInteger(dados.mensagens_nao_lidas) || dados.mensagens_nao_lidas < 0
                || !Number.isSafeInteger(dados.notificacoes_nao_lidas) || dados.notificacoes_nao_lidas < 0) {
                return;
            }
            ligacoes.forEach((ligacao) => apresentar(ligacao, dados.mensagens_nao_lidas, true));
            document.querySelectorAll('.icone-notificacoes:not([data-chat-indicadores])')
                .forEach((ligacao) => apresentar(ligacao, dados.notificacoes_nao_lidas, false));
        } catch {
            // Uma falha temporária não apaga a última contagem confirmada.
        } finally {
            pedido = null;
            if (pendente) {
                pendente = false;
                void atualizar();
            }
        }
    }

    window.setInterval(() => { void atualizar(); }, INTERVALO);
    document.addEventListener('visibilitychange', () => { void atualizar(); });
    window.addEventListener('chat:indicadores-alterados', () => { void atualizar(); });
    window.addEventListener('pagehide', () => { pedido?.abort(); });
    window.addEventListener('pageshow', () => { void atualizar(); });
    void atualizar();
}

/**
 * Junta mensagens por identidade e revisão, sem recuar perante respostas atrasadas.
 */
export function integrarMensagens(mensagens, recebidas, apenasCarregadas = false) {
    let primeira = Infinity;
    for (const mensagem of mensagens.values()) {
        primeira = Math.min(primeira, mensagem.sequencia);
    }
    let alterado = false;

    for (const mensagem of recebidas) {
        const atual = mensagens.get(mensagem.id);
        if ((!atual && apenasCarregadas && primeira !== Infinity && mensagem.sequencia < primeira)
            || (atual && atual.versao >= mensagem.versao)) {
            continue;
        }

        mensagens.set(mensagem.id, mensagem);
        alterado = true;
    }

    return alterado;
}

export function ordenarMensagens(mensagens) {
    return [...mensagens.values()].sort((primeira, segunda) => primeira.sequencia - segunda.sequencia);
}

import { describe, expect, it } from 'vitest';
import { integrarMensagens, ordenarMensagens } from '../../../resources/js/modulos/EstadoMensagensChat';

describe('EstadoMensagensChat', () => {
    it('ordena pela sequência e não pela revisão', () => {
        const mensagens = new Map();
        integrarMensagens(mensagens, [
            { id: 2, sequencia: 2, versao: 2 },
            { id: 1, sequencia: 1, versao: 4 },
        ]);
        expect(ordenarMensagens(mensagens).map((mensagem) => mensagem.id)).toEqual([1, 2]);
    });

    it('não permite que uma resposta atrasada reponha conteúdo eliminado', () => {
        const mensagens = new Map();
        integrarMensagens(mensagens, [{ id: 1, sequencia: 1, versao: 3, conteudo: null }]);
        expect(integrarMensagens(mensagens, [{ id: 1, sequencia: 1, versao: 1, conteudo: 'Antiga' }])).toBe(false);
        expect(mensagens.get(1).conteudo).toBeNull();
    });

    it('mantém a janela do histórico ao sincronizar revisões de mensagens antigas', () => {
        const mensagens = new Map();
        integrarMensagens(mensagens, [{ id: 3, sequencia: 3, versao: 3 }]);
        integrarMensagens(mensagens, [
            { id: 1, sequencia: 1, versao: 4 },
            { id: 5, sequencia: 5, versao: 5 },
        ], true);
        expect(ordenarMensagens(mensagens).map((mensagem) => mensagem.id)).toEqual([3, 5]);
        integrarMensagens(mensagens, [{ id: 1, sequencia: 1, versao: 4 }]);
        expect(ordenarMensagens(mensagens).map((mensagem) => mensagem.id)).toEqual([1, 3, 5]);
    });
});

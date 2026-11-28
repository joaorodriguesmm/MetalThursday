import { describe, expect, it } from 'vitest';
import EstadoMencoes from '../../../resources/js/modulos/EstadoMencoes.js';
import PesquisaMencoes from '../../../resources/js/modulos/PesquisaMencoes.js';

const utilizador = { id: 7, nome: 'Álvaro' };
const ocorrencia = (inicio, id = 7) => ({ utilizador_id: id, inicio, comprimento: 7 });

describe('EstadoMencoes', () => {
    it('insere uma sugestão com espaços e conta pontos de código Unicode', () => {
        const estado = new EstadoMencoes('🤘 @Ál');
        const pesquisa = estado.obterPesquisa(estado.texto.length);
        const cursor = estado.selecionar(pesquisa, utilizador);
        expect(estado.texto).toBe('🤘 @Álvaro ');
        expect(cursor).toBe(estado.texto.length);
        expect(estado.obterMencoes()).toEqual([ocorrencia(2)]);
    });

    it('distingue utilizadores com o mesmo nome sem inferir identidades', () => {
        const estado = new EstadoMencoes('@');
        estado.selecionar(estado.obterPesquisa(1), utilizador);
        estado.substituir(estado.texto.length, estado.texto.length, '@');
        estado.selecionar(estado.obterPesquisa(estado.texto.length), { ...utilizador, id: 8 });
        expect(estado.obterMencoes()).toEqual([ocorrencia(0), ocorrencia(8, 8)]);
    });

    it('desloca as ocorrências após inserir emojis ou apagar texto anterior', () => {
        const estado = new EstadoMencoes('Olá @Álvaro', [ocorrencia(4)]);
        estado.substituir(0, 0, '🤘 ');
        expect(estado.obterMencoes()).toEqual([ocorrencia(6)]);
        estado.substituir(0, 3, '');
        expect(estado.obterMencoes()).toEqual([ocorrencia(4)]);
    });

    it('não transfere uma menção para outra ocorrência igual após apagar a primeira', () => {
        const estado = new EstadoMencoes('@Álvaro @Álvaro', [ocorrencia(0), ocorrencia(8, 8)]);
        estado.substituir(0, 8, '');
        expect(estado.obterMencoes()).toEqual([ocorrencia(0, 8)]);
    });

    it('remove a associação ao substituir parte da menção mesmo com texto igual', () => {
        const estado = new EstadoMencoes('@Álvaro', [ocorrencia(0)]);
        estado.substituir(1, 2, 'Á');
        expect(estado.texto).toBe('@Álvaro');
        expect(estado.obterMencoes()).toEqual([]);
    });

    it('remove associações que passaram a fazer parte de palavras', () => {
        const estado = new EstadoMencoes('@Álvaro', [ocorrencia(0)]);
        estado.substituir(7, 7, 's');
        expect(estado.obterMencoes()).toEqual([]);
    });

    it('normaliza espaços exteriores sem perder posições e preserva o texto de edição', () => {
        const estado = new EstadoMencoes(' \n🤘 @Álvaro \t', [ocorrencia(4)]);
        expect(estado.obterDadosSubmissao()).toEqual({ texto: '🤘 @Álvaro', mencoes: [ocorrencia(2)] });
        expect(estado.obterMencoes()).toEqual([ocorrencia(4)]);
    });

    it('não pesquisa endereços de e-mail nem menções já selecionadas', () => {
        const email = new EstadoMencoes('nome@exemplo');
        expect(email.obterPesquisa(email.texto.length)).toBeNull();
        const estado = new EstadoMencoes('@Álvaro', [ocorrencia(0)]);
        expect(estado.obterPesquisa(7)).toBeNull();
        expect(new EstadoMencoes('Olá @').obterPesquisa(5)).toEqual({ inicio: 4, fim: 5, pesquisa: '' });
    });

    it('rejeita seleção obsoleta e não excede o limite do campo', () => {
        const estado = new EstadoMencoes('@Á');
        const pesquisa = estado.obterPesquisa(2);
        expect(estado.selecionar(pesquisa, utilizador, 5)).toBeNull();
        estado.substituir(1, 2, 'B');
        expect(estado.selecionar(pesquisa, utilizador)).toBeNull();
        expect(estado.texto).toBe('@B');
    });

    it('rejeita sobreposições e posições que dividem emojis', () => {
        expect(() => new EstadoMencoes('@Álvaro', [ocorrencia(0), ocorrencia(0, 8)])).toThrow();
        const estado = new EstadoMencoes('🤘');
        expect(() => estado.substituir(1, 1, 'a')).toThrow();
        expect(estado.texto).toBe('🤘');
    });
});

describe('PesquisaMencoes', () => {
    it('ignora respostas tardias mesmo quando o transporte não respeita o cancelamento', async () => {
        const pendentes = [];
        const pesquisa = new PesquisaMencoes((termo, sinal) => new Promise(resolve => {
            pendentes.push({ termo, sinal, resolve });
        }));
        const primeira = pesquisa.obter('Á');
        const segunda = pesquisa.obter('Ál');
        expect(pendentes[0].sinal.aborted).toBe(true);
        pendentes[1].resolve([utilizador]);
        expect(await segunda).toEqual([utilizador]);
        pendentes[0].resolve([]);
        expect(await primeira).toBeNull();
    });

    it('ignora erros de pesquisas canceladas e propaga erros atuais', async () => {
        const pendentes = [];
        const pesquisa = new PesquisaMencoes(() => new Promise((_resolve, reject) => pendentes.push(reject)));
        const primeira = pesquisa.obter('A');
        pesquisa.cancelar();
        pendentes[0](new Error('Pedido cancelado'));
        expect(await primeira).toBeNull();
        const segunda = pesquisa.obter('B');
        pendentes[1](new Error('Sem ligação'));
        await expect(segunda).rejects.toThrow('Sem ligação');
    });
});

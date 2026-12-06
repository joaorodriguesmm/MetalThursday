import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import axios
    from '../../../resources/js/modulos/ClienteHttp.js';

import GestorInteracoes
    from '../../../resources/js/modulos/GestorInteracoes.js';

describe('evento de atualização de audições', () => {
    let gestor;
    let cartao;
    let botaoGlobal;
    let botaoSeccao;
    let ouvinte;

    const criarResposta = (estadoPublicacao = 'ouvidas') => {
        const global = {
            tipo_audivel: 'metal-thursday',
            identificador_audivel: 1,
            marcado_como_ouvido: true,
            numero_audicoes: 1,
            conteudo_indicador_html: 'Utilizador',
        };

        const seccao = {
            ...global,
            tipo_audivel: 'seccao-metal-thursday',
            identificador_audivel: 2,
        };

        return {
            ...seccao,
            estado_audicao_publicacao: estadoPublicacao,
            audicoes_sincronizadas: [global, seccao],
        };
    };

    beforeEach(() => {
        document.body.innerHTML = `
            <div id="listagem-audicoes">
                <article class="cartao-metal-thursday">
                    <button
                        id="seccao"
                        data-tipo-interacao="alternar-audicao"
                        data-tipo-audivel="seccao-metal-thursday"
                        data-identificador-audivel="2"
                        data-estado-audicao="false"
                        data-endereco="/audicoes/seccao/2"
                        data-conta-progresso-audicao
                    ></button>
                    <button
                        id="global"
                        data-tipo-interacao="alternar-audicao"
                        data-tipo-audivel="metal-thursday"
                        data-identificador-audivel="1"
                        data-estado-audicao="false"
                        data-endereco="/audicoes/global/1"
                    ></button>
                </article>
            </div>
        `;

        cartao = document.querySelector('.cartao-metal-thursday');
        botaoGlobal = document.querySelector('#global');
        botaoSeccao = document.querySelector('#seccao');

        gestor = new GestorInteracoes('#listagem-audicoes');

        vi.spyOn(gestor, 'mostrarErroPedido')
            .mockResolvedValue(undefined);

        vi.spyOn(gestor, 'mostrarMensagemSucesso')
            .mockResolvedValue(undefined);

        ouvinte = vi.fn();

        document.querySelector('#listagem-audicoes')
            .addEventListener(
                'metalthursday:audicao-atualizada',
                ouvinte,
            );
    });

    afterEach(() => {
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('comunica o estado confirmado após atualizar os botões', async () => {
        vi.spyOn(axios, 'post').mockResolvedValue({
            data: criarResposta(),
        });

        await gestor.tratarInteracao(
            botaoSeccao,
            'alternar-audicao',
        );

        expect(botaoGlobal.dataset.estadoAudicao).toBe('true');
        expect(botaoSeccao.dataset.estadoAudicao).toBe('true');

        expect(ouvinte).toHaveBeenCalledTimes(1);

        const evento = ouvinte.mock.calls[0][0];

        expect(evento.target).toBe(cartao);
        expect(evento.bubbles).toBe(true);
        expect(evento.detail).toEqual({
            estadoPublicacao: 'ouvidas',
        });
    });

    it('preserva a compatibilidade com respostas sem o novo estado', () => {
        const dados = criarResposta();

        delete dados.estado_audicao_publicacao;

        gestor.atualizarAudicao(botaoSeccao, dados);

        expect(botaoSeccao.dataset.estadoAudicao).toBe('true');
        expect(ouvinte).not.toHaveBeenCalled();
    });

    it('não comunica estados de publicação desconhecidos', () => {
        gestor.atualizarAudicao(
            botaoSeccao,
            criarResposta('desconhecido'),
        );

        expect(ouvinte).not.toHaveBeenCalled();
    });

    it('não comunica uma resposta sincronizada incompleta', () => {
        const dados = criarResposta();

        dados.audicoes_sincronizadas.shift();

        expect(() => gestor.atualizarAudicao(
            botaoSeccao,
            dados,
        )).toThrow();

        expect(ouvinte).not.toHaveBeenCalled();
        expect(botaoSeccao.dataset.estadoAudicao).toBe('false');
    });

    it('não comunica uma alteração perante falha HTTP', async () => {
        vi.spyOn(axios, 'post').mockRejectedValue(
            new Error('Falha simulada'),
        );

        await gestor.tratarInteracao(
            botaoSeccao,
            'alternar-audicao',
        );

        expect(ouvinte).not.toHaveBeenCalled();
        expect(botaoSeccao.dataset.estadoAudicao).toBe('false');
        expect(botaoSeccao.disabled).toBe(false);
        expect(botaoGlobal.disabled).toBe(false);
    });

    it('ignora respostas tardias de cartões removidos', async () => {
        let resolver;

        vi.spyOn(axios, 'post').mockReturnValue(
            new Promise((resolve) => {
                resolver = resolve;
            }),
        );

        const operacao = gestor.tratarInteracao(
            botaoSeccao,
            'alternar-audicao',
        );

        cartao.remove();

        resolver({
            data: criarResposta(),
        });

        await operacao;

        expect(ouvinte).not.toHaveBeenCalled();
        expect(botaoSeccao.dataset.estadoAudicao).toBe('false');
    });
});

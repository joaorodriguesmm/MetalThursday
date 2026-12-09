import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import axios from '../../../resources/js/modulos/ClienteHttp.js';
import GestorOuvirMaisTarde
    from '../../../resources/js/modulos/GestorOuvirMaisTarde.js';

vi.mock('../../../resources/js/modulos/ClienteHttp.js', () => ({
    default: {
        post: vi.fn(),
    },
}));

vi.mock('../../../resources/js/modulos/GestorAlertas.js', () => ({
    default: {
        mostrarSucesso: vi.fn().mockResolvedValue(undefined),
        mostrarErro: vi.fn().mockResolvedValue(undefined),
        mostrarAviso: vi.fn().mockResolvedValue(undefined),
    },
}));

describe('eventos de atualização dos guardados', () => {
    const nomeEvento = 'metalthursday:guardados-atualizados';

    let gestor;
    let botao;
    let receber;

    const estado = (guardado, identificador = 15) => ({
        tipo_conteudo: 'musica',
        identificador_conteudo: identificador,
        guardado_para_ouvir_mais_tarde: guardado,
    });

    const sincronizar = (estados, falha = false) => {
        document.dispatchEvent(new CustomEvent(
            'metalthursday:guardados-sincronizados',
            {
                detail: {estados, falha},
            },
        ));
    };

    beforeEach(() => {
        axios.post.mockReset();

        document.body.innerHTML = `
            <button
                type="button"
                data-botao-ouvir-mais-tarde
                data-tipo-origem="seccao-metal-thursday"
                data-identificador-origem="7"
                data-tipo-conteudo="musica"
                data-identificador-conteudo="15"
                data-estado-ouvir-mais-tarde="false"
                data-endereco-ouvir-mais-tarde="/ouvir-mais-tarde/seccao-metal-thursday/7"
                disabled
            ></button>
        `;

        receber = vi.fn();

        document.addEventListener(nomeEvento, receber);

        gestor = new GestorOuvirMaisTarde();
        botao = document.querySelector('button');
    });

    afterEach(() => {
        gestor.destruir();
        document.removeEventListener(nomeEvento, receber);
        document.body.replaceChildren();
    });

    it.each([true, false])(
        'comunica a alteração manual confirmada para %s',
        async (guardado) => {
            botao.dataset.estadoOuvirMaisTarde = String(!guardado);

            axios.post.mockResolvedValue({
                data: estado(guardado),
            });

            await gestor.alternar(botao);

            expect(receber).toHaveBeenCalledTimes(1);

            expect(receber.mock.calls[0][0].detail.estados)
                .toEqual([estado(guardado)]);

            expect(botao.dataset.estadoOuvirMaisTarde)
                .toBe(String(guardado));

            expect(botao.disabled).toBe(false);
        },
    );

    it('não comunica uma resposta manual inválida', async () => {
        axios.post.mockResolvedValue({
            data: estado(true, 99),
        });

        await gestor.alternar(botao);

        expect(receber).not.toHaveBeenCalled();

        expect(botao.dataset.estadoOuvirMaisTarde)
            .toBe('desconhecido');
    });

    it('não comunica uma falha de comunicação', async () => {
        axios.post.mockRejectedValue(new Error('Falha'));

        await gestor.alternar(botao);

        expect(receber).not.toHaveBeenCalled();
    });

    it('comunica uma alteração mesmo sem a ocorrência original', async () => {
        let resolver;

        axios.post.mockImplementation(() => new Promise((resolve) => {
            resolver = resolve;
        }));

        const tarefa = gestor.alternar(botao);

        botao.remove();

        resolver({
            data: estado(true),
        });

        await tarefa;

        expect(receber).toHaveBeenCalledTimes(1);

        expect(receber.mock.calls[0][0].detail.estados)
            .toEqual([estado(true)]);
    });

    it('comunica todas as remoções automáticas confirmadas', () => {
        botao.dataset.estadoOuvirMaisTarde = 'true';

        sincronizar([
            estado(false),
            estado(false, 99),
        ]);

        expect(receber).toHaveBeenCalledTimes(1);

        expect(receber.mock.calls[0][0].detail.estados)
            .toEqual([
                estado(false),
                estado(false, 99),
            ]);

        expect(botao.dataset.estadoOuvirMaisTarde)
            .toBe('false');
    });

    it('ignora sincronizações vazias, inválidas ou falhadas', () => {
        sincronizar([]);
        sincronizar(null);
        sincronizar([estado(true)]);
        sincronizar([estado(false), estado(false)]);
        sincronizar([estado(false)], true);

        expect(receber).not.toHaveBeenCalled();
    });

    it('não comunica alterações após a destruição do gestor', async () => {
        let resolver;

        axios.post.mockImplementation(() => new Promise((resolve) => {
            resolver = resolve;
        }));

        const tarefa = gestor.alternar(botao);

        gestor.destruir();

        resolver({
            data: estado(true),
        });

        await tarefa;

        expect(receber).not.toHaveBeenCalled();
    });
});

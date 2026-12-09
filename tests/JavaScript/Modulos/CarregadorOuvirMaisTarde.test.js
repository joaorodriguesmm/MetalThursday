import {
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import { iniciarModulosGlobais }
    from '../../../resources/js/modulos/CarregadorModulosGlobais.js';

function criarCarregadores() {
    const GestorInteracoes = vi.fn();
    const GestorOuvirMaisTarde = vi.fn();
    const LimpadorFormulariosModais = vi.fn();

    return {
        GestorInteracoes,
        GestorOuvirMaisTarde,
        LimpadorFormulariosModais,

        carregadores: {
            interacoes: vi.fn(async () => ({
                default: GestorInteracoes,
            })),

            guardados: vi.fn(async () => ({
                default: GestorOuvirMaisTarde,
            })),

            modais: vi.fn(async () => ({
                default: LimpadorFormulariosModais,
            })),
        },
    };
}

describe('CarregadorOuvirMaisTarde', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
    });

    it('nao carrega guardados sem botoes relevantes', async () => {
        document.body.innerHTML = `
            <button data-tipo-interacao="eliminar"></button>
        `;

        const {
            carregadores,
            GestorInteracoes,
            GestorOuvirMaisTarde,
        } = criarCarregadores();

        await iniciarModulosGlobais(carregadores);

        expect(carregadores.guardados).not.toHaveBeenCalled();
        expect(GestorOuvirMaisTarde).not.toHaveBeenCalled();
        expect(GestorInteracoes).toHaveBeenCalledOnce();
    });

    it('carrega guardados sem exigir outras interacoes', async () => {
        document.body.innerHTML = `
            <button data-botao-ouvir-mais-tarde disabled></button>
        `;

        const {
            carregadores,
            GestorOuvirMaisTarde,
        } = criarCarregadores();

        await iniciarModulosGlobais(carregadores);

        expect(carregadores.guardados).toHaveBeenCalledOnce();
        expect(GestorOuvirMaisTarde).toHaveBeenCalledOnce();
        expect(carregadores.interacoes).not.toHaveBeenCalled();
        expect(carregadores.modais).not.toHaveBeenCalled();
    });

    it('inicializa guardados antes das interacoes', async () => {
        document.body.innerHTML = `
            <button data-botao-ouvir-mais-tarde disabled></button>
            <button data-tipo-interacao="audicao"></button>
        `;

        const {
            carregadores,
            GestorInteracoes,
            GestorOuvirMaisTarde,
        } = criarCarregadores();

        let resolver;

        carregadores.guardados.mockReturnValue(
            new Promise((resolve) => {
                resolver = resolve;
            }),
        );

        carregadores.interacoes.mockImplementation(async () => {
            expect(GestorOuvirMaisTarde).toHaveBeenCalledOnce();

            return {
                default: GestorInteracoes,
            };
        });

        const tarefa = iniciarModulosGlobais(carregadores);

        await Promise.resolve();

        expect(carregadores.guardados).toHaveBeenCalledOnce();
        expect(carregadores.interacoes).not.toHaveBeenCalled();

        resolver({
            default: GestorOuvirMaisTarde,
        });

        await tarefa;

        expect(GestorOuvirMaisTarde).toHaveBeenCalledOnce();
        expect(GestorInteracoes).toHaveBeenCalledOnce();
    });

    it('nao duplica gestores em chamadas concorrentes ou repetidas', async () => {
        document.body.innerHTML = `
            <button data-botao-ouvir-mais-tarde disabled></button>
            <button data-botao-ouvir-mais-tarde disabled></button>
            <button data-tipo-interacao="audicao"></button>
        `;

        const {
            carregadores,
            GestorOuvirMaisTarde,
            GestorInteracoes,
        } = criarCarregadores();

        await Promise.all([
            iniciarModulosGlobais(carregadores),
            iniciarModulosGlobais(carregadores),
        ]);

        await iniciarModulosGlobais(carregadores);

        expect(carregadores.guardados).toHaveBeenCalledOnce();
        expect(carregadores.interacoes).toHaveBeenCalledOnce();
        expect(GestorOuvirMaisTarde).toHaveBeenCalledOnce();
        expect(GestorInteracoes).toHaveBeenCalledOnce();
    });

    it('impede interacoes sem sincronizacao e permite repetir apos falha', async () => {
        document.body.innerHTML = `
            <button data-botao-ouvir-mais-tarde disabled></button>
            <button data-tipo-interacao="audicao"></button>
        `;

        const {
            carregadores,
            GestorOuvirMaisTarde,
            GestorInteracoes,
        } = criarCarregadores();

        carregadores.guardados.mockRejectedValueOnce(
            new Error('Falha simulada nos guardados'),
        );

        await expect(
            iniciarModulosGlobais(carregadores),
        ).rejects.toThrow('Falha simulada nos guardados');

        expect(GestorOuvirMaisTarde).not.toHaveBeenCalled();
        expect(carregadores.interacoes).not.toHaveBeenCalled();

        await iniciarModulosGlobais(carregadores);

        expect(carregadores.guardados).toHaveBeenCalledTimes(2);
        expect(GestorOuvirMaisTarde).toHaveBeenCalledOnce();
        expect(GestorInteracoes).toHaveBeenCalledOnce();
    });

    it('nao reinicializa guardados quando as interacoes falham', async () => {
        document.body.innerHTML = `
            <button data-botao-ouvir-mais-tarde disabled></button>
            <button data-tipo-interacao="audicao"></button>
        `;

        const {
            carregadores,
            GestorOuvirMaisTarde,
            GestorInteracoes,
        } = criarCarregadores();

        carregadores.interacoes.mockRejectedValueOnce(
            new Error('Falha simulada nas interacoes'),
        );

        await expect(
            iniciarModulosGlobais(carregadores),
        ).rejects.toThrow('Falha simulada nas interacoes');

        await iniciarModulosGlobais(carregadores);

        expect(carregadores.guardados).toHaveBeenCalledOnce();
        expect(GestorOuvirMaisTarde).toHaveBeenCalledOnce();
        expect(carregadores.interacoes).toHaveBeenCalledTimes(2);
        expect(GestorInteracoes).toHaveBeenCalledOnce();
    });
});

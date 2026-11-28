import { afterEach, describe, expect, it, vi } from 'vitest';
import axios from '../../../resources/js/modulos/ClienteHttp';
import TratadorFormularioAjax from '../../../resources/js/modulos/TratadorFormularioAjax';
import { obterEditorMencoes, obterDadosFormularioComMencoes, reporEditorMencoes } from '../../../resources/js/modulos/IntegracaoMencoesComentarios.js';

vi.mock('../../../resources/js/modulos/ClienteHttp', () => ({ default: { get: vi.fn() } }));

const mencao = { utilizador_id: 4, inicio: 0, comprimento: 5 };

function criarFormulario(ativado = true) {
    const formulario = document.createElement('form');
    formulario.id = 'formulario-mencoes';
    formulario.setAttribute('data-idempotencia-submissao', '');
    formulario.innerHTML = '<textarea name="conteudo">@Nome</textarea>';
    document.body.append(formulario);
    const campo = formulario.elements.namedItem('conteudo');
    if (ativado) {
        campo.dataset.enderecoMencoes = '/utilizadores/mencoes';
        campo.dataset.mencoesOriginais = JSON.stringify([mencao]);
    }
    return { formulario, campo };
}

afterEach(() => {
    document.body.replaceChildren();
    vi.clearAllMocks();
    vi.useRealTimers();
});

describe('Integração de menções nos comentários', () => {
    it('mantém a compatibilidade dos formulários não ativados', () => {
        const { formulario, campo } = criarFormulario(false);
        expect(obterEditorMencoes(campo)).toBeNull();
        expect(obterDadosFormularioComMencoes(formulario).has('mencoes')).toBe(false);
    });

    it('reutiliza o editor e inclui a lista explícita no FormData', () => {
        const { formulario, campo } = criarFormulario();
        const editor = obterEditorMencoes(campo);
        expect(obterEditorMencoes(campo)).toBe(editor);
        expect(JSON.parse(obterDadosFormularioComMencoes(formulario).get('mencoes'))).toEqual([mencao]);
        editor.repor('@Nome', []);
        expect(obterDadosFormularioComMencoes(formulario).get('mencoes')).toBe('[]');
    });

    it('usa uma nova chave quando muda o destinatário sem mudar o texto', () => {
        const { formulario, campo } = criarFormulario();
        const editor = obterEditorMencoes(campo);
        const tratador = new TratadorFormularioAjax(formulario.id, '/comentarios');
        const primeira = tratador.prepararDadosSubmissao().get('chave_submissao');
        expect(tratador.prepararDadosSubmissao().get('chave_submissao')).toBe(primeira);
        const estado = tratador.obterEstadoCamposFormulario();
        editor.repor('@Nome', [{ ...mencao, utilizador_id: 7 }]);
        expect(tratador.camposFormularioMantidos(estado)).toBe(false);
        expect(tratador.prepararDadosSubmissao().get('chave_submissao')).not.toBe(primeira);
    });

    it('repõe as associações originais após cancelar ou repor o formulário', async () => {
        const { formulario, campo } = criarFormulario();
        const editor = obterEditorMencoes(campo);
        editor.repor('Outro texto', []);
        formulario.reset();
        await Promise.resolve();
        expect(editor.obterDadosSubmissao().mencoes).toEqual([mencao]);
        reporEditorMencoes(campo, '@Nome', [{ ...mencao, utilizador_id: 8 }]);
        expect(editor.obterDadosSubmissao().mencoes[0].utilizador_id).toBe(8);
        expect(JSON.parse(campo.dataset.mencoesOriginais)[0].utilizador_id).toBe(8);
    });

    it('consulta o endereço autorizado e insere sugestões reais', async () => {
        vi.useFakeTimers();
        axios.get.mockResolvedValue({ data: { utilizadores: [{ id: 4, nome: 'Nome' }] } });
        const { campo } = criarFormulario();
        const editor = obterEditorMencoes(campo);
        editor.repor('@No', []);
        campo.focus();
        campo.setSelectionRange(3, 3);
        campo.dispatchEvent(new Event('input', { bubbles: true }));
        await vi.advanceTimersByTimeAsync(250);
        expect(axios.get).toHaveBeenCalledWith(expect.stringContaining('/utilizadores/mencoes'), {
            params: { pesquisa: 'No' }, signal: expect.any(AbortSignal),
        });
        campo.dispatchEvent(new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }));
        expect(editor.obterDadosSubmissao().mencoes).toEqual([mencao]);
    });
});

import { beforeEach, describe, expect, it, vi } from 'vitest';
import inicializarValidacaoFormulariosChat
    from '../../../resources/js/modulos/ValidacaoFormulariosChat.js';

describe('ValidacaoFormulariosChat', () => {
    let campos;
    let acoes;

    function submeter(formulario) {
        formulario.dispatchEvent(new Event('submit', {
            bubbles: true,
            cancelable: true,
        }));
    }

    function alterar(campo, valor) {
        campo.value = valor;
        campo.dispatchEvent(new Event('input', { bubbles: true }));
        campo.dispatchEvent(new Event('change', { bubbles: true }));
    }

    beforeEach(() => {
        document.body.innerHTML = `
            <form id="formulario-pesquisa">
                <input id="termo" name="pesquisa" aria-describedby="erro-termo">
                <div id="erro-termo" class="invalid-feedback"></div>
            </form>
            <form id="formulario-mensagem">
                <textarea id="texto" name="conteudo" aria-describedby="erro-texto"></textarea>
                <div id="erro-texto" class="invalid-feedback"></div>
            </form>
            <form id="formulario-denuncia">
                <select id="motivo-denuncia" name="motivo" aria-describedby="erro-motivo">
                    <option value="">Selecionar</option>
                    <option value="spam">Spam</option>
                    <option value="outro">Outro</option>
                </select>
                <div id="erro-motivo" class="invalid-feedback"></div>
                <span id="detalhes-obrigatorios" hidden>*</span>
                <textarea id="detalhes-denuncia" name="detalhes" aria-describedby="erro-detalhes"></textarea>
                <div id="erro-detalhes" class="invalid-feedback"></div>
            </form>`;

        campos = Object.fromEntries(
            Array.from(document.querySelectorAll('[id]'), (campo) => [campo.id, campo]),
        );
        acoes = {
            pesquisar: vi.fn(),
            enviar: vi.fn(),
            denunciar: vi.fn(),
        };

        inicializarValidacaoFormulariosChat(campos, acoes);
    });

    it('permite a pesquisa vazia e impede pesquisas acima do limite', () => {
        submeter(campos['formulario-pesquisa']);
        expect(acoes.pesquisar).toHaveBeenCalledTimes(1);

        alterar(campos.termo, 'a'.repeat(101));
        submeter(campos['formulario-pesquisa']);
        expect(acoes.pesquisar).toHaveBeenCalledTimes(1);
        expect(campos.termo.getAttribute('aria-invalid')).toBe('true');
        expect(campos['erro-termo'].textContent).not.toBe('');

        alterar(campos.termo, 'a'.repeat(100));
        expect(campos.termo.classList.contains('is-invalid')).toBe(false);
        submeter(campos['formulario-pesquisa']);
        expect(acoes.pesquisar).toHaveBeenCalledTimes(2);
    });

    it('impede o envio de mensagens vazias ou demasiado longas', () => {
        alterar(campos.texto, '   ');
        submeter(campos['formulario-mensagem']);
        expect(acoes.enviar).not.toHaveBeenCalled();
        expect(campos.texto.getAttribute('aria-invalid')).toBe('true');

        alterar(campos.texto, 'a'.repeat(2001));
        submeter(campos['formulario-mensagem']);
        expect(acoes.enviar).not.toHaveBeenCalled();
        expect(campos['erro-texto'].textContent).toContain('2000');

        alterar(campos.texto, 'a'.repeat(2000));
        expect(campos.texto.classList.contains('is-invalid')).toBe(false);
        submeter(campos['formulario-mensagem']);
        expect(acoes.enviar).toHaveBeenCalledTimes(1);
    });

    it('exige o motivo e os detalhes apenas quando o motivo é Outro', () => {
        submeter(campos['formulario-denuncia']);
        expect(acoes.denunciar).not.toHaveBeenCalled();
        expect(campos['motivo-denuncia'].getAttribute('aria-invalid')).toBe('true');

        alterar(campos['motivo-denuncia'], 'outro');
        expect(campos['detalhes-denuncia'].required).toBe(true);
        expect(campos['detalhes-obrigatorios'].hidden).toBe(false);
        submeter(campos['formulario-denuncia']);
        expect(acoes.denunciar).not.toHaveBeenCalled();
        expect(campos['detalhes-denuncia'].getAttribute('aria-invalid')).toBe('true');

        alterar(campos['detalhes-denuncia'], 'a'.repeat(1001));
        submeter(campos['formulario-denuncia']);
        expect(acoes.denunciar).not.toHaveBeenCalled();

        alterar(campos['detalhes-denuncia'], 'a'.repeat(1000));
        expect(campos['detalhes-denuncia'].classList.contains('is-invalid')).toBe(false);
        submeter(campos['formulario-denuncia']);
        expect(acoes.denunciar).toHaveBeenCalledTimes(1);

        alterar(campos['motivo-denuncia'], 'spam');
        alterar(campos['detalhes-denuncia'], '');
        expect(campos['detalhes-denuncia'].required).toBe(false);
        submeter(campos['formulario-denuncia']);
        expect(acoes.denunciar).toHaveBeenCalledTimes(2);
    });

    it('repõe a obrigatoriedade dos detalhes ao fechar a denúncia', () => {
        alterar(campos['motivo-denuncia'], 'outro');
        submeter(campos['formulario-denuncia']);
        campos['formulario-denuncia'].reset();

        expect(campos['detalhes-denuncia'].required).toBe(false);
        expect(campos['detalhes-obrigatorios'].hidden).toBe(true);
        expect(campos['detalhes-denuncia'].classList.contains('is-invalid')).toBe(false);
    });
});

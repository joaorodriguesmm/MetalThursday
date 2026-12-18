import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import axios from '../../../resources/js/modulos/ClienteHttp.js';
import GestorInteracoes from '../../../resources/js/modulos/GestorInteracoes.js';
import * as ApresentadorMencoes from '../../../resources/js/modulos/ApresentadorMencoes.js';

const ligacao = (prefixo, rotulo, url = rotulo) => ({
    inicio: Array.from(prefixo).length,
    comprimento: Array.from(rotulo).length,
    url,
});

describe('IntegracaoLigacoesComentarios', () => {
    let gestor;
    let comentario;
    let formulario;
    let campo;
    let apresentacao;
    let pedido;

    beforeEach(() => {
        document.body.innerHTML = `
            <main id="interacoes">
                <article
                    id="comentario-42"
                    class="comentario"
                    data-identificador-comentario="42"
                >
                    <div data-conteudo-comentario>
                        <p>Texto inicial.</p>
                    </div>

                    <span data-indicador-comentario-editado hidden>
                        Editado
                    </span>

                    <div
                        id="contentor-edicao-comentario-42"
                        class="contentor-edicao-comentario"
                    >
                        <form
                            data-formulario-edicao-comentario
                            data-endereco="/comentarios/42"
                            data-identificador-comentario="42"
                        >
                            <textarea data-campo-conteudo-comentario>Texto inicial.</textarea>

                            <div class="invalid-feedback"></div>

                            <button type="submit">Guardar</button>
                        </form>
                    </div>
                </article>
            </main>
        `;

        gestor = new GestorInteracoes('#interacoes');
        comentario = document.getElementById('comentario-42');
        formulario = comentario.querySelector('form');
        campo = formulario.querySelector('textarea');
        apresentacao = comentario.querySelector('[data-conteudo-comentario] p');

        pedido = vi.spyOn(axios, 'patch');

        vi.spyOn(gestor, 'mostrarMensagemSucesso')
            .mockResolvedValue(undefined);

        vi.spyOn(gestor, 'mostrarErroPedido')
            .mockResolvedValue(undefined);
    });

    afterEach(() => {
        vi.restoreAllMocks();
        document.body.replaceChildren();
    });

    async function editar(texto, dados = {}) {
        campo.value = texto;

        pedido.mockResolvedValueOnce({
            data: {
                mensagem: 'Comentário atualizado com sucesso.',
                comentario: {
                    conteudo: texto,
                    editado_em: '2026-12-16T12:00:00Z',
                    mencoes: [],
                    perfis_mencionados: {},
                    ...dados,
                },
            },
        });

        await gestor.submeterEdicaoComentario(formulario);
    }

    it('apresenta imediatamente ligacoes confirmadas pelo servidor', async () => {
        const prefixo = '🤘 Ouve ';
        const url = 'https://example.com/album';
        const texto = `${prefixo}${url}.`;

        await editar(texto, {
            ligacoes: [ligacao(prefixo, url)],
        });

        expect(pedido).toHaveBeenCalledTimes(1);

        const ancora = apresentacao.querySelector('a.ligacao-comentario');

        expect(ancora?.getAttribute('href')).toBe(url);
        expect(ancora.getAttribute('target')).toBe('_blank');
        expect(ancora.getAttribute('rel')).toBe('noopener noreferrer ugc');
        expect(apresentacao.textContent).toBe(texto);
        expect(campo.value).toBe(texto);
        expect(campo.dataset.valorOriginal).toBe(texto);

        expect(comentario.querySelector('[data-indicador-comentario-editado]').hidden)
            .toBe(false);

        expect(gestor.mostrarErroPedido).not.toHaveBeenCalled();
    });

    it('substitui e remove ligacoes em edicoes sucessivas', async () => {
        apresentacao.innerHTML =
            '<a class="ligacao-comentario" href="https://example.com/antigo">https://example.com/antigo</a>';

        const url = 'https://example.org/novo';

        await editar(url, {
            ligacoes: [ligacao('', url)],
        });

        expect(apresentacao.querySelectorAll('a')).toHaveLength(1);
        expect(apresentacao.querySelector('a').getAttribute('href')).toBe(url);
        expect(apresentacao.textContent).toBe(url);

        await editar('Sem ligações.', {
            ligacoes: [],
        });

        expect(apresentacao.querySelector('a')).toBeNull();
        expect(apresentacao.textContent).toBe('Sem ligações.');
        expect(campo.dataset.valorOriginal).toBe('Sem ligações.');
        expect(pedido).toHaveBeenCalledTimes(2);
        expect(gestor.mostrarErroPedido).not.toHaveBeenCalled();
    });

    it('preserva mencoes validas perante metadados de ligacoes invalidos', async () => {
        const prefixo = '@Álvaro ';
        const url = 'https://example.com/album';
        const texto = prefixo + url;

        await editar(texto, {
            mencoes: [
                {
                    utilizador_id: 7,
                    inicio: 0,
                    comprimento: 7,
                },
            ],
            perfis_mencionados: {
                7: '/utilizadores/7/perfil',
            },
            ligacoes: [
                ligacao(prefixo, url, 'javascript:alert(1)'),
            ],
        });

        expect(apresentacao.querySelectorAll('a')).toHaveLength(1);
        expect(apresentacao.querySelector('a').getAttribute('href'))
            .toBe('/utilizadores/7/perfil');
        expect(apresentacao.querySelector('.ligacao-comentario')).toBeNull();
        expect(apresentacao.textContent).toBe(texto);
        expect(gestor.mostrarErroPedido).not.toHaveBeenCalled();
    });

    it('mantem compatibilidade com respostas sem metadados de ligacoes', async () => {
        const texto = 'https://example.com/album';

        await editar(texto);

        expect(apresentacao.querySelector('a')).toBeNull();
        expect(apresentacao.textContent).toBe(texto);
        expect(campo.dataset.valorOriginal).toBe(texto);
        expect(gestor.mostrarErroPedido).not.toHaveBeenCalled();
    });

    it('valida dominios Punycode na edicao real de comentarios', async () => {
        for (const [url, valido] of [
            ['https://xn--msica-7ua.example/', true],
            ['https://xn--a.example/', false],
        ]) {
            await editar(url, {
                ligacoes: [ligacao('', url)],
            });

            expect(Boolean(apresentacao.querySelector('a')), url)
                .toBe(valido);

            expect(apresentacao.textContent).toBe(url);
            expect(campo.dataset.valorOriginal).toBe(url);
        }

        expect(pedido).toHaveBeenCalledTimes(2);
        expect(gestor.mostrarErroPedido).not.toHaveBeenCalled();
    });

    it('conclui a edicao mesmo quando a importacao IDNA falha', async () => {
        const preparar = ApresentadorMencoes.prepararValidadorIdna;

        const carregar = vi.fn().mockRejectedValue(
            new Error('Falha de carregamento.'),
        );

        vi.spyOn(ApresentadorMencoes, 'prepararValidadorIdna')
            .mockImplementation((ligacoes) => preparar(ligacoes, carregar));

        const prefixo = '@Nome ';
        const url = 'https://xn--msica-7ua.example/';
        const texto = prefixo + url;

        await editar(texto, {
            mencoes: [{
                utilizador_id: 7,
                inicio: 0,
                comprimento: 5,
            }],
            perfis_mencionados: {
                7: '/utilizadores/7/perfil',
            },
            ligacoes: [ligacao(prefixo, url)],
        });

        expect(carregar).toHaveBeenCalledTimes(1);
        expect(apresentacao.querySelectorAll('a')).toHaveLength(1);
        expect(apresentacao.querySelector('.mencao-utilizador'))
            .not.toBeNull();

        expect(apresentacao.querySelector('.ligacao-comentario'))
            .toBeNull();

        expect(apresentacao.textContent).toBe(texto);
        expect(campo.dataset.valorOriginal).toBe(texto);
        expect(formulario.getAttribute('aria-busy')).toBeNull();
        expect(campo.readOnly).toBe(false);

        expect(gestor.mostrarMensagemSucesso).toHaveBeenCalledTimes(1);
        expect(gestor.mostrarErroPedido).not.toHaveBeenCalled();
    });

    it('impede submissoes duplicadas durante a preparacao IDNA', async () => {
        const url = 'https://xn--msica-7ua.example/';
        const ligacoes = [ligacao('', url)];

        const validador = await ApresentadorMencoes
            .prepararValidadorIdna(ligacoes);

        expect(typeof validador).toBe('function');

        let resolver;

        const preparacao = new Promise((resolve) => {
            resolver = resolve;
        });

        const preparar = vi.spyOn(
            ApresentadorMencoes,
            'prepararValidadorIdna',
        ).mockReturnValue(preparacao);

        const edicao = editar(url, { ligacoes });

        try {
            await vi.waitFor(() => {
                expect(preparar).toHaveBeenCalledTimes(1);
            }, { timeout: 2000 });

            expect(formulario.getAttribute('aria-busy')).toBe('true');
            expect(campo.readOnly).toBe(true);
            expect(apresentacao.textContent).toBe('Texto inicial.');

            await gestor.submeterEdicaoComentario(formulario);

            expect(pedido).toHaveBeenCalledTimes(1);
        } finally {
            resolver(validador);
            await edicao;
        }

        expect(apresentacao.querySelector('a')?.getAttribute('href'))
            .toBe(url);

        expect(campo.dataset.valorOriginal).toBe(url);
        expect(campo.readOnly).toBe(false);
        expect(formulario.getAttribute('aria-busy')).toBeNull();

        expect(gestor.elementosEmProcessamento.has(formulario))
            .toBe(false);

        expect(gestor.elementosEmProcessamento.has(comentario))
            .toBe(false);

        expect(gestor.mostrarErroPedido).not.toHaveBeenCalled();
    });

    it.each(['removido', 'deslocado'])(
        'ignora a preparacao tardia quando o formulario foi %s',
        async (estado) => {
            const url = 'https://xn--msica-7ua.example/';
            const ligacoes = [ligacao('', url)];

            const validador = await ApresentadorMencoes
                .prepararValidadorIdna(ligacoes);

            let resolver;

            const preparacao = new Promise((resolve) => {
                resolver = resolve;
            });

            const preparar = vi.spyOn(
                ApresentadorMencoes,
                'prepararValidadorIdna',
            ).mockReturnValue(preparacao);

            const edicao = editar(url, { ligacoes });

            const outro = document.createElement('article');
            outro.className = 'comentario';

            const outroConteudo = document.createElement('div');
            outroConteudo.setAttribute('data-conteudo-comentario', '');

            const outroTexto = document.createElement('p');
            outroTexto.textContent = 'Outro comentario.';
            outroConteudo.append(outroTexto);
            outro.append(outroConteudo);

            try {
                await vi.waitFor(() => {
                    expect(preparar).toHaveBeenCalledTimes(1);
                }, { timeout: 2000 });

                if (estado === 'removido') {
                    comentario.remove();
                } else {
                    document.querySelector('#interacoes').append(outro);
                    outro.append(formulario);

                    expect(formulario.isConnected).toBe(true);
                }
            } finally {
                resolver(validador);
                await edicao;
            }

            expect(apresentacao.textContent).toBe('Texto inicial.');
            expect(apresentacao.querySelector('a')).toBeNull();
            expect(outroTexto.textContent).toBe('Outro comentario.');
            expect(outroTexto.querySelector('a')).toBeNull();

            expect(gestor.mostrarMensagemSucesso).not.toHaveBeenCalled();
            expect(gestor.mostrarErroPedido).not.toHaveBeenCalled();

            expect(gestor.elementosEmProcessamento.has(formulario))
                .toBe(false);

            expect(gestor.elementosEmProcessamento.has(comentario))
                .toBe(false);

            expect(campo.readOnly).toBe(false);
        },
    );

    it('ignora ligacoes de uma resposta recebida apos remover o comentario', async () => {
        const url = 'https://example.com/album';
        let resolver;

        campo.value = url;

        pedido.mockReturnValueOnce(new Promise((resolve) => {
            resolver = resolve;
        }));

        const edicao = gestor.submeterEdicaoComentario(formulario);

        expect(pedido).toHaveBeenCalledTimes(1);

        comentario.remove();

        resolver({
            data: {
                mensagem: 'Comentário atualizado com sucesso.',
                comentario: {
                    conteudo: url,
                    editado_em: '2026-12-16T12:00:00Z',
                    mencoes: [],
                    perfis_mencionados: {},
                    ligacoes: [ligacao('', url)],
                },
            },
        });

        await edicao;

        expect(apresentacao.querySelector('a')).toBeNull();
        expect(apresentacao.textContent).toBe('Texto inicial.');
        expect(gestor.mostrarMensagemSucesso).not.toHaveBeenCalled();
        expect(gestor.mostrarErroPedido).not.toHaveBeenCalled();
        expect(gestor.elementosEmProcessamento.has(formulario)).toBe(false);
        expect(gestor.elementosEmProcessamento.has(comentario)).toBe(false);
    });
});

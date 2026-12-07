import {
    afterEach,
    beforeEach,
    describe,
    expect,
    it,
    vi,
} from 'vitest';

import axios from '../../../resources/js/modulos/ClienteHttp.js';
import GestorIdentidadeMusical
    from '../../../resources/js/modulos/GestorIdentidadeMusical.js';

function criarSeccao(indice, identificador = '') {
    return `
        <section class="item-seccao" data-indice-seccao="${indice}">
            <select class="seletor-tipo-seccao"
                name="seccoes[${indice}][tipo_seccao_id]">
                <option value="1"
                    data-identificador-tipo-seccao="musica"
                    data-exige-detalhes="true">Música</option>
                <option value="2"
                    data-identificador-tipo-seccao="lancamento"
                    data-exige-detalhes="true">Lançamento</option>
                <option value="3"
                    data-identificador-tipo-seccao="texto"
                    data-exige-detalhes="false">Texto</option>
            </select>

            <select name="seccoes[${indice}][artista_id]">
                <option value="10">Metallica</option>
                <option value="20">Moonspell</option>
            </select>

            <input name="seccoes[${indice}][titulo]"
                data-campo-titulo-seccao value="Orion">

            <div data-pesquisa-identidade-musical
                data-endereco-pesquisa-musica="/musicas/pesquisar">
                <input type="hidden"
                    name="seccoes[${indice}][musica_id]"
                    value="${identificador}"
                    data-campo-identidade-musical>

                <input type="hidden"
                    name="seccoes[${indice}][criar_musica_nova]"
                    value="0"
                    data-campo-criar-musica-nova>

                <button type="button" data-acao-criar-musica-nova>
                    Criar nova música
                </button>

                <button type="button" data-acao-pesquisar-musicas>
                    Pesquisar
                </button>

                <button type="button" data-acao-remover-selecao-musical>
                    Remover
                </button>

                <div data-estado-identidade-musical></div>
                <div data-resultados-identidade-musical></div>
            </div>
        </section>
    `;
}

function criarResultado(id = 77) {
    return {
        id,
        titulo: 'Orion',
        lancamentos: [
            {
                id: 8,
                titulo: 'Master of Puppets',
                ano: 1986,
            },
        ],
        aparicoes: [
            {
                metal_thursday_id: 3,
                data: '2026-08-20',
                ano: 1986,
            },
        ],
    };
}

function obterContexto() {
    const formulario = document.querySelector('form');
    const gestor = new GestorIdentidadeMusical(formulario);
    const seccao = formulario.querySelector('.item-seccao');

    return {
        formulario,
        gestor,
        seccao,
        estado: gestor.seccoes.get(seccao),
    };
}

function alterarCampo(campo, valor, evento = 'input') {
    campo.value = valor;
    campo.dispatchEvent(new Event(evento, { bubbles: true }));
}

function criarPedidoPendente() {
    let resolver;

    const promessa = new Promise((resolve) => {
        resolver = resolve;
    });

    return { promessa, resolver };
}

describe('GestorIdentidadeMusical', () => {
    beforeEach(() => {
        document.body.innerHTML = `
            <form data-metal-thursday-id="42">
                <div id="contentor-seccoes">
                    ${criarSeccao(0, '15')}
                </div>
            </form>
        `;
    });

    afterEach(() => {
        document.body.replaceChildren();
        vi.restoreAllMocks();
    });

    it('preserva a identidade inicial e impede inicializacao duplicada', () => {
        const { formulario, gestor, estado } = obterContexto();

        expect(new GestorIdentidadeMusical(formulario)).toBe(gestor);
        expect(gestor.seccoes.size).toBe(1);
        expect(estado.campo.value).toBe('15');
        expect(estado.area.hidden).toBe(false);
        expect(estado.remover.hidden).toBe(true);
    });

    it('pesquisa e seleciona uma musica com contexto de edicao', async () => {
        const { gestor, estado, formulario } = obterContexto();

        const pedido = vi.spyOn(axios, 'get').mockResolvedValue({
            data: {
                resultados: [criarResultado()],
            },
        });

        await gestor.pesquisar(estado);

        expect(pedido).toHaveBeenCalledTimes(1);

        expect(pedido).toHaveBeenCalledWith(
            expect.stringContaining('/musicas/pesquisar'),
            expect.objectContaining({
                params: {
                    artista_id: '10',
                    titulo: 'Orion',
                    metal_thursday_id: '42',
                },
            }),
        );

        expect(estado.resultados.textContent)
            .toContain('Master of Puppets (1986)');

        expect(estado.resultados.textContent)
            .toContain('20/08/2026');

        expect(estado.mensagem.textContent)
            .toBe('1 música encontrada. Seleciona a música pretendida.');

        expect(estado.resultados.textContent)
            .not.toContain('referência #');

        estado.resultados.querySelector('button').click();

        expect(estado.mensagem.textContent)
            .toBe('Música existente selecionada.');

        expect(estado.campo.value).toBe('77');
        expect(estado.resultados.children).toHaveLength(0);

        expect(
            new FormData(formulario).get('seccoes[0][musica_id]'),
        ).toBe('77');
    });

    it('invalida a selecao quando altera o titulo ou artista', () => {
        const { estado } = obterContexto();

        alterarCampo(estado.titulo, 'Outra música');
        expect(estado.campo.value).toBe('');

        estado.campo.value = '77';

        alterarCampo(estado.artista, '20', 'change');
        expect(estado.campo.value).toBe('');
    });

    it('desativa o identificador em tipos de seccao incompativeis', () => {
        const { estado, formulario } = obterContexto();

        alterarCampo(estado.tipo, '2', 'change');

        expect(estado.campo.value).toBe('');
        expect(estado.campo.disabled).toBe(true);
        expect(estado.area.hidden).toBe(true);

        expect(
            new FormData(formulario).has('seccoes[0][musica_id]'),
        ).toBe(false);

        alterarCampo(estado.tipo, '1', 'change');

        expect(estado.campo.disabled).toBe(false);
        expect(estado.area.hidden).toBe(false);
        expect(estado.campo.value).toBe('');
    });

    it('ignora respostas recebidas depois de alterar o titulo', async () => {
        const { gestor, estado } = obterContexto();
        const pendente = criarPedidoPendente();

        vi.spyOn(axios, 'get').mockReturnValue(pendente.promessa);

        const pesquisa = gestor.pesquisar(estado);
        const sinal = estado.pedido.signal;

        alterarCampo(estado.titulo, 'Outra música');

        expect(sinal.aborted).toBe(true);

        pendente.resolver({
            data: {
                resultados: [criarResultado()],
            },
        });

        await pesquisa;

        expect(estado.resultados.children).toHaveLength(0);
        expect(estado.campo.value).toBe('');
        expect(estado.pesquisar.disabled).toBe(false);
        expect(estado.area.hasAttribute('aria-busy')).toBe(false);
    });

    it('nao deixa uma resposta antiga substituir uma pesquisa recente', async () => {
        const { gestor, estado } = obterContexto();

        const primeira = criarPedidoPendente();
        const segunda = criarPedidoPendente();

        vi.spyOn(axios, 'get')
            .mockReturnValueOnce(primeira.promessa)
            .mockReturnValueOnce(segunda.promessa);

        const pesquisaAntiga = gestor.pesquisar(estado);
        const pesquisaRecente = gestor.pesquisar(estado);

        segunda.resolver({
            data: { resultados: [criarResultado(88)] },
        });

        await pesquisaRecente;

        primeira.resolver({
            data: { resultados: [criarResultado(77)] },
        });

        await pesquisaAntiga;

        expect(estado.resultados.children).toHaveLength(1);

        estado.resultados.querySelector('button').click();

        expect(estado.campo.value).toBe('88');
        expect(estado.resultados.children).toHaveLength(0);
    });

    it('distingue identidades ambiguas e apresenta a mensagem no plural', async () => {
        const { gestor, estado } = obterContexto();

        vi.spyOn(axios, 'get').mockResolvedValue({
            data: {
                resultados: [
                    criarResultado(77),
                    criarResultado(88),
                ],
            },
        });

        await gestor.pesquisar(estado);

        expect(estado.mensagem.textContent)
            .toBe('2 músicas encontradas. Seleciona a versão pretendida.');

        expect(estado.resultados.children).toHaveLength(2);

        expect(estado.resultados.textContent)
            .toContain('referência #77');

        expect(estado.resultados.textContent)
            .toContain('referência #88');

        estado.resultados.querySelectorAll('button')[1].click();

        expect(estado.campo.value).toBe('88');

        expect(estado.mensagem.textContent)
            .toBe('Música existente selecionada.');

        expect(estado.resultados.children).toHaveLength(0);
    });

    it('apresenta uma mensagem adequada quando nao existem resultados', async () => {
        const { gestor, estado } = obterContexto();

        vi.spyOn(axios, 'get').mockResolvedValue({
            data: { resultados: [] },
        });

        await gestor.pesquisar(estado);

        expect(estado.mensagem.textContent)
            .toBe('Não foram encontradas músicas correspondentes.');

        expect(estado.resultados.children).toHaveLength(0);
        expect(estado.criar.disabled).toBe(false);
    });

    it('cancela pesquisas quando a seccao e removida', async () => {
        const { gestor, estado, seccao } = obterContexto();
        const pendente = criarPedidoPendente();

        vi.spyOn(axios, 'get').mockReturnValue(pendente.promessa);

        const pesquisa = gestor.pesquisar(estado);
        const sinal = estado.pedido.signal;

        seccao.remove();

        await Promise.resolve();

        expect(sinal.aborted).toBe(true);
        expect(gestor.seccoes.has(seccao)).toBe(false);

        pendente.resolver({
            data: { resultados: [criarResultado()] },
        });

        await pesquisa;

        expect(estado.resultados.children).toHaveLength(0);
    });

    it('preserva a identidade quando reordena seccoes', async () => {
        const { formulario, gestor, seccao, estado } = obterContexto();
        const contentor = formulario.querySelector('#contentor-seccoes');

        contentor.insertAdjacentHTML('beforeend', criarSeccao(1, '28'));
        gestor.inicializar(contentor);

        const outra = contentor.lastElementChild;

        contentor.append(seccao);

        await Promise.resolve();

        expect(gestor.seccoes.size).toBe(2);
        expect(gestor.seccoes.get(seccao)).toBe(estado);
        expect(estado.campo.value).toBe('15');

        expect(
            gestor.seccoes.get(outra).campo.value,
        ).toBe('28');
    });

    it('repõe a identidade original no reset do formulario', async () => {
        const { formulario, estado } = obterContexto();

        alterarCampo(estado.titulo, 'Outra música');

        expect(estado.campo.value).toBe('');

        formulario.reset();

        await Promise.resolve();

        expect(estado.titulo.value).toBe('Orion');
        expect(estado.campo.value).toBe('15');
        expect(estado.remover.hidden).toBe(true);
    });

    it('preserva a selecao perante uma falha de pesquisa', async () => {
        const { gestor, estado } = obterContexto();

        vi.spyOn(axios, 'get').mockRejectedValue(
            new Error('Falha de comunicação'),
        );

        await gestor.pesquisar(estado);

        expect(estado.campo.value).toBe('15');
        expect(estado.resultados.children).toHaveLength(0);

        expect(estado.mensagem.textContent)
            .toContain('Não foi possível pesquisar');

        expect(estado.pesquisar.disabled).toBe(false);
        expect(estado.area.hasAttribute('aria-busy')).toBe(false);
    });

    it('permite criar nova identidade e cancelar recuperando a selecao', () => {
        const { estado, formulario } = obterContexto();

        estado.criar.click();

        expect(estado.campo.value).toBe('');
        expect(estado.criacao.value).toBe('1');
        expect(estado.criar.hidden).toBe(true);
        expect(estado.remover.hidden).toBe(false);

        const dados = new FormData(formulario);

        expect(dados.get('seccoes[0][musica_id]')).toBe('');
        expect(dados.get('seccoes[0][criar_musica_nova]')).toBe('1');

        estado.remover.click();

        expect(estado.campo.value).toBe('15');
        expect(estado.criacao.value).toBe('0');
        expect(estado.remover.hidden).toBe(true);
    });

    it('selecionar musica existente cancela intencao de criacao', async () => {
        const { gestor, estado } = obterContexto();

        estado.criar.click();

        vi.spyOn(axios, 'get').mockResolvedValue({
            data: { resultados: [criarResultado(77)] },
        });

        await gestor.pesquisar(estado);

        estado.resultados.querySelector('button').click();

        expect(estado.campo.value).toBe('77');
        expect(estado.criacao.value).toBe('0');
        expect(estado.remover.hidden).toBe(true);
    });

    it('invalida criacao explicita quando altera dados musicais', () => {
        const { estado, formulario } = obterContexto();

        estado.criar.click();

        alterarCampo(estado.titulo, 'Outra música');

        expect(estado.criacao.value).toBe('0');
        expect(estado.campo.value).toBe('');

        estado.criar.click();

        alterarCampo(estado.tipo, '2', 'change');

        expect(estado.criacao.value).toBe('0');
        expect(estado.criacao.disabled).toBe(true);
        expect(
            new FormData(formulario).has('seccoes[0][criar_musica_nova]'),
        ).toBe(false);
    });

    it('recupera a intencao inicial de criacao no reset', async () => {
        const formulario = document.querySelector('form');

        formulario.querySelector('[data-campo-identidade-musical]').value = '';
        formulario.querySelector('[data-campo-criar-musica-nova]').value = '1';

        const { estado } = obterContexto();

        expect(estado.criacao.value).toBe('1');
        expect(estado.remover.hidden).toBe(false);

        estado.remover.click();

        expect(estado.criacao.value).toBe('0');

        formulario.reset();

        await Promise.resolve();

        expect(estado.criacao.value).toBe('1');
        expect(estado.campo.value).toBe('');
        expect(estado.remover.hidden).toBe(false);
    });

    it('apresenta resultados como texto e nao como HTML', async () => {
        const { gestor, estado } = obterContexto();

        const resultado = criarResultado();
        resultado.titulo = '<img src=x onerror=alert(1)>';

        vi.spyOn(axios, 'get').mockResolvedValue({
            data: { resultados: [resultado] },
        });

        await gestor.pesquisar(estado);

        expect(estado.resultados.querySelector('img')).toBeNull();

        expect(estado.resultados.textContent)
            .toContain(resultado.titulo);
    });
});

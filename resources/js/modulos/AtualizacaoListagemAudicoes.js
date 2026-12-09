import GestorAlertas from './GestorAlertas';
import {
    existemOperacoesAudicaoPendentes,
} from './CoordenadorOperacoesAudicao';

/**
 * Atualiza a listagem quando uma audição deixa de corresponder
 * ao filtro de estado aplicado.
 *
 * Preserva os controlos e os conteúdos ainda não submetidos.
 *
 * @since 2.0.0
 */
export default function iniciarAtualizacaoListagemAudicoes({
    navegar = (endereco) => window.location.assign(endereco),
} = {}) {
    const contentor = document.querySelector(
        '[data-listagem-metal-thursdays]',
    );

    const formulario = contentor?.querySelector(
        '#formulario-filtros-ordenacao',
    );

    const resumo = contentor?.querySelector(
        '#resumo-resultados-arquivo',
    );

    if (!(formulario instanceof HTMLFormElement)
        || !(resumo instanceof HTMLElement)) {
        return;
    }

    const endereco = new URL(window.location.href);

    const filtro = contentor.dataset.estadoAudicaoAplicado;

    const estados = ['por_ouvir', 'parcial', 'ouvidas'];

    const vista = contentor.dataset.vistaAplicada;

    const filtroGuardados = ['sim', 'nao'].includes(
        contentor.dataset.guardadosAplicado,
    );

    const filtroConteudosGuardados = vista === 'completa'
        && ['sim', 'nao'].includes(
            contentor.dataset.conteudosGuardadosAplicado,
        );

    const filtraPublicacoesGuardadas =
        vista === 'completa' && filtroGuardados;

    const filtraConteudosGuardados =
        filtroConteudosGuardados
        || (vista === 'simplificada' && filtroGuardados);

    const filtroAudicaoAtivo = estados.includes(filtro);

    if (!filtroAudicaoAtivo
        && !filtraPublicacoesGuardadas
        && !filtraConteudosGuardados) {
        return;
    }

    const obterValoresFormulario = () => JSON.stringify(
        Array.from(new FormData(formulario).entries()),
    );

    const valoresIniciais = obterValoresFormulario();
    const divergencias = new Set();

    let guardadosAlterados = false;
    let ativo = true;

    const existemDivergencias = () =>
        guardadosAlterados || divergencias.size > 0;

    let aviso = null;
    let atualizacaoAgendada = false;
    let navegacaoIniciada = false;

    const existemImpedimentos = () => {
        if (existemOperacoesAudicaoPendentes()
            || GestorAlertas.existemDialogosPendentes()) {
            return true;
        }

        if (formulario.querySelector('[data-inicializacao-filtro-pendente]')) {
            return true;
        }

        if (document.querySelector(
            '[aria-busy="true"], .modal.show, '
            + '.modal[aria-modal="true"], '
            + '.swal2-popup:not(.swal2-toast), '
            + '.contentor-edicao-comentario:not([hidden])',
        )) {
            return true;
        }

        if (obterValoresFormulario() !== valoresIniciais) {
            return true;
        }

        return Array.from(document.querySelectorAll('textarea'))
            .some((campo) => campo.value !== (
                campo.dataset.valorOriginal ?? campo.defaultValue
            ));
    };

    const removerAviso = () => {
        aviso?.remove();
        aviso = null;
    };

    const apresentarAviso = () => {
        if (aviso !== null) {
            return;
        }

        aviso = document.createElement('div');
        aviso.className = 'alert alert-info d-flex flex-column gap-2';
        aviso.dataset.avisoAtualizacaoAudicoes = '';

        const mensagem = document.createElement('p');
        mensagem.className = 'mb-0';
        mensagem.setAttribute('role', 'status');
        mensagem.textContent =
            'Os resultados foram alterados. Conclui ou cancela as '
            + 'alterações em curso antes de atualizares a listagem.';

        const botao = document.createElement('button');
        botao.type = 'button';
        botao.className = 'btn btn-primary align-self-start';
        botao.textContent = 'Atualizar resultados';

        botao.addEventListener('click', () => atualizar(true));

        aviso.append(mensagem, botao);
        resumo.parentElement.before(aviso);
    };

    function atualizar(pedidoManual = false) {
        if (!ativo
            || !contentor.isConnected
            || navegacaoIniciada
            || !existemDivergencias()) {
            return;
        }

        if (existemImpedimentos()) {
            apresentarAviso();

            if (pedidoManual) {
                aviso.querySelector('[role="status"]').textContent =
                    'Ainda não foi possível atualizar a listagem. '
                    + 'Existem alterações por submeter ou operações em curso. '
                    + 'Conclui-as ou cancela-as e tenta novamente.';
            }

            return;
        }

        navegacaoIniciada = true;

        const destino = new URL(endereco.href);

        destino.searchParams.delete('page');
        destino.hash = '';

        navegar(destino.href);
    }

    function agendarAtualizacao() {
        if (!existemDivergencias()) {
            removerAviso();

            return;
        }

        if (aviso !== null || atualizacaoAgendada) {
            return;
        }

        atualizacaoAgendada = true;

        // Aguarda a reposicao dos controlos da interacao concluida.
        queueMicrotask(() => {
            atualizacaoAgendada = false;
            atualizar();
        });
    }

    const tratarAudicao = (evento) => {
        if (!ativo
            || !filtroAudicaoAtivo
            || !(evento instanceof CustomEvent)
            || !(evento.target instanceof HTMLElement)
            || !evento.target.matches('.cartao-metal-thursday')
            || !evento.target.isConnected
            || navegacaoIniciada) {
            return;
        }

        const estado = evento.detail?.estadoPublicacao;

        if (!estados.includes(estado)) {
            return;
        }

        if (estado === filtro) {
            divergencias.delete(evento.target);
        } else {
            divergencias.add(evento.target);
        }

        agendarAtualizacao();
    };

    const tratarGuardados = (evento) => {
        if (!ativo
            || !contentor.isConnected
            || navegacaoIniciada
            || !(evento instanceof CustomEvent)) {
            return;
        }

        const alteracoes = evento.detail?.estados;

        if (!Array.isArray(alteracoes) || alteracoes.length === 0) {
            return;
        }

        const chaves = new Set();

        let afetaResultados = false;

        for (const estado of alteracoes) {
            if (estado === null
                || typeof estado !== 'object'
                || Array.isArray(estado)
                || !['metal_thursday', 'lancamento', 'musica']
                    .includes(estado.tipo_conteudo)
                || !Number.isSafeInteger(estado.identificador_conteudo)
                || estado.identificador_conteudo < 1
                || typeof estado.guardado_para_ouvir_mais_tarde
                    !== 'boolean') {
                return;
            }

            const chave = estado.tipo_conteudo
                + ':' + estado.identificador_conteudo;

            if (chaves.has(chave)) {
                return;
            }

            chaves.add(chave);

            if (estado.tipo_conteudo === 'metal_thursday'
                ? filtraPublicacoesGuardadas
                : filtraConteudosGuardados) {
                afetaResultados = true;
            }
        }

        if (!afetaResultados) {
            return;
        }

        // Uma identidade pode tambem afetar resultados noutras paginas.
        guardadosAlterados = true;

        agendarAtualizacao();
    };

    contentor.addEventListener(
        'metalthursday:audicao-atualizada',
        tratarAudicao,
    );

    if (filtraPublicacoesGuardadas || filtraConteudosGuardados) {
        document.addEventListener(
            'metalthursday:guardados-atualizados',
            tratarGuardados,
        );
    }

    return () => {
        ativo = false;

        contentor.removeEventListener(
            'metalthursday:audicao-atualizada',
            tratarAudicao,
        );

        document.removeEventListener(
            'metalthursday:guardados-atualizados',
            tratarGuardados,
        );

        removerAviso();
    };
}

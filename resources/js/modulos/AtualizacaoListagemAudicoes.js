import GestorAlertas from './GestorAlertas';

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

    if (!estados.includes(filtro)) {
        return;
    }

    const obterValoresFormulario = () => JSON.stringify(
        Array.from(new FormData(formulario).entries()),
    );

    const valoresIniciais = obterValoresFormulario();
    const divergencias = new Set();

    let aviso = null;
    let atualizacaoAgendada = false;
    let navegacaoIniciada = false;

    const existemImpedimentos = () => {
        if (GestorAlertas.existemDialogosPendentes()) {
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
        if (navegacaoIniciada || divergencias.size === 0) {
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

    contentor.addEventListener(
        'metalthursday:audicao-atualizada',
        (evento) => {
            if (!(evento instanceof CustomEvent)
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

            if (divergencias.size === 0) {
                removerAviso();
                return;
            }

            if (aviso !== null || atualizacaoAgendada) {
                return;
            }

            atualizacaoAgendada = true;

            // Aguarda a reposição dos controlos no finally da interação.
            queueMicrotask(() => {
                atualizacaoAgendada = false;
                atualizar();
            });
        },
    );
}

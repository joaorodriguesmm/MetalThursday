<x-layout-aplicacao>
    <x-slot name="titulo">Chat da comunidade</x-slot>

    <x-slot name="cabecalho">
        <div class="d-flex align-items-center justify-content-between gap-2 flex-wrap">
            <h1 class="h4 mb-0 fw-bold">Chat da comunidade</h1>
            @if ($podeModerar)
                <a class="btn btn-secondary btn-sm" href="{{ route('chat.moderacao.indice') }}">
                    <i class="bi bi-shield-check me-1" aria-hidden="true"></i> Moderação
                    @if ($denunciasPendentes > 0)
                        <span class="badge rounded-pill bg-danger ms-1" aria-label="{{ $denunciasPendentes }} denúncias pendentes">{{ $denunciasPendentes }}</span>
                    @endif
                </a>
            @endif
        </div>
    </x-slot>

    @push('scripts-pagina')
        @vite('resources/js/paginas/chat.js')
    @endpush

    <noscript>
        <p class="alert alert-warning">Ativa o JavaScript para utilizar o chat.</p>
    </noscript>

    <div
        id="chat-comunidade"
        class="chat-comunidade"
        data-listagem="{{ route('chat.conversas.indice') }}"
        data-resumo="{{ route('chat.conversas.resumo', ['conversa' => 'CONVERSA']) }}"
        data-membros="{{ route('chat.membros.pesquisar') }}"
        data-mencoes="{{ route('chat.conversas.mencoes', ['conversa' => 'CONVERSA']) }}"
        data-privada="{{ route('chat.conversas.privada') }}"
        data-historico="{{ route('chat.mensagens.historico', ['conversa' => 'CONVERSA']) }}"
        data-sincronizar="{{ route('chat.mensagens.sincronizar', ['conversa' => 'CONVERSA']) }}"
        data-enviar="{{ route('chat.mensagens.enviar', ['conversa' => 'CONVERSA']) }}"
        data-leitura="{{ route('chat.conversas.leitura', ['conversa' => 'CONVERSA']) }}"
        data-silencio="{{ route('chat.conversas.silencio', ['conversa' => 'CONVERSA']) }}"
        data-arquivo="{{ route('chat.conversas.arquivo', ['conversa' => 'CONVERSA']) }}"
        data-editar="{{ route('chat.mensagens.editar', ['conversa' => 'CONVERSA', 'mensagem' => 'MENSAGEM']) }}"
        data-eliminar="{{ route('chat.mensagens.eliminar', ['conversa' => 'CONVERSA', 'mensagem' => 'MENSAGEM']) }}"
        data-denunciar="{{ route('chat.mensagens.denunciar', ['conversa' => 'CONVERSA', 'mensagem' => 'MENSAGEM']) }}"
        data-privacidade="{{ route('chat.privacidade.consultar') }}"
        data-bloqueio="{{ route('chat.bloqueios.definir', ['membro' => 'MEMBRO']) }}"
    >
        <div id="chat-aviso" class="alert alert-warning" role="status" hidden></div>

        <div id="chat-confirmacao" class="alert alert-success" role="status" hidden></div>

        <div class="chat-disposicao">
            <aside class="card bg-dark shadow-sm chat-lateral" aria-label="Conversas">
                <div class="card-header d-flex gap-2 align-items-center justify-content-between flex-wrap">
                    <h2 class="h5 mb-0">Conversas</h2>
                    <button id="chat-nova" type="button" class="btn btn-primary btn-sm"
                        aria-expanded="false" aria-controls="chat-pesquisa">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> Nova
                    </button>
                </div>

                <div id="chat-pesquisa" class="card-body border-bottom" hidden>
                    <form id="chat-formulario-pesquisa" role="search">
                        <label for="chat-termo" class="form-label">Nome do membro</label>
                        <div class="input-group has-validation">
                            <input id="chat-termo" name="pesquisa" type="search" class="form-control" maxlength="100"
                                autocomplete="off" aria-describedby="erro-chat-termo">
                            <button type="submit" class="btn btn-primary">Pesquisar</button>
                            <div id="erro-chat-termo" class="invalid-feedback" aria-live="polite"></div>
                        </div>
                    </form>
                    <div id="chat-resultados" class="chat-resultados mt-3" aria-label="Resultados da pesquisa"></div>
                    <button id="chat-mais-membros" class="btn btn-secondary btn-sm mt-2" type="button" hidden>Mais membros</button>
                </div>

                <details class="chat-privacidade px-3 pt-3">
                    <summary class="small fw-semibold"><i class="bi bi-shield-lock me-1" aria-hidden="true"></i> Privacidade</summary>
                    <div class="form-check form-switch mt-2">
                        <input id="chat-permitir-privadas" class="form-check-input" type="checkbox" role="switch" disabled>
                        <label for="chat-permitir-privadas" class="form-check-label">Permitir mensagens privadas</label>
                    </div>
                    <p class="form-text">O histórico das conversas existentes é preservado.</p>
                    <p class="small fw-semibold mb-1">Membros bloqueados</p>
                    <div id="chat-bloqueados" class="chat-resultados"></div>
                </details>

                <div class="px-3 pt-3">
                    <div class="form-check form-switch">
                        <input id="chat-arquivadas" class="form-check-input" type="checkbox" role="switch">
                        <label for="chat-arquivadas" class="form-check-label">Conversas arquivadas</label>
                    </div>
                </div>

                <div id="chat-lista" class="chat-lista p-2" aria-label="Lista de conversas">
                    <p class="mb-0">A carregar conversas…</p>
                </div>
                <div id="chat-paginacao" class="card-footer d-flex justify-content-between gap-2" hidden>
                    <button id="chat-anterior" type="button" class="btn btn-secondary btn-sm" disabled>
                        <i class="bi bi-chevron-left" aria-hidden="true"></i> Anterior
                    </button>
                    <button id="chat-seguinte" type="button" class="btn btn-secondary btn-sm" disabled>
                        Seguinte <i class="bi bi-chevron-right" aria-hidden="true"></i>
                    </button>
                </div>
            </aside>

            <section id="chat-conversa" class="card shadow-sm chat-conversa" aria-labelledby="chat-titulo">
                <div class="card-header bg-dark d-flex align-items-center justify-content-between flex-wrap gap-2">
                    <div class="d-flex align-items-center gap-2 chat-titulo">
                        <button id="chat-voltar-conversas" class="btn btn-secondary btn-sm d-lg-none chat-acao-icone" type="button"
                            aria-label="Voltar às conversas" title="Voltar às conversas">
                            <i class="bi bi-arrow-left" aria-hidden="true"></i>
                        </button>
                        <div class="chat-titulo">
                            <h2 id="chat-titulo" class="h5 mb-0">Geral</h2>
                            <span id="chat-subtitulo" class="small text-muted">Conversa da comunidade</span>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2 chat-acoes-conversa">
                        <button id="chat-silenciar" class="btn btn-secondary btn-sm chat-acao-icone" type="button" disabled
                            aria-label="Silenciar conversa" title="Silenciar conversa">
                            <i class="bi bi-bell-slash" aria-hidden="true"></i>
                        </button>
                        <button id="chat-bloquear" class="btn btn-danger btn-sm chat-acao-icone" type="button" hidden
                            aria-label="Bloquear membro" title="Bloquear membro">
                            <i class="bi bi-person-x" aria-hidden="true"></i>
                        </button>
                        <button id="chat-arquivar" class="btn btn-secondary btn-sm chat-acao-icone" type="button" hidden
                            aria-label="Arquivar conversa" title="Arquivar conversa">
                            <i class="bi bi-archive" aria-hidden="true"></i>
                        </button>
                        <button id="chat-atualizar" class="btn btn-secondary btn-sm chat-acao-icone" type="button" disabled
                            aria-label="Atualizar conversa" title="Atualizar conversa">
                            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                        </button>
                    </div>
                </div>
                <div id="chat-historico" class="chat-historico" tabindex="0" role="region" aria-label="Histórico de mensagens">
                    <div id="chat-acesso-antigas" class="text-center mb-3" hidden>
                        <button id="chat-mais-antigas" class="btn btn-secondary btn-sm" type="button" hidden>Mensagens anteriores</button>
                    </div>
                    <div id="chat-mensagens" role="log" aria-live="polite" aria-relevant="additions text">
                        <p class="text-muted text-center">A carregar mensagens…</p>
                    </div>
                </div>
                <div class="card-footer">
                    <p id="chat-estado-envio" class="small mb-2" role="status" hidden></p>
                    <form id="chat-formulario-mensagem">
                        <label for="chat-texto" class="form-label fw-bold">
                            Mensagem <span class="text-danger" aria-hidden="true">*</span>
                        </label>
                        <div id="chat-edicao" class="d-flex justify-content-between align-items-center gap-2 mb-2" hidden>
                            <span class="small">A editar mensagem</span>
                            <button id="chat-cancelar-edicao" class="btn btn-secondary btn-sm" type="button">Cancelar</button>
                        </div>
                        <div id="chat-resposta" class="d-flex justify-content-between align-items-center gap-2 mb-2" hidden>
                            <span id="chat-resposta-texto" class="small text-break"></span>
                            <button id="chat-cancelar-resposta" class="btn btn-secondary btn-sm" type="button">Cancelar</button>
                        </div>
                        <textarea id="chat-texto" name="conteudo" class="form-control" rows="2" required maxlength="2000"
                            aria-describedby="chat-ajuda erro-chat-texto" disabled></textarea>
                        <div id="erro-chat-texto" class="invalid-feedback" aria-live="polite"></div>
                        <div class="d-flex align-items-center justify-content-between gap-2 mt-2 flex-wrap">
                            <span id="chat-ajuda" class="form-text mt-0">Até 2000 caracteres.</span>
                            <button id="chat-enviar" type="submit" class="btn btn-primary" disabled>
                                <i class="bi bi-send-fill me-1" aria-hidden="true"></i> <span id="chat-acao-envio">Enviar</span>
                            </button>
                        </div>
                    </form>
                </div>
            </section>
        </div>

        <div id="chat-modal-denuncia" class="modal fade" tabindex="-1" aria-labelledby="chat-titulo-denuncia" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h2 id="chat-titulo-denuncia" class="modal-title h5"><i class="bi bi-flag me-1" aria-hidden="true"></i> Denunciar mensagem</h2>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fechar"></button>
                    </div>
                    <form id="chat-formulario-denuncia">
                        <div class="modal-body">
                            <p>A versão denunciada será disponibilizada exclusivamente à moderação autorizada.</p>
                            <div id="chat-erro-denuncia" class="alert alert-warning" role="alert" hidden></div>
                            <label for="chat-motivo-denuncia" class="form-label">Motivo <span class="text-danger" aria-hidden="true">*</span></label>
                            <select id="chat-motivo-denuncia" name="motivo" class="form-select"
                                aria-describedby="erro-chat-motivo-denuncia" required>
                                <option value="" selected disabled>Selecionar motivo</option>
                                @foreach (\App\Enumeracoes\Chat\MotivoDenunciaMensagem::cases() as $motivo)
                                    <option value="{{ $motivo->value }}">{{ $motivo->designacao() }}</option>
                                @endforeach
                            </select>
                            <div id="erro-chat-motivo-denuncia" class="invalid-feedback" aria-live="polite"></div>
                            <label for="chat-detalhes-denuncia" class="form-label mt-3">Detalhes
                                <span id="chat-detalhes-obrigatorios" class="text-danger" aria-hidden="true" hidden>*</span>
                            </label>
                            <textarea id="chat-detalhes-denuncia" name="detalhes" class="form-control" rows="3" maxlength="1000"
                                aria-describedby="chat-ajuda-denuncia erro-chat-detalhes-denuncia"></textarea>
                            <div id="erro-chat-detalhes-denuncia" class="invalid-feedback" aria-live="polite"></div>
                            <div id="chat-ajuda-denuncia" class="form-text">Até 1000 caracteres. Obrigatório quando o motivo é Outro.</div>
                        </div>
                        <div class="modal-footer">
                            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                            <button id="chat-enviar-denuncia" type="submit" class="btn btn-primary">
                                <i class="bi bi-flag me-1" aria-hidden="true"></i> Denunciar
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</x-layout-aplicacao>

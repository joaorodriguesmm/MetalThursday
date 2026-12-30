<x-layout-aplicacao>
    <x-slot name="titulo">Moderação do chat</x-slot>

    <x-slot name="cabecalho">
        <h1 class="h4 mb-0 fw-bold">Moderação do chat</h1>
    </x-slot>

    <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
        <a class="btn btn-secondary" href="{{ route('chat.indice') }}">
            <i class="bi bi-arrow-left me-1" aria-hidden="true"></i> Voltar ao chat
        </a>
        <span>{{ $pendentes }} {{ $pendentes === 1 ? 'denúncia pendente' : 'denúncias pendentes' }}</span>
    </div>

    @if (session()->has('estado_moderacao'))
        <div class="alert alert-success" role="status">{{ session('estado_moderacao') }}</div>
    @endif
    <p class="text-muted">A moderação apresenta apenas o conteúdo denunciado, não o histórico das conversas privadas. Não podes decidir denúncias que envolvam mensagens tuas ou que tenhas apresentado.</p>

    <nav class="d-flex gap-2 flex-wrap mb-3" aria-label="Estado das denúncias">
        @foreach (\App\Enumeracoes\Chat\EstadoDenunciaMensagem::cases() as $opcao)
            <a href="{{ route('chat.moderacao.indice', ['estado' => $opcao->value]) }}"
                class="btn {{ $estado === $opcao ? 'btn-primary' : 'btn-secondary' }}"
                @if ($estado === $opcao) aria-current="page" @endif>
                {{ $opcao->designacao() }}
            </a>
        @endforeach
    </nav>

    @forelse ($denuncias as $denuncia)
        <article class="card bg-dark mb-3">
            <div class="card-header d-flex justify-content-between flex-wrap gap-2">
                <h2 class="h5 mb-0">Denúncia #{{ $denuncia->id }} · {{ $denuncia->motivo->designacao() }}</h2>
                <span class="badge bg-secondary">{{ $denuncia->mensagem?->conversa?->tipo->designacao() ?? 'Conversa' }}</span>
            </div>
            <div class="card-body">
                <dl class="row mb-3">
                    <dt class="col-sm-3">Autor</dt>
                    <dd class="col-sm-9">{{ $denuncia->mensagem?->autor?->nome ?? 'Membro indisponível' }}</dd>
                    <dt class="col-sm-3">Denunciante</dt>
                    <dd class="col-sm-9">{{ $denuncia->denunciante?->nome ?? 'Membro indisponível' }}</dd>
                    <dt class="col-sm-3">Data da denúncia</dt>
                    <dd class="col-sm-9">{{ $denuncia->created_at?->format('d/m/Y H:i') }}</dd>
                </dl>
                <h3 class="h6">Conteúdo denunciado</h3>
                <blockquote class="chat-conteudo-denunciado border rounded p-3">{{ $denuncia->conteudo_denunciado }}</blockquote>
                @if ($denuncia->detalhes !== null)
                    <h3 class="h6">Detalhes</h3>
                    <p class="chat-conteudo-denunciado">{{ $denuncia->detalhes }}</p>
                @endif

                @if ($denuncia->estaPendente())
                    @if ($denuncia->mensagem?->conteudo_eliminado_em !== null)
                        <p class="text-muted">A mensagem já foi eliminada.</p>
                    @elseif ($denuncia->mensagem?->versao !== $denuncia->versao_mensagem)
                        <p class="text-muted">A mensagem foi alterada. A decisão não elimina uma versão posterior.</p>
                    @else
                        <p class="text-muted">Aceitar a denúncia elimina o conteúdo desta versão da mensagem.</p>
                    @endif
                    <form method="POST" action="{{ route('chat.moderacao.decidir', ['denuncia' => $denuncia->id]) }}" class="d-flex flex-wrap gap-2">
                        @csrf
                        @method('PATCH')
                        <button class="btn btn-danger" type="submit" name="estado" value="aceite">
                            <i class="bi bi-check-lg me-1" aria-hidden="true"></i> Aceitar
                        </button>
                        <button class="btn btn-secondary" type="submit" name="estado" value="rejeitada">
                            <i class="bi bi-x-lg me-1" aria-hidden="true"></i> Rejeitar
                        </button>
                    </form>
                @else
                    <p class="mb-0"><strong>{{ $denuncia->estado->designacao() }}</strong> por {{ $denuncia->moderador?->nome ?? 'Membro indisponível' }}
                        · {{ $denuncia->decidida_em?->format('d/m/Y H:i') }}</p>
                @endif
            </div>
        </article>
    @empty
        <p class="alert alert-secondary">Não existem denúncias neste estado.</p>
    @endforelse

    {{ $denuncias->links() }}
</x-layout-aplicacao>

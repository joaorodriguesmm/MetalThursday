{{-- Apresenta exclusivamente as MetalThursdays publicadas pelo membro. --}}

<section
    id="publicacoes-membro"
    class="card shadow-sm mt-4"
    aria-labelledby="titulo-publicacoes-membro"
>
    <div class="card-header">
        <h2 id="titulo-publicacoes-membro" class="h5 mb-0">
            MetalThursdays publicadas
        </h2>
    </div>

    <div class="card-body">
        @if ($publicacoes->isEmpty())
            <p class="mb-0 text-muted">
                {{ $perfilProprio
                    ? 'Ainda não publicaste nenhuma MetalThursday.'
                    : 'Este membro ainda não publicou nenhuma MetalThursday.' }}
            </p>
        @else
            <p class="text-muted mb-3">
                {{ $publicacoes->total() }}
                {{ $publicacoes->total() === 1 ? 'MetalThursday publicada' : 'MetalThursdays publicadas' }}
            </p>

            <ul class="list-unstyled mb-0">
                @foreach ($publicacoes as $publicacao)
                    <li @class([
                        'py-3',
                        'border-bottom' => ! $loop->last,
                    ])>
                        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-2">
                            <div>
                                <h3 class="h6 mb-1 text-break">
                                    <a href="{{ route('metal-thursday.detalhes', $publicacao->id) }}">
                                        {{ $publicacao->nome ?? 'MetalThursday de '.$publicacao->data->format('d/m/Y') }}
                                    </a>
                                </h3>

                                <div class="small text-muted">
                                    @if ($publicacao->nome !== null)
                                        {{ $publicacao->data->format('d/m/Y') }}
                                    @endif

                                    @if ($publicacao->edicao !== null)
                                        @if ($publicacao->nome !== null)
                                            ·
                                        @endif

                                        {{ $publicacao->edicao->nome }}
                                    @endif
                                </div>
                            </div>

                            <div>
                                <a
                                    class="btn btn-secondary"
                                    href="{{ route('metal-thursday.detalhes', $publicacao->id) }}"
                                >
                                    Consultar
                                </a>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>

            @if ($publicacoes->hasPages())
                <div class="mt-4">
                    {{ $publicacoes->links('vendor.pagination.bootstrap-5') }}
                </div>
            @endif
        @endif
    </div>
</section>

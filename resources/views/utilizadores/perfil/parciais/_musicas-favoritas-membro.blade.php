{{-- Apresenta as músicas favoritas disponíveis do membro. --}}

<section
    id="musicas-favoritas-membro"
    class="card shadow-sm mt-4"
    aria-labelledby="titulo-musicas-favoritas-membro"
>
    <div class="card-header d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-2">
        <h2 id="titulo-musicas-favoritas-membro" class="h5 mb-0">
            Músicas favoritas
        </h2>

        @if ($perfilProprio)
            <a
                class="btn btn-secondary"
                href="{{ route('musicas-favoritas.indice') }}"
            >
                Gerir músicas favoritas
            </a>
        @endif
    </div>

    <div class="card-body">
        @if ($perfilProprio && ! $favoritasPartilhadas)
            <p class="small text-muted mb-3">
                <i class="bi bi-lock-fill me-1" aria-hidden="true"></i>
                Só tu podes ver esta informação.
            </p>
        @endif

        @if ($favoritas->isEmpty())
            <p class="mb-0 text-muted">
                {{ $perfilProprio
                    ? 'Ainda não tens músicas favoritas disponíveis.'
                    : 'Este membro ainda não tem músicas favoritas disponíveis.' }}
            </p>
        @else
            <p class="text-muted mb-3">
                {{ $favoritas->total() }}
                {{ $favoritas->total() === 1 ? 'música favorita' : 'músicas favoritas' }}
            </p>

            <ul class="list-unstyled mb-0">
                @foreach ($favoritas as $favorita)
                    @php
                        $musica = $favorita->musica;
                        $origem = $origensFavoritas[$favorita->musica_id] ?? null;
                    @endphp

                    @if ($musica !== null && $origem !== null)
                        <li @class([
                            'py-3',
                            'border-bottom' => ! $loop->last,
                        ])>
                            <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
                                <div class="text-break">
                                    <h3 class="h6 mb-1">
                                        {{ $musica->titulo }}
                                    </h3>

                                    <p class="mb-1">
                                        @forelse ($musica->artistas->sortBy('nome') as $artista)
                                            @can('view', $artista)
                                                <a href="{{ route('artistas.detalhes', $artista) }}">{{ $artista->nome }}</a>@unless ($loop->last), @endunless
                                            @else
                                                {{ $artista->nome }}@unless ($loop->last), @endunless
                                            @endcan
                                        @empty
                                            <span class="text-muted">
                                                Artista não identificado
                                            </span>
                                        @endforelse
                                    </p>

                                    @if ($origem['lancamento'] !== null)
                                        <p class="small text-muted mb-1">
                                            {{ $origem['lancamento'] }}
                                        </p>
                                    @endif

                                    <p class="small text-muted mb-0">
                                        MetalThursday de
                                        <time datetime="{{ \Carbon\CarbonImmutable::parse($origem['data'])->toDateString() }}">
                                            {{ \Carbon\CarbonImmutable::parse($origem['data'])->format('d/m/Y') }}
                                        </time>
                                    </p>
                                </div>

                                <div>
                                    <a
                                        class="btn btn-secondary"
                                        href="{{ route('metal-thursday.detalhes', $origem['metal_thursday_id']) }}#{{ $origem['faixa_id'] === null ? 'musica-seccao-'.$origem['seccao_id'] : 'faixa-'.$origem['seccao_id'].'-'.$origem['faixa_id'] }}"
                                        aria-label="Consultar {{ $musica->titulo }} na MetalThursday"
                                    >
                                        Consultar MetalThursday
                                    </a>
                                </div>
                            </div>
                        </li>
                    @endif
                @endforeach
            </ul>

            @if ($favoritas->hasPages())
                <div class="mt-4">
                    {{ $favoritas->links('vendor.pagination.bootstrap-5', ['mostrarResumo' => false]) }}
                </div>
            @endif
        @endif
    </div>
</section>

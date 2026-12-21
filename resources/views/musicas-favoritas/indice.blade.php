<x-layout-aplicacao>
    <x-slot name="titulo">
        Músicas favoritas
    </x-slot>

    <x-slot name="cabecalho">
        <h1 class="h4 mb-0 fw-bold">
            Músicas favoritas
        </h1>
    </x-slot>

    <x-estado-sessao class="mb-4" />

    <section class="card bg-dark text-white shadow-sm mb-4" aria-labelledby="titulo-filtro-favoritos">
        <div class="card-body">
            <h2 class="h5 card-title mb-3" id="titulo-filtro-favoritos">
                Filtrar por edição
            </h2>

            <form method="GET" action="{{ route('musicas-favoritas.indice') }}">
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md">
                        <label class="form-label" for="edicao-favoritos">
                            Edição
                        </label>

                        <select
                            class="form-select bg-secondary text-white border-secondary"
                            id="edicao-favoritos"
                            name="edicao_id"
                        >
                            <option value="" @selected($edicaoAtual === null)>
                                Todas as edições
                            </option>

                            @foreach ($edicoes as $edicao)
                                <option value="{{ $edicao->id }}" @selected($edicaoAtual === $edicao->id)>
                                    {{ $edicao->nome }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 col-md-auto d-grid d-md-flex gap-2">
                        <button class="btn btn-primary" type="submit">
                            Aplicar
                        </button>

                        <a class="btn btn-secondary" href="{{ route('musicas-favoritas.indice') }}">
                            Limpar filtro
                        </a>
                    </div>
                </div>
            </form>
        </div>
    </section>

    <p class="small text-muted mb-3" role="status">
        <strong>{{ $paginador->total() }}</strong>
        {{ $paginador->total() === 1 ? 'música favorita' : 'músicas favoritas' }}

        @if ($paginador->hasPages())
            · A mostrar {{ $paginador->firstItem() }} a {{ $paginador->lastItem() }}
        @endif
    </p>

    <div class="d-grid gap-2">
        @forelse ($paginador as $registo)
            @php
                $musica = $registo->musica;
            @endphp

            <article
                class="card bg-dark text-white shadow-sm"
                data-favorito-id="{{ $registo->id }}"
                aria-labelledby="titulo-favorito-{{ $registo->id }}"
            >
                <div class="card-body d-flex flex-column flex-sm-row align-items-sm-center justify-content-between gap-3">
                    <div>
                        <h2 id="titulo-favorito-{{ $registo->id }}" class="h6 mb-1 text-break">
                            <i class="bi bi-star-fill me-1" aria-hidden="true"></i>
                            {{ $musica?->titulo ?? 'Música indisponível' }}
                        </h2>

                        @if ($musica !== null)
                            <p class="small text-muted mb-0 text-break">
                                {{ $musica->artistas->sortBy('nome')->pluck('nome')->implode(', ') ?: 'Artista não identificado' }}
                            </p>
                        @endif
                    </div>

                    <form
                        method="POST"
                        class="d-grid flex-shrink-0"
                        action="{{ route('musicas-favoritas.lista.remover', array_replace($parametros, [
                            'identificadorRegisto' => $registo->id,
                            'page' => $paginador->currentPage(),
                        ])) }}"
                    >
                        @csrf
                        @method('DELETE')

                        <button
                            class="btn btn-sm btn-danger"
                            type="submit"
                            aria-describedby="titulo-favorito-{{ $registo->id }}"
                        >
                            <i class="bi bi-star" aria-hidden="true"></i>
                            Remover dos favoritos
                        </button>
                    </form>
                </div>
            </article>
        @empty
            <div class="card bg-dark shadow-sm">
                <p class="p-4 mb-0 text-center text-muted">
                    @if ($edicaoAtual === null)
                        Ainda não tens músicas favoritas.
                    @else
                        Não tens músicas favoritas nesta edição.
                    @endif
                </p>
            </div>
        @endforelse
    </div>

    @if ($paginador->hasPages())
        <div class="mt-4">
            {{ $paginador->links('vendor.pagination.bootstrap-5', ['mostrarResumo' => false]) }}
        </div>
    @endif
</x-layout-aplicacao>

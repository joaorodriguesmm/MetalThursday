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

    <section class="card shadow-sm mb-4 bg-dark" aria-labelledby="titulo-filtro-favoritos">
        <div class="card-body">
            <h2 class="h5 card-title mb-3 text-white" id="titulo-filtro-favoritos">
                Pesquisar, filtrar e ordenar
            </h2>

            <form method="GET" action="{{ route('musicas-favoritas.indice') }}">
                <div class="row g-3 mb-3">
                    <div class="col-12">
                        <label class="form-label small text-muted" for="pesquisa-favoritos">
                            Pesquisar nas músicas favoritas
                        </label>

                        <input
                            class="form-control bg-secondary text-white border-secondary"
                            type="search"
                            id="pesquisa-favoritos"
                            name="pesquisa"
                            value="{{ $pesquisaAtual }}"
                            maxlength="100"
                            placeholder="Título da música ou artista"
                        >
                    </div>
                </div>

                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-6 col-xl-3">
                        <label class="form-label small text-muted" for="edicao-favoritos">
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

                    <div class="col-12 col-md-6 col-xl-3">
                        <label class="form-label small text-muted" for="por-pagina-favoritos">
                            Resultados por página
                        </label>

                        <select
                            class="form-select bg-secondary text-white border-secondary"
                            id="por-pagina-favoritos"
                            name="por_pagina"
                        >
                            @foreach ($opcoesPorPagina as $opcao)
                                <option value="{{ $opcao }}" @selected($porPagina === $opcao)>
                                    {{ $opcao }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 col-md-6 col-xl-3">
                        <label class="form-label small text-muted" for="ordenacao-favoritos">
                            Ordenar por
                        </label>

                        <select
                            class="form-select bg-secondary text-white border-secondary"
                            id="ordenacao-favoritos"
                            name="ordenar_por"
                        >
                            <option value="data" @selected($ordenarPor === 'data')>
                                Data em que adicionei
                            </option>

                            <option value="titulo" @selected($ordenarPor === 'titulo')>
                                Título
                            </option>
                        </select>
                    </div>

                    <div class="col-12 col-md-6 col-xl-3">
                        <label class="form-label small text-muted" for="ordem-favoritos">
                            Ordem
                        </label>

                        <select
                            class="form-select bg-secondary text-white border-secondary"
                            id="ordem-favoritos"
                            name="ordem"
                        >
                            <option value="asc" @selected($ordem === 'asc')>Ascendente</option>
                            <option value="desc" @selected($ordem === 'desc')>Descendente</option>
                        </select>
                    </div>
                </div>

                <hr class="my-4 border-secondary">

                <div class="d-grid d-md-flex justify-content-md-end gap-2">
                    <button class="btn btn-primary" type="submit">
                        Aplicar
                    </button>

                    <a class="btn btn-secondary" href="{{ route('musicas-favoritas.indice') }}">
                        Limpar tudo
                    </a>
                </div>
            </form>
        </div>
    </section>

    <p class="small text-muted mb-4" role="status">
        @if ($paginador->total() > 0)
            A mostrar
            <strong>{{ $paginador->firstItem() }}</strong>
            a
            <strong>{{ $paginador->lastItem() }}</strong>
            de
            <strong>{{ $paginador->total() }}</strong>
            {{ $paginador->total() === 1 ? 'resultado' : 'resultados' }}
        @else
            <strong>0</strong> resultados
        @endif
    </p>

    <div class="d-grid gap-3">
        @forelse ($paginador as $registo)
            @php
                $musica = $registo->musica;
                $origem = $origens[$registo->musica_id] ?? null;
            @endphp

            <article
                class="card shadow-sm"
                data-favorito-id="{{ $registo->id }}"
                aria-labelledby="titulo-favorito-{{ $registo->id }}"
            >
                <header class="card-header bg-dark">
                    <h2 id="titulo-favorito-{{ $registo->id }}" class="h5 card-title mb-0 text-break text-white">
                        <i class="bi bi-star-fill me-1" aria-hidden="true"></i>
                        {{ $musica?->titulo ?? 'Música indisponível' }}
                    </h2>
                </header>

                <div class="card-body">

                    @if ($musica !== null)
                        <p class="mb-3 text-break fw-semibold">
                            @forelse ($musica->artistas->sortBy('nome') as $artista)
                                @can('view', $artista)
                                    <a class="text-body" href="{{ route('artistas.detalhes', $artista) }}">{{ $artista->nome }}</a>@unless ($loop->last), @endunless
                                @else
                                    {{ $artista->nome }}@unless ($loop->last), @endunless
                                @endcan
                            @empty
                                <span class="text-muted">Artista não identificado</span>
                            @endforelse
                        </p>
                    @endif

                    <div class="small text-muted mb-3 d-grid gap-1 text-break">
                        @if ($origem !== null)
                            @if ($origem['lancamento'] !== null)
                                <div>
                                    <i class="bi bi-disc me-1" aria-hidden="true"></i>
                                    Lançamento: {{ $origem['lancamento'] }}
                                </div>
                            @endif

                            <div>
                                <i class="bi bi-calendar-event me-1" aria-hidden="true"></i>
                                MetalThursday de
                                <time datetime="{{ \Carbon\CarbonImmutable::parse($origem['data'])->toDateString() }}">
                                    {{ \Carbon\CarbonImmutable::parse($origem['data'])->format('d/m/Y') }}
                                </time>
                            </div>
                        @endif

                        @if ($registo->created_at !== null)
                            <div>
                                <i class="bi bi-calendar-plus me-1" aria-hidden="true"></i>
                                Adicionada em
                                <time datetime="{{ $registo->created_at->toDateString() }}">
                                    {{ $registo->created_at->format('d/m/Y') }}
                                </time>
                            </div>
                        @endif
                    </div>

                    <div class="d-grid d-sm-flex flex-wrap align-items-center gap-2">
                        @if ($origem !== null)
                            <a
                                class="btn btn-sm btn-primary"
                                href="{{ route('metal-thursday.detalhes', $origem['metal_thursday_id']) }}#{{ $origem['faixa_id'] === null ? 'musica-seccao-'.$origem['seccao_id'] : 'faixa-'.$origem['seccao_id'].'-'.$origem['faixa_id'] }}"
                                aria-describedby="titulo-favorito-{{ $registo->id }}"
                            >
                                <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                Consultar MetalThursday
                            </a>
                        @endif

                        <form
                            method="POST"
                            class="d-grid"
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
                </div>
            </article>
        @empty
            <div class="card shadow-sm">
                <p class="p-4 mb-0 text-center text-muted">
                    @if ($pesquisaAtual !== null)
                        Não foram encontradas músicas favoritas para a pesquisa.
                    @elseif ($edicaoAtual === null)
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

<x-layout-aplicacao>
    <x-slot name="titulo">
        Ouvir mais tarde
    </x-slot>

    <x-slot name="cabecalho">
        <h1 class="h4 mb-0 fw-bold">
            Ouvir mais tarde
        </h1>
    </x-slot>

    <x-estado-sessao class="mb-4" />

    @php
        $tipos = [
            'todos' => 'Todos',
            'metal_thursday' => 'MetalThursdays',
            'lancamento' => 'Lançamentos',
            'musica' => 'Músicas',
        ];

        $nomesTipos = [
            'metal_thursday' => 'MetalThursday',
            'lancamento' => 'Lançamento',
            'musica' => 'Música',
        ];

        $ordenarPor = in_array(
            $ordenacaoAtual,
            ['alfabetica_asc', 'alfabetica_desc'],
            true,
        ) ? 'titulo' : 'data';

        $ordem = in_array(
            $ordenacaoAtual,
            ['antigos', 'alfabetica_asc'],
            true,
        ) ? 'asc' : 'desc';
    @endphp

    <p class="text-muted">
        A tua lista pessoal de conteúdos guardados para ouvir mais tarde.
    </p>

    <nav
        class="d-flex flex-wrap gap-2 mb-4"
        aria-label="Tipos de conteúdos guardados"
    >
        @foreach ($tipos as $tipo => $nome)
            <a
                @class([
                    'btn',
                    'btn-primary' => $tipoAtual === $tipo,
                    'btn-secondary' => $tipoAtual !== $tipo,
                ])
                href="{{ route('ouvir-mais-tarde.indice', array_replace($parametros, ['tipo' => $tipo])) }}"
                @if ($tipoAtual === $tipo)
                    aria-current="page"
                @endif
            >
                {{ $nome }}

                <span class="badge text-bg-dark">
                    {{ $totais[$tipo] }}
                </span>
            </a>
        @endforeach
    </nav>

    <section
        class="card shadow-sm mb-4 bg-dark"
        aria-labelledby="titulo-filtros-guardados"
    >
        <div class="card-body">
            <h2
                id="titulo-filtros-guardados"
                class="h5 card-title mb-3 text-white"
            >
                Pesquisar, filtrar e ordenar
            </h2>

            <form
                method="GET"
                action="{{ route('ouvir-mais-tarde.indice') }}"
            >
                <input type="hidden" name="tipo" value="{{ $tipoAtual }}">

                <div class="row g-3 mb-3">
                    <div class="col-12">
                        <label
                            class="form-label small text-muted"
                            for="pesquisa-guardados"
                        >
                            Pesquisar nos guardados
                        </label>

                        <input
                            class="form-control bg-secondary text-white border-secondary"
                            type="search"
                            id="pesquisa-guardados"
                            name="pesquisa"
                            value="{{ $pesquisaAtual }}"
                            maxlength="100"
                            placeholder="Nome da MetalThursday, título ou artista"
                        >
                    </div>
                </div>

                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md-4">
                        <label
                            class="form-label small text-muted"
                            for="por-pagina-guardados"
                        >
                            Resultados por página
                        </label>

                        <select
                            class="form-select bg-secondary text-white border-secondary"
                            id="por-pagina-guardados"
                            name="por_pagina"
                        >
                            @foreach ($opcoesPorPagina as $opcao)
                                <option
                                    value="{{ $opcao }}"
                                    @selected($porPagina === $opcao)
                                >
                                    {{ $opcao }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div class="col-12 col-md-4">
                        <label
                            class="form-label small text-muted"
                            for="ordenacao-guardados"
                        >
                            Ordenar por
                        </label>

                        <select
                            class="form-select bg-secondary text-white border-secondary"
                            id="ordenacao-guardados"
                            name="ordenar_por"
                        >
                            <option value="data" @selected($ordenarPor === 'data')>
                                Data em que guardei
                            </option>

                            <option value="titulo" @selected($ordenarPor === 'titulo')>
                                Título
                            </option>
                        </select>
                    </div>

                    <div class="col-12 col-md-4">
                        <label
                            class="form-label small text-muted"
                            for="ordem-guardados"
                        >
                            Ordem
                        </label>

                        <select
                            class="form-select bg-secondary text-white border-secondary"
                            id="ordem-guardados"
                            name="ordem"
                        >
                            <option value="asc" @selected($ordem === 'asc')>
                                Ascendente
                            </option>

                            <option value="desc" @selected($ordem === 'desc')>
                                Descendente
                            </option>
                        </select>
                    </div>
                </div>

                <hr class="my-4 border-secondary">

                <div class="d-grid d-md-flex justify-content-md-end gap-2">
                    <button class="btn btn-primary" type="submit">
                        Aplicar
                    </button>

                    <a
                        class="btn btn-secondary"
                        href="{{ route('ouvir-mais-tarde.indice') }}"
                    >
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
                $conteudo = $dados[$registo->id] ?? null;
            @endphp

            @continue($conteudo === null)

            <article
                class="card bg-dark text-white shadow-sm"
                data-guardado-id="{{ $registo->id }}"
                aria-labelledby="titulo-guardado-{{ $registo->id }}"
            >
                <div class="card-body">
                    <div class="d-flex flex-wrap justify-content-between gap-2">
                        <span class="small text-muted">
                            {{ $nomesTipos[$conteudo['tipo']] }}
                        </span>

                        @if ($conteudo['disponivel'])
                            <span class="small text-muted">
                                @if ($conteudo['total_origens'] > 1)
                                    Ocorrência apresentada:
                                @endif

                                {{ $conteudo['ouvido'] ? ($conteudo['tipo'] === 'lancamento' ? 'Ouvido' : 'Ouvida') : 'Por ouvir' }}
                            </span>
                        @else
                            <span class="small text-warning">
                                Indisponível
                            </span>
                        @endif
                    </div>

                    <h2
                        id="titulo-guardado-{{ $registo->id }}"
                        class="h5 text-white mt-2 mb-2"
                    >
                        @if ($conteudo['tipo'] === 'metal_thursday' && $conteudo['disponivel'])
                            {{ $conteudo['titulo_publicacao'] }}

                            @if ($conteudo['titulo'] !== 'MetalThursday')
                                — {{ $conteudo['titulo'] }}
                            @endif
                        @else
                            @if ($conteudo['artistas_apresentacao'] !== [])
                                @include('components.metal-thursday._nomes-artistas', ['artistas' => $conteudo['artistas_apresentacao']]) —
                            @endif

                            {{ $conteudo['titulo'] }}

                            @if ($conteudo['ano'] !== null)
                                ({{ $conteudo['ano'] }})
                            @endif
                        @endif
                    </h2>

                    <div class="small text-muted mb-3 d-flex flex-wrap gap-2">
                        @if ($conteudo['guardado_em'] !== null)
                            <span>
                                Guardado em
                                <time datetime="{{ $conteudo['guardado_em'] }}">
                                    {{ \Carbon\CarbonImmutable::parse($conteudo['guardado_em'])->format('d/m/Y') }}
                                </time>
                            </span>
                        @endif

                        @if ($conteudo['tipo'] !== 'metal_thursday' && $conteudo['titulo_publicacao'] !== null)
                            <span>
                                {{ $conteudo['titulo_publicacao'] }}
                            </span>
                        @endif

                        @if ($conteudo['total_origens'] > 1)
                            <span class="d-block">
                                {{ $conteudo['total_origens'] }} ocorrências disponíveis
                            </span>
                        @endif
                    </div>

                    <div class="d-flex flex-wrap align-items-center gap-2">
                        @if ($conteudo['disponivel'])
                            @if ($conteudo['ouvido'] === false && $conteudo['identificador_origem'] !== null)
                                <form
                                    method="POST"
                                    action="{{ route('ouvir-mais-tarde.lista.ouvir', array_replace($parametros, [
                                        'identificadorRegisto' => $registo->id,
                                        'tipoAudivel' => $conteudo['tipo_origem'],
                                        'identificadorAudivel' => $conteudo['identificador_origem'],
                                        'page' => $paginador->currentPage(),
                                    ])) }}"
                                >
                                    @csrf

                                    <button
                                        class="btn btn-sm btn-success"
                                        aria-describedby="titulo-guardado-{{ $registo->id }}"
                                        type="submit"
                                    >
                                        <i class="bi bi-headphones" aria-hidden="true"></i>

                                        {{ $conteudo['total_origens'] > 1
                                            ? 'Marcar esta ocorrência como ouvida'
                                            : ($conteudo['tipo'] === 'lancamento'
                                                ? 'Marcar como ouvido'
                                                : 'Marcar como ouvida') }}
                                    </button>
                                </form>
                            @endif

                            @if ($conteudo['total_origens'] > 1)
                                <a
                                    class="btn btn-sm btn-secondary"
                                    aria-describedby="titulo-guardado-{{ $registo->id }}"
                                    href="{{ route('ouvir-mais-tarde.lista.ocorrencias', array_replace($parametros, [
                                        'identificadorRegisto' => $registo->id,
                                        'pagina_lista' => $paginador->currentPage(),
                                    ])) }}"
                                >
                                    Ver todas as ocorrências
                                </a>
                            @endif

                            @foreach ($conteudo['ligacoes'] as $ligacao)
                                <a
                                    class="btn btn-sm btn-secondary"
                                    href="{{ $ligacao['url'] }}"
                                    aria-describedby="titulo-guardado-{{ $registo->id }}"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                >
                                    {{ $ligacao['etiqueta'] }}
                                    <span class="visually-hidden">
                                        (abre num novo separador)
                                    </span>
                                </a>
                            @endforeach

                            @if ($conteudo['metal_thursday_id'] !== null)
                                <a
                                    class="btn btn-sm btn-primary"
                                    aria-describedby="titulo-guardado-{{ $registo->id }}"
                                    href="{{ route('metal-thursday.detalhes', $conteudo['metal_thursday_id']) }}{{ $conteudo['tipo'] !== 'metal_thursday' ? '#seccao-'.$conteudo['identificador_origem'] : '' }}"
                                >
                                    Consultar MetalThursday
                                </a>
                            @endif
                        @endif

                    <form
                        method="POST"
                        class="ms-md-auto"
                        action="{{ route('ouvir-mais-tarde.lista.remover', array_replace($parametros, [
                            'identificadorRegisto' => $registo->id,
                            'page' => $paginador->currentPage(),
                        ])) }}"
                    >
                        @csrf
                        @method('DELETE')

                        <button
                            class="btn btn-sm btn-danger"
                            type="submit"
                            aria-describedby="titulo-guardado-{{ $registo->id }}"
                        >
                            <i class="bi bi-bookmark-x" aria-hidden="true"></i>
                            Remover dos guardados
                        </button>
                    </form>
                    </div>
                </div>
            </article>
        @empty
            <div class="card bg-dark shadow-sm">
                <p class="p-4 mb-0 text-center text-muted">
                    @if ($pesquisaAtual !== null)
                        Não foram encontrados conteúdos para esta pesquisa.
                    @elseif ($totais['todos'] === 0)
                        Ainda não tens conteúdos guardados para ouvir mais tarde.
                    @else
                        Não tens conteúdos guardados deste tipo.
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

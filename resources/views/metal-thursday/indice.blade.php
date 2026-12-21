{{--
    Apresenta a listagem principal de MetalThursdays.

    A página suporta vistas completa e simplificada, filtros dinâmicos,
    ordenação, paginação, avaliações e audições.

    Os dados dos filtros e das vistas são preparados pelo
    App\Http\Controllers\MetalThursday\ControladorMetalThursday.

    @since 1.0.0
--}}

<x-layout-aplicacao>
    <x-slot name="titulo">
        MetalThursday
    </x-slot>

    <x-slot name="cabecalho">
        <h1 class="h4 mb-0 fw-bold">
            MetalThursdays
        </h1>
    </x-slot>

    <div class="row g-4">
        <div
            class="col-lg-9"
            data-listagem-metal-thursdays
            data-estado-audicao-aplicado="{{ $estadoAudicaoAplicado }}"
            data-vista-aplicada="{{ $vistaAtual }}"
            data-guardados-aplicado="{{ $guardadosAplicado }}"
            data-conteudos-guardados-aplicado="{{ $conteudosGuardadosAplicado }}"
        >
            <x-estado-sessao class="mb-4" />

            <x-metal-thursday.reservas-pendentes
                :identificadores-atrasos-pagina="$identificadoresAtrasosPagina"
            />

            @include(
                'metal-thursday.parciais._filtros'
            )

            @php
                $paginadorResultados = $vistaAtual === $vistaSimplificada
                    ? $seccoesSimplificadas
                    : $registosMetalThursday;
            @endphp

            <div class="d-flex flex-column flex-xl-row justify-content-xl-between align-items-xl-center gap-3 mb-4">
<p
                id="resumo-resultados-arquivo"
                class="small text-muted mb-0"
                data-total-resultados="{{ $paginadorResultados->total() }}"
            >
                @if ($paginadorResultados->count() === 0)
                    <strong>{{ $paginadorResultados->total() }}</strong> resultados.
                @else
                    A mostrar
                    <strong>{{ $paginadorResultados->firstItem() }}</strong>
                    a
                    <strong>{{ $paginadorResultados->lastItem() }}</strong>
                    de
                    <strong>{{ $paginadorResultados->total() }}</strong>
                    resultados
                @endif
            </p>
    @if ($vistaAtual === $vistaSimplificada)
        @if ($seccoesSimplificadas->hasPages())
{{
    $seccoesSimplificadas->links(
        'vendor.pagination.bootstrap-5',
        ['mostrarResumo' => false],
    )
}}
        @endif
    @elseif ($registosMetalThursday->hasPages())
{{
    $registosMetalThursday->links(
        'vendor.pagination.bootstrap-5',
        ['mostrarResumo' => false],
    )
}}
    @endif
</div>

            @if ($vistaAtual === $vistaSimplificada)
                <x-metal-thursday.tabela-vista-simplificada
                    :seccoes-simplificadas="$seccoesSimplificadas"
                    :estados-ouvir-mais-tarde="$estadosOuvirMaisTarde ?? []"
                />
            @else


                @forelse (
                    $registosMetalThursday
                    as $registoMetalThursday
                )
                    @if ($registoMetalThursday instanceof \App\Models\MetalThursday\ReservaMetalThursday)
                        @include('metal-thursday.parciais._cartao-atraso', [
                            'reservaAtrasada' => $registoMetalThursday,
                        ])
                    @else
                        <x-metal-thursday.cartao-vista-completa
                            :registo-metal-thursday="$registoMetalThursday"
                            :carregar-comentarios-assincronamente="true"
                            :interacoes-listagem="$dadosInteracoesListagem"
                            :estados-ouvir-mais-tarde="$estadosOuvirMaisTarde ?? []"
                            :dados-reacoes-conteudos="$dadosReacoesConteudos ?? []"
                            :estados-favoritos-musicas="$estadosFavoritosMusicas ?? []"
                        />
                    @endif
                @empty
                    <div
                        class="alert alert-info"
                        role="status"
                    >
                        Nenhum resultado encontrado.
                    </div>
                @endforelse

                @if ($registosMetalThursday->hasPages())
                    <nav
                        class="mt-4"
                        aria-label="Paginação inferior das MetalThursdays"
                    >
                        {{
                            $registosMetalThursday->links(
                                'vendor.pagination.bootstrap-5',
                                ['mostrarResumo' => false],
                            )
                        }}
                    </nav>
                @endif
            @endif
        </div>

        <aside
            class="col-lg-3"
            aria-label="Ações da página"
        >
            <x-metal-thursday.acoes-laterais />
        </aside>
    </div>

    @include(
        'metal-thursday.parciais._modal-avaliacao'
    )

    @push('scripts-pagina')
        <script
            nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}"
            id="configuracao-listagem-metal-thursday"
            type="application/json"
        >
            @json($configuracaoListagemMetalThursday)
        </script>

        @vite(
            'resources/js/paginas/inicio.js'
        )
    @endpush
</x-layout-aplicacao>

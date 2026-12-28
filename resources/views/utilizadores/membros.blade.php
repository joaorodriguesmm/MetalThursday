{{-- Apresenta os membros disponíveis para consulta comunitária. --}}

<x-layout-aplicacao>
    <x-slot name="titulo">
        Membros
    </x-slot>

    <x-slot name="cabecalho">
        <h1 class="h4 mb-0 fw-bold">
            Membros
        </h1>
    </x-slot>

    <section class="card shadow-sm mb-4" aria-labelledby="titulo-pesquisa-membros">
        <div class="card-header">
            <h2 id="titulo-pesquisa-membros" class="h5 mb-0">
                Pesquisar membros
            </h2>
        </div>

        <div class="card-body">
            <form
                method="GET"
                action="{{ route('membros.indice') }}"
                autocomplete="off"
            >
                <div class="row g-3 align-items-end">
                    <div class="col-12 col-md">
                        <label class="form-label" for="pesquisa-membros">
                            Pesquisar por nome ou localidade
                        </label>

                        <input
                            id="pesquisa-membros"
                            class="form-control"
                            type="search"
                            name="pesquisa"
                            value="{{ $pesquisa }}"
                            maxlength="100"
                            autocomplete="off"
                        >
                    </div>

                    <div class="col-12 col-md-auto d-flex flex-wrap gap-2">
                        <button class="btn btn-primary" type="submit">
                            Pesquisar
                        </button>

                        @if ($pesquisa !== '')
                            <a class="btn btn-secondary" href="{{ route('membros.indice') }}">
                                Limpar pesquisa
                            </a>
                        @endif
                    </div>
                </div>
            </form>
        </div>
    </section>

    @if ($membros->isEmpty())
        <div class="card shadow-sm">
            <div class="card-body text-center text-muted py-4">
                Não foram encontrados membros.
            </div>
        </div>
    @else
        <p class="text-muted mb-3">
            {{ $membros->total() }}
            {{ $membros->total() === 1 ? 'membro' : 'membros' }}
        </p>

        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-3 g-3">
            @foreach ($membros as $membro)
                <div class="col">
                    <article class="card shadow-sm h-100">
                        <div class="card-body d-flex align-items-center gap-3">
                            <x-avatar
                                :utilizador="$membro"
                                :tamanho="64"
                                descricao=""
                            />

                            <div class="flex-grow-1 text-break">
                                <h2 class="h5 mb-1">
                                    <a href="{{ route('utilizadores.perfil', $membro->id) }}">
                                        {{ $membro->nome }}
                                    </a>
                                </h2>

                                @if ($membro->id === $identificadorVisitante)
                                    <p class="small text-muted mb-1">
                                        O meu perfil
                                    </p>
                                @endif

                                @if (filled($membro->localidade))
                                    <p class="mb-1">
                                        <i class="bi bi-geo-alt me-1" aria-hidden="true"></i>
                                        {{ $membro->localidade }}
                                    </p>
                                @endif

                                @if ($membro->membro_desde !== null)
                                    <p class="small text-muted mb-0">
                                        Membro desde {{ $membro->membro_desde->format('d/m/Y') }}
                                    </p>
                                @endif
                            </div>
                        </div>
                    </article>
                </div>
            @endforeach
        </div>

        @if ($membros->hasPages())
            <div class="mt-4">
                {{ $membros->links('vendor.pagination.bootstrap-5') }}
            </div>
        @endif
    @endif
</x-layout-aplicacao>

{{--
    Apresenta o perfil comunitário de um membro, respeitando
    as preferências de privacidade aplicadas pelo controlador.
--}}

<x-layout-aplicacao>
    <x-slot name="titulo">
        {{ $perfilProprio ? 'O meu perfil' : $membro->nome }}
    </x-slot>

    <x-slot name="cabecalho">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
            <h1 class="h4 mb-0 fw-bold">
                {{ $perfilProprio ? 'O meu perfil' : 'Perfil de membro' }}
            </h1>

            @if ($perfilProprio)
                <a class="btn btn-primary" href="{{ route('perfil.editar') }}">
                    <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>
                    Editar perfil
                </a>
            @else
                <a class="btn btn-secondary" href="{{ route('membros.indice') }}">
                    Ver membros
                </a>
            @endif
        </div>
    </x-slot>

    @php
        $generos = $membro->generos_preferidos ?? [];
        $bandas = $membro->bandas_preferidas ?? [];

        $temPreferencias = $generos !== [] || $bandas !== [];
        $temLigacoes = $ligacoes !== [];

        $temInformacoes = filled($membro->biografia)
            || filled($membro->localidade)
            || $membro->data_nascimento !== null;
    @endphp

    <section class="card shadow-sm mb-4" aria-labelledby="nome-membro">
        <div class="card-body d-flex flex-column flex-sm-row align-items-center gap-4">
            <x-avatar :utilizador="$membro" :tamanho="96" descricao="" />

            <div class="text-break text-center text-sm-start">
                <h2 id="nome-membro" class="h3 mb-2">
                    {{ $membro->nome }}
                </h2>

                @if ($membro->membro_desde !== null)
                    <p class="mb-0 text-muted">
                        Membro desde {{ $membro->membro_desde->format('d/m/Y') }}
                    </p>
                @endif
            </div>
        </div>
    </section>

    <div class="row g-4">
        <div @class([
            'col-12',
            'col-lg-7' => $temPreferencias || $temLigacoes,
        ])>
            <section class="card shadow-sm" aria-labelledby="titulo-informacoes-membro">
                <div class="card-header">
                    <h2 id="titulo-informacoes-membro" class="h5 mb-0">
                        Informações pessoais
                    </h2>
                </div>

                <div class="card-body">
                    @if (filled($membro->biografia))
                        <div class="mb-4">
                            <h3 class="h6 mb-2">Biografia</h3>

                            <p class="mb-0 text-break">{!! nl2br(e($membro->biografia)) !!}</p>
                        </div>
                    @endif

                    @if (filled($membro->localidade) || $membro->data_nascimento !== null)
                        <dl class="row g-3 mb-0">
                            @if (filled($membro->localidade))
                                <div class="col-12 col-sm-6">
                                    <dt class="mb-1">Localidade</dt>

                                    <dd class="mb-0 text-break">
                                        {{ $membro->localidade }}
                                    </dd>
                                </div>
                            @endif

                            @if ($membro->data_nascimento !== null)
                                <div class="col-12 col-sm-6">
                                    <dt class="mb-1">Data de nascimento</dt>

                                    <dd class="mb-0">
                                        {{ $membro->data_nascimento->format('d/m/Y') }}

                                        @if ($perfilProprio && ! $membro->partilhar_data_nascimento)
                                            <small class="d-block text-muted mt-1">
                                                <i class="bi bi-lock-fill me-1" aria-hidden="true"></i>
                                                Só tu podes ver esta informação.
                                            </small>
                                        @endif
                                    </dd>
                                </div>
                            @endif
                        </dl>
                    @endif

                    @unless ($temInformacoes)
                        <p class="mb-0 text-muted">
                            {{ $perfilProprio
                                ? 'Ainda não adicionaste informações pessoais.'
                                : 'Este membro ainda não partilhou informações pessoais.' }}
                        </p>
                    @endunless
                </div>
            </section>
        </div>

        @if ($temPreferencias || $temLigacoes)
            <div class="col-12 col-lg-5">
                <div class="d-flex flex-column gap-4">
                    @if ($temPreferencias)
                        <section class="card shadow-sm" aria-labelledby="titulo-gostos-musicais">
                            <div class="card-header">
                                <h2 id="titulo-gostos-musicais" class="h5 mb-0">
                                    Gostos musicais
                                </h2>
                            </div>

                            <div class="card-body">
                                @foreach ([
                                    'Géneros preferidos' => $generos,
                                    'Bandas preferidas' => $bandas,
                                ] as $titulo => $preferencias)
                                    @if ($preferencias !== [])
                                        <div @class([
                                            'mb-4' => $titulo === 'Géneros preferidos' && $bandas !== [],
                                        ])>
                                            <h3 class="h6 mb-3">
                                                {{ $titulo }}
                                            </h3>

                                            <ul class="list-unstyled d-flex flex-wrap gap-2 mb-0">
                                                @foreach ($preferencias as $preferencia)
                                                    <li class="border rounded px-2 py-1 text-break">
                                                        {{ $preferencia }}
                                                    </li>
                                                @endforeach
                                            </ul>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </section>
                    @endif

                    @if ($temLigacoes)
                        <section class="card shadow-sm" aria-labelledby="titulo-ligacoes-membro">
                            <div class="card-header">
                                <h2 id="titulo-ligacoes-membro" class="h5 mb-0">
                                    Ligações externas
                                </h2>
                            </div>

                            <div class="card-body">
                                <ul class="list-unstyled d-flex flex-column gap-3 mb-0">
                                    @foreach ($ligacoes as $ligacao)
                                        <li>
                                            <a
                                                class="text-break"
                                                href="{{ $ligacao['url'] }}"
                                                target="_blank"
                                                rel="noopener noreferrer ugc"
                                            >
                                                {{ $ligacao['titulo'] }}
                                                <i class="bi bi-box-arrow-up-right ms-1" aria-hidden="true"></i>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </section>
                    @endif
                </div>
            </div>
        @endif
    </div>

    @if ($estatisticas !== null)
        @include('utilizadores.perfil.parciais._estatisticas-membro')
    @endif

    @include(
        'utilizadores.perfil.parciais._publicacoes-membro'
    )

    @if ($favoritas !== null)
        @include('utilizadores.perfil.parciais._musicas-favoritas-membro')
    @endif
</x-layout-aplicacao>

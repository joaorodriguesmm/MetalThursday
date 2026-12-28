{{--
    Apresenta a edição do perfil e as configurações pessoais
    organizadas em separadores.
--}}

<x-layout-aplicacao>
    <x-slot name="titulo">
        Editar perfil
    </x-slot>

    <x-slot name="cabecalho">
        <h1 class="h4 mb-0 fw-bold">
            Editar perfil
        </h1>
    </x-slot>

    @php
        $separadores = [
            'perfil' => 'Perfil',
            ...($dadosPerfilMembro !== null
                ? ['informacoes-pessoais' => 'Informações pessoais']
                : []),
            'preferencias' => 'Preferências',
            ...($dadosPerfilMembro !== null
                ? ['privacidade' => 'Privacidade']
                : []),
            'notificacoes' => 'Notificações',
            'seguranca' => 'Segurança',
        ];

        $separadorAtivo = match (true) {
            $errors->getBag('perfil')->any() => 'perfil',

            $errors->getBag('perfilMembro')->any() => 'informacoes-pessoais',

            $errors->getBag('preferenciasVisualizacao')->any(),
            $errors->getBag('preferenciasAudicao')->any() => 'preferencias',

            $errors->getBag('preferenciasPrivacidade')->any() => 'privacidade',

            $errors->getBag('permissoesEmail')->any() => 'notificacoes',

            $errors->getBag('palavraPasse')->any() => 'seguranca',

            default => session(
                'separador_perfil',
                request()->query('separador', 'perfil'),
            ),
        };

        if (
            ! is_string($separadorAtivo)
            || ! array_key_exists($separadorAtivo, $separadores)
        ) {
            $separadorAtivo = 'perfil';
        }
    @endphp

    <x-estado-sessao class="mb-4" />

    <nav aria-label="Secções de edição do perfil">
        <div
            class="nav nav-pills flex-wrap gap-2 mb-4"
            role="tablist"
        >
            @foreach ($separadores as $identificador => $nome)
                <a
                    id="separador-{{ $identificador }}"
                    @class([
                        'nav-link text-nowrap',
                        'active' => $separadorAtivo === $identificador,
                    ])
                    href="{{ route('perfil.editar', ['separador' => $identificador]) }}"
                    data-bs-toggle="pill"
                    data-bs-target="#painel-{{ $identificador }}"
                    role="tab"
                    aria-controls="painel-{{ $identificador }}"
                    aria-selected="{{ $separadorAtivo === $identificador ? 'true' : 'false' }}"
                >
                    {{ $nome }}
                </a>
            @endforeach
        </div>
    </nav>

    <div class="tab-content">
        <div
            id="painel-perfil"
            @class([
                'tab-pane',
                'show active' => $separadorAtivo === 'perfil',
            ])
            role="tabpanel"
            aria-labelledby="separador-perfil"
            tabindex="0"
        >
            @include(
                'utilizadores.perfil.parciais._dados-gerais'
            )
        </div>

        @if ($dadosPerfilMembro !== null)
            <div
                id="painel-informacoes-pessoais"
                @class([
                    'tab-pane',
                    'show active' => $separadorAtivo === 'informacoes-pessoais',
                ])
                role="tabpanel"
                aria-labelledby="separador-informacoes-pessoais"
                tabindex="0"
            >
                @include(
                    'utilizadores.perfil.parciais._informacoes-pessoais'
                )
            </div>
        @endif

        <div
            id="painel-preferencias"
            @class([
                'tab-pane',
                'show active' => $separadorAtivo === 'preferencias',
            ])
            role="tabpanel"
            aria-labelledby="separador-preferencias"
            tabindex="0"
        >
            @include(
                'utilizadores.perfil.parciais._preferencias-visualizacao'
            )

            @include(
                'utilizadores.perfil.parciais._preferencias-audicao'
            )
        </div>

        @if ($dadosPerfilMembro !== null)
            <div
                id="painel-privacidade"
                @class([
                    'tab-pane',
                    'show active' => $separadorAtivo === 'privacidade',
                ])
                role="tabpanel"
                aria-labelledby="separador-privacidade"
                tabindex="0"
            >
                @include(
                    'utilizadores.perfil.parciais._preferencias-privacidade'
                )
            </div>
        @endif

        <div
            id="painel-notificacoes"
            @class([
                'tab-pane',
                'show active' => $separadorAtivo === 'notificacoes',
            ])
            role="tabpanel"
            aria-labelledby="separador-notificacoes"
            tabindex="0"
        >
            @include(
                'utilizadores.perfil.parciais._permissoes-email'
            )
        </div>

        <div
            id="painel-seguranca"
            @class([
                'tab-pane',
                'show active' => $separadorAtivo === 'seguranca',
            ])
            role="tabpanel"
            aria-labelledby="separador-seguranca"
            tabindex="0"
        >
            @include(
                'utilizadores.perfil.parciais._palavra-passe'
            )
        </div>
    </div>

    @push('scripts-pagina')
        @vite('resources/js/paginas/perfil.js')
    @endpush
</x-layout-aplicacao>

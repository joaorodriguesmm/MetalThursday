<!DOCTYPE html>

<html lang="{{ $idiomaDocumento }}">
    <head>
        <meta charset="utf-8">

        <meta
            property="csp-nonce"
            nonce="{{ Illuminate\Support\Facades\Vite::cspNonce() }}"
        >

        <meta
            name="viewport"
            content="width=device-width, initial-scale=1"
        >

        <meta
            name="csrf-token"
            content="{{ csrf_token() }}"
        >

        <meta
            name="robots"
            content="noindex, nofollow"
        >

        <title>
            {{ $tituloDocumento($titulo ?? null) }}
        </title>

        @vite([
            'resources/sass/app.scss',
            'resources/js/convidado.js',
        ])

        @stack('estilos-pagina')
    </head>

    <body class="d-flex flex-column min-vh-100">
        <x-carregamento-pagina />

        <a
            class="visually-hidden-focusable position-absolute top-0 start-0 m-2 btn btn-primary"
            href="#conteudo-principal"
        >
            Saltar para o conteúdo principal
        </a>

        <header class="bg-dark border-bottom">
            <div class="container py-3 d-flex flex-wrap gap-3 justify-content-between align-items-center">
                <a href="{{ route('inicio') }}" aria-label="Ir para a MetalThursday">
                    <img width="220" class="img-fluid" src="{{ asset('images/logo.png') }}" alt="{{ $nomeAplicacao }}">
                </a>

                <a class="btn btn-secondary" href="{{ route(auth('sessao')->check() ? 'inicio' : 'login') }}">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
                    {{ auth('sessao')->check() ? 'Voltar à MetalThursday' : 'Iniciar sessão' }}
                </a>
            </div>
        </header>

        <main id="conteudo-principal" class="flex-grow-1">
            <div class="container py-4">
                <div class="row justify-content-center">
                    <div class="col-12">
                        <article class="card">
                            <div class="card-header px-3 px-md-4 py-3">
                                <h1 class="h2 mb-0">{{ $titulo }}</h1>
                            </div>
                            <div class="card-body p-3 p-md-4">
                                {{ $slot }}
                            </div>
                        </article>
                    </div>
                </div>
            </div>
        </main>

        <x-rodape-legal :nome-aplicacao="$nomeAplicacao" :ano-atual="$anoAtual" />

        @stack('scripts-pagina')
    </body>
</html>

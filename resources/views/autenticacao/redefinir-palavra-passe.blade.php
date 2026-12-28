{{--
    Apresenta o formulário para definir uma nova palavra-passe através
    de uma ligação de redefinição válida.

    @since 1.0.0
--}}

<x-layout-convidado>
    <x-slot name="titulo">
        Redefinir palavra-passe
    </x-slot>

    <div class="mb-4 text-center">
        <h1 class="h3 mb-3 fw-normal">
            Redefinir palavra-passe
        </h1>

        @if ($ligacaoValida && ! $errors->has('ligacao_redefinicao'))
            <p class="mb-0 text-muted">
                Define uma nova palavra-passe para a tua conta.
            </p>
        @endif
    </div>

    <x-estado-sessao class="mb-4" />

    @if ($ligacaoValida && ! $errors->has('ligacao_redefinicao'))
    <form
        id="formulario-redefinir-palavra-passe"
        method="POST"
        action="{{
            route(
                'autenticacao.atualizar-palavra-passe',
            )
        }}"
        novalidate
    >
        @csrf

        <input
            id="codigo-redefinicao"
            type="hidden"
            name="codigo_redefinicao"
            value="{{ $codigoRedefinicao }}"
        >

        <input
            id="email"
            type="hidden"
            name="email"
            value="{{ $email }}"
        >

        <div class="grupo-campo-formulario mb-3">
            <label class="form-label fw-bold" for="nova-palavra-passe">
                Nova palavra-passe

                <span
                    class="text-danger"
                    aria-hidden="true"
                >
                    *
                </span>
            </label>

            <div class="input-group">
                <input
                    id="nova-palavra-passe"
                    class="form-control @error('palavra_passe') is-invalid @enderror"
                    type="password"
                    name="palavra_passe"
                    minlength="{{ $comprimentoMinimoPalavraPasse }}"
                    maxlength="{{ $comprimentoMaximoPalavraPasse }}"
                    autocomplete="new-password"
                    aria-describedby="requisitos-nova-palavra-passe erro-nova-palavra-passe"
                    required
                    autofocus
                    @error('palavra_passe')
                        aria-invalid="true"
                    @enderror
                >

                <x-alternador-palavra-passe alvo="nova-palavra-passe" descricao="a nova palavra-passe" />
            </div>

            <div
                id="requisitos-nova-palavra-passe"
                class="form-text"
            >
                Utiliza pelo menos
                {{ $comprimentoMinimoPalavraPasse }}
                caracteres, incluindo uma letra maiúscula, uma letra
                minúscula, um número e um símbolo.
            </div>

            <div
                id="erro-nova-palavra-passe"
                class="invalid-feedback @error('palavra_passe') d-block @enderror"
                aria-live="polite"
            >
                @error('palavra_passe')
                    {{ $message }}
                @enderror
            </div>
        </div>

        <div class="grupo-campo-formulario mb-3">
            <label class="form-label fw-bold" for="confirmacao-nova-palavra-passe">
                Confirmar nova palavra-passe

                <span
                    class="text-danger"
                    aria-hidden="true"
                >
                    *
                </span>
            </label>

            <div class="input-group">
                <input
                    id="confirmacao-nova-palavra-passe"
                    class="form-control @error('confirmacao_palavra_passe') is-invalid @enderror"
                    type="password"
                    name="confirmacao_palavra_passe"
                    minlength="{{ $comprimentoMinimoPalavraPasse }}"
                    maxlength="{{ $comprimentoMaximoPalavraPasse }}"
                    autocomplete="new-password"
                    aria-describedby="erro-confirmacao-nova-palavra-passe"
                    required
                    @error('confirmacao_palavra_passe')
                        aria-invalid="true"
                    @enderror
                >

                <x-alternador-palavra-passe alvo="confirmacao-nova-palavra-passe" descricao="a confirmação da nova palavra-passe" />
            </div>

            <div
                id="erro-confirmacao-nova-palavra-passe"
                class="invalid-feedback @error('confirmacao_palavra_passe') d-block @enderror"
                aria-live="polite"
            >
                @error('confirmacao_palavra_passe')
                    {{ $message }}
                @enderror
            </div>
        </div>

        <button
            class="w-100 btn btn-primary mt-4"
            type="submit"
        >
            Redefinir palavra-passe
        </button>
    </form>
    @else
        <div class="alert alert-danger" role="alert">
            {{ $mensagemLigacaoInvalida }}
        </div>
    @endif

    <div class="mt-3 text-center">
        <a
            class="small text-decoration-none"
            href="{{
                route(
                    'autenticacao.recuperar-palavra-passe',
                )
            }}"
        >
            Pedir uma nova ligação
        </a>
    </div>

    @push('scripts-pagina')
        @vite(
            'resources/js/paginas/redefinirPalavraPasse.js'
        )
    @endpush
</x-layout-convidado>

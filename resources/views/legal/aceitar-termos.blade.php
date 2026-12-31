<x-layout-convidado>
    <x-slot name="titulo">Condições de participação</x-slot>

    @push('scripts-pagina')
        @vite('resources/js/paginas/aceitarTermos.js')
    @endpush

    <h1 class="h3 mb-3 text-center">Condições de participação</h1>

    <p class="texto-justificado text-muted mb-4">
        Para continuares a participar na MetalThursday, é necessário que confirmes as condições de participação em vigor.
    </p>

    <form id="formulario-aceitar-termos" method="POST" action="{{ route('legal.aceitacao.aceitar') }}">
        @csrf

        <x-condicoes-participacao :condicoes-participacao="$condicoesParticipacao" :mostrar-legenda="false" />

        <button type="submit" class="btn btn-primary w-100">
            Aceitar e continuar
        </button>
    </form>

    <form class="mt-2" method="POST" action="{{ route('logout') }}">
        @csrf

        <button type="submit" class="btn btn-secondary w-100">
            Terminar sessão
        </button>
    </form>
</x-layout-convidado>

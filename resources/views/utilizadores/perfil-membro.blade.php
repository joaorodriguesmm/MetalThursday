{{-- Perfil de membro, sem dados nem operações administrativas. --}}
<x-layout-aplicacao>
    <x-slot name="titulo">
        {{ $membro->nome }}
    </x-slot>

    <x-slot name="cabecalho">
        <div class="d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
            <h1 class="h4 mb-0 fw-bold">Perfil de membro</h1>
            <a class="btn btn-secondary" href="{{ route('inicio') }}">
                Voltar à página inicial
            </a>
        </div>
    </x-slot>

    <section class="card shadow-sm" aria-labelledby="nome-membro">
        <div class="card-body d-flex align-items-center gap-3">
            <x-avatar :utilizador="$membro" :tamanho="56" descricao="" />
            <div class="text-break">
                <h2 id="nome-membro" class="h5 mb-1">{{ $membro->nome }}</h2>
                <p class="mb-0 text-muted">Membro #{{ $membro->id }}</p>
            </div>
        </div>
    </section>
</x-layout-aplicacao>

<x-layout-aplicacao>
    <x-slot name="titulo">
        Ocorrências — Ouvir mais tarde
    </x-slot>

    <x-slot name="cabecalho">
        <h1 class="h4 mb-0 fw-bold">
            Ocorrências
        </h1>
    </x-slot>

    <x-estado-sessao class="mb-4" />

    <a
        class="btn btn-secondary mb-4"
        href="{{ route('ouvir-mais-tarde.indice', $parametrosRegresso) }}"
    >
        <i class="bi bi-arrow-left" aria-hidden="true"></i>
        Voltar aos guardados
    </a>

    <h2 class="h5">
        {{ $conteudo['titulo'] }}
    </h2>

    @if ($conteudo['artistas_apresentacao'] !== [])
        <p>@include('components.metal-thursday._nomes-artistas', ['artistas' => $conteudo['artistas_apresentacao']])</p>
    @endif

    <p class="text-muted">
        Escolhe a MetalThursday cuja ocorrência pretendes marcar como ouvida.
    </p>

    <div class="d-grid gap-3">
        @forelse ($ocorrencias as $seccao)
            @php
                $publicacao = $seccao->metalThursday;
                $ouvida = (bool) $seccao->getAttribute('ouvido_pessoal');
            @endphp

            @continue($publicacao === null || $publicacao->trashed() || ! $publicacao->estaPublicada())

            <article
                class="card bg-dark shadow-sm text-white"
                aria-labelledby="titulo-ocorrencia-{{ $seccao->id }}"
            >
                <div class="card-body">
                    <h3
                        id="titulo-ocorrencia-{{ $seccao->id }}"
                        class="h6"
                    >
                        MetalThursday de
                        {{ $publicacao->data?->format('d/m/Y') }}
                    </h3>

                    <p class="small text-muted">
                        {{ $ouvida ? 'Já ouvida' : 'Por ouvir' }}
                    </p>

                    <div class="d-flex flex-wrap gap-2">
                        <a
                            class="btn btn-sm btn-primary"
                            aria-describedby="titulo-ocorrencia-{{ $seccao->id }}"
                            href="{{ route('metal-thursday.detalhes', $publicacao->id) }}#seccao-{{ $seccao->id }}"
                        >
                            Consultar ocorrência
                        </a>

                        @unless ($ouvida)
                            <form
                                method="POST"
                                action="{{ route('ouvir-mais-tarde.lista.ouvir', array_replace($parametrosRegresso, [
                                    'identificadorRegisto' => $identificadorRegisto,
                                    'tipoAudivel' => 'seccao-metal-thursday',
                                    'identificadorAudivel' => $seccao->id,
                                ])) }}"
                            >
                                @csrf

                                <button
                                    class="btn btn-sm btn-success"
                                    aria-describedby="titulo-ocorrencia-{{ $seccao->id }}"
                                    type="submit"
                                >
                                    <i class="bi bi-headphones" aria-hidden="true"></i>
                                    Marcar esta ocorrência como ouvida
                                </button>
                            </form>
                        @endunless
                    </div>
                </div>
            </article>
        @empty
            <p class="text-muted" role="status">
                Não existem ocorrências disponíveis.
            </p>
        @endforelse
    </div>

    @if ($ocorrencias->hasPages())
        <div class="mt-4">
            {{ $ocorrencias->links('vendor.pagination.bootstrap-5') }}
        </div>
    @endif
</x-layout-aplicacao>

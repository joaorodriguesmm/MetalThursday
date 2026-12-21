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

    <h2 class="h5 text-break">
        {{ $conteudo['titulo'] }}
    </h2>

    @if ($conteudo['artistas_apresentacao'] !== [])
        <p class="fw-semibold text-break">@include('components.metal-thursday._nomes-artistas', ['artistas' => $conteudo['artistas_apresentacao']])</p>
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
                class="card shadow-sm"
                aria-labelledby="titulo-ocorrencia-{{ $seccao->id }}"
            >
                <header class="card-header bg-dark">
                    <h3
                        id="titulo-ocorrencia-{{ $seccao->id }}"
                        class="h6 card-title mb-0 text-break text-white"
                    >
                        MetalThursday de
                        {{ $publicacao->data?->format('d/m/Y') }}
                    </h3>
                </header>

                <div class="card-body">
                    <p class="mb-3">
                        <span @class([
                            'badge',
                            'text-bg-success' => $ouvida,
                            'text-bg-secondary' => ! $ouvida,
                        ])>
                            <i @class([
                                'bi',
                                'bi-check-circle-fill' => $ouvida,
                                'bi-headphones' => ! $ouvida,
                                'me-1',
                            ]) aria-hidden="true"></i>
                            {{ $ouvida ? 'Já ouvida' : 'Por ouvir' }}
                        </span>
                    </p>

                    <div class="d-grid d-sm-flex flex-wrap align-items-center gap-2">
                        <a
                            class="btn btn-sm btn-primary"
                            aria-describedby="titulo-ocorrencia-{{ $seccao->id }}"
                            href="{{ route('metal-thursday.detalhes', $publicacao->id) }}#seccao-{{ $seccao->id }}"
                        >
                            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                            Consultar ocorrência
                        </a>

                        @unless ($ouvida)
                            <form
                                method="POST"
                                class="d-grid"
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
            <div class="card shadow-sm">
                <p class="p-4 mb-0 text-center text-muted" role="status">
                    Não existem ocorrências disponíveis.
                </p>
            </div>
        @endforelse
    </div>

    @if ($ocorrencias->hasPages())
        <div class="mt-4">
            {{ $ocorrencias->links('vendor.pagination.bootstrap-5') }}
        </div>
    @endif
</x-layout-aplicacao>
